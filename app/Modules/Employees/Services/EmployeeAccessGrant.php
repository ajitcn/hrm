<?php

namespace App\Modules\Employees\Services;

use App\Modules\Access\Models\OrganizationGrantModel;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class EmployeeAccessGrant
{
    public function __construct(private BaseConnection $db)
    {
    }

    public static function roleLabels(OrganizationReadModel $read, array $scope): array
    {
        $roles = AdminAccess::ROLES;
        foreach ($read->catalog($scope, 'role') as $role) {
            $roles['custom_' . $role['id']] = $role['name'];
        }
        natcasesort($roles);
        return $roles;
    }

    public static function replacementRoles(array $grant, array $roles): array
    {
        $allowed = self::assignableRoles($grant, $roles);
        unset($allowed[$grant['role']]);
        return $allowed;
    }

    private static function assignableRoles(array $grant, array $roles): array
    {
        $allowed = ['hr' => true];
        if ($grant['branch_id'] === null) {
            $allowed += array_filter($roles, static fn (string $key): bool => str_starts_with($key, 'custom_'), ARRAY_FILTER_USE_KEY);
        } else {
            $allowed['branch_manager'] = true;
            if ((int) $grant['branch_id'] === (int) $grant['employee_branch_id']) {
                $allowed['employee'] = true;
            }
        }
        return array_intersect_key($roles, $allowed);
    }

    public static function restorationBlock(array $grant, array $roles): ?string
    {
        return match (true) {
            $grant['role'] === 'org_admin' => 'Managed by Platform Super Admin',
            ! (bool) $grant['employee_active'], $grant['home_archived_at'] !== null => 'Employee is inactive or home branch is archived',
            ! (bool) $grant['account_active'], $grant['account_deleted_at'] !== null, $grant['account_status'] === 'banned' => 'Account is unavailable',
            $grant['branch_id'] !== null && ($grant['grant_branch'] === null || $grant['grant_branch_archived_at'] !== null) => 'Grant branch is unavailable',
            ! isset(self::assignableRoles($grant, $roles)[$grant['role']]) => 'Role is unavailable for this scope',
            default => null,
        };
    }

    public function restore(array $scope, int $id, int $actor, string $expected, string $expectedRevocation, string $reason): void
    {
        $this->validateReason($reason);
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $id, $actor, $expected, $expectedRevocation, $reason): void {
            $read = new OrganizationReadModel($this->db);
            $read->lock($scope);
            $current = (new OrganizationGrantModel($this->db))->lockGrant($scope + ['id' => $id]);
            if ($current === null || $current['revoked_at'] !== $expectedRevocation || $current['granted_at'] !== $expected) {
                throw new DomainException('This access grant has changed. Reload the page before trying again.');
            }

            $grant = $read->employeeGrants($scope, true, $id)[0]
                ?? throw new DomainException('Select a revoked access grant linked to an employee in this organization.');
            $block = self::restorationBlock($grant, self::roleLabels($read, $scope));
            if ($block !== null) {
                throw new DomainException($block . '.');
            }
            $admin->restoreGrant($actor, $scope, $id, $reason);
        });
    }

    public function save(array $scope, int $id, int $actor, string $expected, string $reason, ?string $replacement): void
    {
        $this->validateReason($reason);
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $id, $actor, $expected, $reason, $replacement): void {
            $read = new OrganizationReadModel($this->db);
            $grants = new OrganizationGrantModel($this->db);
            // Match invitation acceptance's company-first locking order for replacement grants.
            $read->lock($scope);
            $key = $scope + ['id' => $id];
            $current = $grants->lockGrant($key);
            if ($current === null || $current['revoked_at'] !== null || $current['granted_at'] !== $expected) {
                throw new DomainException('This access grant has changed. Reload the page before trying again.');
            }
            if ($current['role'] === 'org_admin') {
                throw new DomainException('Only Platform Super Admins can manage Organization Admin access.');
            }
            $grant = $read->employeeGrants($scope, id: $id)[0]
                ?? throw new DomainException('Select an active access grant linked to an employee in this organization.');
            $branchId = $grant['branch_id'] === null ? null : (int) $grant['branch_id'];
            $auditScope = $admin->scope((int) $scope['company_id'], $branchId);
            $now = Administration::now();
            $before = ['role' => $grant['role'], 'revoked_at' => null];
            $after = ['revoked_at' => $now, 'reason' => $reason];
            $event = 'grant.revoked';

            if ($replacement !== null) {
                $roles = self::roleLabels($read, $scope);
                if (! isset(self::replacementRoles($grant, $roles)[$replacement])) {
                    throw new DomainException('Select a different role available for this grant’s scope.');
                }
                $replacementKey = $scope + [
                    'user_id' => $grant['user_id'], 'branch_key' => $branchId ?? 0, 'role' => $replacement,
                ];
                $previous = $grants->lockGrant($replacementKey);
                if ($previous !== null && $previous['revoked_at'] === null) {
                    throw new DomainException('This employee already has that role for this scope.');
                }
                $replacementId = $grants->activateReplacement($replacementKey, $branchId, $previous, Administration::grantTimestamp());
                $after += ['role' => $replacement, 'replacement_grant_id' => $replacementId];
                $event = 'grant.role_changed';
            }

            if (! $grants->revokeActive($key, $now)) {
                throw new DomainException('This access grant has changed. Reload the page before trying again.');
            }
            $admin->record($actor, $event, $id, $auditScope, $before, $after);
        });
    }

    private function validateReason(string $reason): void
    {
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new DomainException('Enter an access change reason of up to 500 characters.');
        }
    }
}
