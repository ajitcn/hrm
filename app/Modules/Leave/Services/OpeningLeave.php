<?php

namespace App\Modules\Leave\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Leave\Models\LeaveLedgerModel;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class OpeningLeave
{
    public function __construct(private BaseConnection $db)
    {
    }

    public static function canManage(array $permissions): bool
    {
        return in_array('employee_leave_manage', $permissions, true) || array_diff(['leave', 'leave_manage'], $permissions) === [];
    }

    public static function units(mixed $days): ?int
    {
        if ($days === '') {
            return null;
        }
        if (! is_string($days) || ! preg_match('/\A(\d{1,3})(?:\.(0|00|5|50))?\z/', trim($days), $parts)) {
            throw new DomainException('Enter opening leave from 0 to 999.5 days in half-day increments.');
        }
        return (int) $parts[1] * 2 + (int) str_starts_with($parts[2] ?? '', '5');
    }

    public static function fields(array $types, ?array $snapshot = null): array
    {
        $fields = [];
        foreach ($types as $id => $type) {
            $units = $snapshot === null ? ($type['opening_units'] ?? null) : ($snapshot['units'][$id] ?? null);
            $fields[] = ['id' => $id, 'name' => $type['name'], 'days' => $units === null ? '' : LeaveBalances::days((int) $units)];
        }
        return $fields;
    }

    public static function decode(?string $value): array
    {
        return $value === null ? [] : json_decode($value, true, flags: JSON_THROW_ON_ERROR);
    }

    /** The caller holds the organization lock throughout onboarding or import. */
    public function snapshot(array $scope, int $actor, mixed $changes = null, ?array $previous = null): array
    {
        if ($changes === null && $previous !== null) {
            return $previous;
        }
        $types = (new LeaveTypeModel($this->db))->tracked($scope, current: true);
        $units = $previous === null
            ? array_map('intval', array_filter(array_column($types, 'opening_units', 'id'), static fn ($value): bool => $value !== null))
            : ($previous['units'] ?? []);
        if ($changes === null) {
            return ['actor' => $actor, 'units' => $units];
        }

        $company = (new OrganizationReadModel($this->db))->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
        if ($company === null || ! self::canManage(AdminAccess::permissionsForBranch(
            AdminAccess::organizationAccess($actor, $company), (int) ($scope['branch_id'] ?? 0),
        ))) {
            throw new DomainException('You need leave setup permission for this employee to adjust opening balances.');
        }
        $units = array_replace($units, self::submittedUnits($types, $changes));
        $units = array_filter($units, static fn ($value): bool => $value !== null);
        return $previous !== null && ($previous['units'] ?? []) == $units
            ? $previous : ['actor' => $actor, 'units' => $units];
    }

    public static function submittedUnits(array $types, mixed $changes): array
    {
        if (! is_array($changes) || array_diff_key($changes, $types) !== []) {
            throw new DomainException('Choose active balance-tracked leave types from this organization. Reload the form if leave setup changed.');
        }
        return array_map(self::units(...), $changes);
    }

    public function planned(array $employee, array $snapshot, string $date, bool $draft): array
    {
        $policy = (new AssignedLeavePolicy($this->db))->resolve($employee, $date, $draft);
        foreach ($policy['settings']['types'] ?? [] as $id => $rule) {
            if (($rule['access'] ?? '') === 'deny' || isset($rule['accrual'])) {
                unset($snapshot['units'][$id]);
            }
            if (($rule['accrual']['mode'] ?? '') === 'annual') {
                $snapshot['units'][$id] = $rule['accrual']['units'];
            }
        }
        if ($policy !== null) {
            $snapshot['policy_version'] = $policy['id'];
            $snapshot['actor'] ??= $policy['actor_id'];
        }
        return $snapshot;
    }

    /** Only onboarding fallback values are used for types without an explicit entitlement rule. */
    public function post(Administration $admin, array $employee, array $snapshot, string $localDate): void
    {
        $profile = json_decode($employee['onboarding_profile'] ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $snapshot = $this->planned($employee, $snapshot, max($localDate, $profile['start_date'] ?? ''), false);
        $credits = array_filter($snapshot['units'] ?? [], static fn ($units): bool => (int) $units > 0);
        if ($credits === []) {
            return;
        }
        $credits = array_intersect_key($credits, (new LeaveTypeModel($this->db))->tracked($employee, current: true));
        if ($credits === []) {
            return;
        }
        $actor = (int) $snapshot['actor'];
        if ($actor === (int) $employee['user_id']) {
            throw new DomainException('Ask another authorized administrator to set the opening leave for your employee record.');
        }
        $year = (int) substr(($profile['start_date'] ?? '') ?: $localDate, 0, 4);
        if (LeavePresenter::year($year, 0) === 0) {
            throw new DomainException('Choose a joining date in a supported leave balance year.');
        }
        $ledger = new LeaveLedgerModel($this->db);
        $context = array_intersect_key($employee, array_flip(['tenant_id', 'company_id', 'branch_id']));
        foreach ($credits as $type => $units) {
            $id = (int) $ledger->insert($context + [
                'employee_id' => $employee['id'], 'type_id' => $type, 'balance_year' => $year,
                'units' => (int) $units, 'kind' => 'opening', 'reason' => 'Employee onboarding opening balance',
                'request_key' => substr(hash('sha256', "opening-leave:$type"), 0, 32),
                'actor_id' => $actor, 'created_at' => Administration::now(),
            ]);
            $admin->record($actor, 'leave_balance.opening', $id, $context, null, [
                'employee_id' => $employee['id'], 'type_id' => $type, 'year' => $year, 'units' => (int) $units,
                'policy_version' => $snapshot['policy_version'] ?? null,
            ]);
        }
    }
}
