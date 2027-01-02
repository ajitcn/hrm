<?php

namespace App\Modules\Leave\Services;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Leave\Models\LeaveRequestModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class LeaveRouting
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function forSubmission(array $employee, int $type, DateTimeImmutable $now): array
    {
        $branch = (int) $employee['branch_id'];
        $date = $now->setTimezone(new DateTimeZone($employee['timezone']))->format('Y-m-d');
        $settings = (new LeaveRules($this->db))->effective($employee, $branch, $type, 'routing', $date)['settings'] ?? [];
        $mode = LeaveRules::submissionMode($settings['mode'] ?? 'standard');
        $primary = match ($mode) {
            'standard' => null,
            'named' => $settings['reviewer_id'],
            default => (new EmployeeModel($this->db))->reportingManagerAccount($employee),
        };
        // A missing manager must leave the request visible to authorized reviewers.
        if ($mode === 'manager' && ($primary === null || ! $this->eligible(
            ['id' => $employee['company_id'], 'tenant_id' => $employee['tenant_id']], $employee, $primary,
        ))) {
            $mode = 'standard';
            $primary = null;
        }
        $secondary = $mode === 'two_stage' ? $settings['reviewer_id'] : null;
        $company = ['id' => $employee['company_id'], 'tenant_id' => $employee['tenant_id']];
        if ($mode !== 'standard' && ($primary === null || $primary === $secondary || ! $this->eligible($company, $employee, $primary)
            || ($secondary !== null && ! $this->eligible($company, $employee, $secondary)))) {
            throw new DomainException('No eligible reviewers are available for this leave route. Ask your leave administrator to check the configuration.');
        }
        $fallback = $settings['escalation_user_id'] ?? null;
        if ($fallback === (int) $employee['user_id']) {
            $fallback = null;
        }
        $route = [
            'route_primary' => $primary, 'route_secondary' => $secondary,
            'escalation_user_id' => $fallback, 'escalation_hours' => $fallback !== null ? $settings['escalation_hours'] : null,
        ];
        return $route + ['escalation_due_at' => $this->deadline($route, $now)];
    }

    public function deadline(array $request, DateTimeImmutable $now): ?string
    {
        $reviewer = (int) ($request['escalation_user_id'] ?? 0);
        $hours = (int) ($request['escalation_hours'] ?? 0);
        if ($reviewer < 1 || $hours < 1 || in_array($reviewer, [(int) $request['route_primary'], (int) $request['route_secondary']], true)) {
            return null;
        }
        return self::utcStamp($now->setTimezone(new DateTimeZone('UTC'))->modify("+$hours hours"));
    }

    public static function utcStamp(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }

    public function assigned(array $request, bool $cancellation): ?int
    {
        $reviewer = $request[$this->activeField($request, $cancellation)];
        return $reviewer === null ? null : (int) $reviewer;
    }

    public function reviewerOptions(array $company, array $grants, array $branches): array
    {
        $result = [];
        foreach ($grants as $grant) {
            $id = (int) $grant['user_id'];
            if (isset($result[$id])) {
                continue;
            }
            $account = auth()->getProvider()->findById($id);
            if ($account === null || ! $account->isActivated() || $account->isBanned()) {
                continue;
            }
            $access = new LeaveReviewAccess($this->db, $company, $id);
            foreach ($branches as $branch) {
                if (! $access->covers($branch)) {
                    continue 2;
                }
            }
            $result[$id] = $grant['email'] ?? "Account $id";
        }
        return $result;
    }

    public function reassign(array $company, array $scope, int $actor, int $requestId, int $expected, int $reviewer, string $reason): void
    {
        LeaveRules::requireReason($reason);
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $company, $scope, $actor, $requestId, $expected, $reviewer, $reason): void {
            (new OrganizationReadModel($this->db))->lock($scope);
            (new LeaveReviewAccess($this->db, $company, $actor))->requireManagement();
            $requests = new LeaveRequestModel($this->db);
            $request = $requests->findScoped($scope, $requestId);
            if ($request === null || $request['route_primary'] === null || ! in_array($request['status'], ['pending', 'cancel_pending'], true)) {
                throw new DomainException('Select a pending request with an assigned reviewer.');
            }
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, (int) $request['employee_id']);
            $employee = $employees->requireInOrganization($scope, (int) $request['employee_id']);
            $field = $this->activeField($request, $request['status'] === 'cancel_pending');
            $other = $field === 'route_primary' ? $request['route_secondary'] : $request['route_primary'];
            if ($actor === (int) $employee['user_id'] || $reviewer === $actor || $reviewer === (int) $other
                || (int) ($request['staff_submitted_by'] ?? 0) === $reviewer
                || ! $this->eligible($company, $employee, $reviewer)
                || ! (new LeaveReviewAccess($this->db, $company, $reviewer))->covers((int) $request['branch_id'])) {
                throw new DomainException('Choose a different authorized reviewer for both the original and current branch.');
            }
            if ((int) $request[$field] === $reviewer) {
                return;
            }
            $changes = [$field => $reviewer, 'escalation_due_at' => $this->deadline([$field => $reviewer] + $request, new DateTimeImmutable())];
            if ((int) $request[$field] !== $expected || ! $requests->updateStatus($scope, $requestId, $request['status'], $changes)) {
                throw new DomainException('The reviewer changed. Reload the request before reassigning it.');
            }
            $admin->record($actor, 'leave.reviewer_reassigned', $requestId, $scope + ['branch_id' => $request['branch_id']],
                ['reviewer_id' => $expected], ['reviewer_id' => $reviewer, 'step' => $field, 'reason' => $reason]);
        });
    }

    public function escalate(array $company, array $scope, int $id, int $employeeId, DateTimeImmutable $now): string
    {
        $admin = new Administration($this->db);
        return $admin->write(function () use ($admin, $company, $scope, $id, $employeeId, $now): string {
            $organizations = new OrganizationReadModel($this->db);
            $organizations->lock($scope);
            if ($organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']) === null) {
                return 'skipped';
            }
            $requests = new LeaveRequestModel($this->db);
            $request = $requests->findScoped($scope, $id);
            if ($request === null || (int) $request['employee_id'] !== $employeeId
                || ! in_array($request['status'], ['pending', 'cancel_pending'], true)
                || $request['escalation_due_at'] === null || $request['escalation_due_at'] > self::utcStamp($now)) {
                return 'skipped';
            }
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, $employeeId);
            $employee = $employees->requireInOrganization($scope, $employeeId);
            $reviewer = (int) $request['escalation_user_id'];
            $branch = (int) $request['branch_id'];
            if ($reviewer < 1 || in_array($reviewer, [(int) $request['route_primary'], (int) $request['route_secondary']], true)
                || ! $this->eligible($company, $employee, $reviewer)
                || ! (new LeaveReviewAccess($this->db, $company, $reviewer))->covers($branch)) {
                return 'blocked';
            }
            $field = $this->activeField($request, $request['status'] === 'cancel_pending');
            if (! $requests->updateStatus($scope, $id, $request['status'], [$field => $reviewer, 'escalation_due_at' => null])) {
                return 'skipped';
            }
            $admin->record(0, 'leave.reviewer_escalated', $id, $scope + ['branch_id' => $branch], ['reviewer_id' => $request[$field]],
                ['reviewer_id' => $reviewer, 'step' => $field, 'deadline' => $request['escalation_due_at'], 'reason' => 'Review deadline passed']);
            return 'escalated';
        });
    }

    private function activeField(array $request, bool $cancellation): string
    {
        return $request['route_secondary'] !== null && ($cancellation || (int) $request['route_stage'] === 1) ? 'route_secondary' : 'route_primary';
    }

    private function eligible(array $company, array $employee, int $reviewer): bool
    {
        $user = auth()->getProvider()->findById($reviewer);
        return $reviewer !== (int) $employee['user_id'] && $user !== null && $user->isActivated() && ! $user->isBanned()
            && (new LeaveReviewAccess($this->db, $company, $reviewer))->covers((int) $employee['branch_id']);
    }
}
