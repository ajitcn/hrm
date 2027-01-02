<?php

namespace App\Modules\Leave\Services;

use App\Modules\Attendance\Models\AttendanceLeaveDayModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Leave\Models\LeaveLedgerModel;
use App\Modules\Leave\Models\LeaveRequestDayModel;
use App\Modules\Leave\Models\LeaveRequestModel;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class LeaveWorkflow
{
    private EmployeeModel $employees;
    private LeaveRequestModel $requests;
    private LeaveRequestDayModel $days;
    private OrganizationReadModel $organizations;
    private AttendanceLeaveDayModel $attendance;

    public function __construct(private BaseConnection $db)
    {
        $this->employees = new EmployeeModel($db);
        $this->requests = new LeaveRequestModel($db);
        $this->days = new LeaveRequestDayModel($db);
        $this->organizations = new OrganizationReadModel($db);
        $this->attendance = new AttendanceLeaveDayModel($db);
    }

    public function submit(array $employee, int $typeId, string $start, string $end, string $portion, string $reason, string $key, DateTimeImmutable $now, ?int $staff = null): void
    {
        $this->requireReason($reason);
        if (! preg_match('/\A[a-f0-9]{32}\z/', $key)) {
            throw new DomainException('Refresh the page and retry the leave request.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $employee, $typeId, $start, $end, $portion, $reason, $key, $now, $staff): void {
            $current = $this->lockOwnEmployee($employee);
            if ($staff !== null) {
                $company = ['id' => $current['company_id'], 'tenant_id' => $current['tenant_id']];
                $access = \App\Modules\Access\Services\AdminAccess::permissionsForBranch(
                    \App\Modules\Access\Services\AdminAccess::organizationAccess($staff, $company), (int) $current['branch_id']);
                if ($staff === (int) $current['user_id'] || (int) $employee['branch_id'] !== (int) $current['branch_id']
                    || array_diff(['employees', 'leave'], $access) || ! array_intersect(['leave_manage', 'employee_leave_manage'], $access)) {
                    throw new DomainException('Choose another employee within your leave administration scope.');
                }
            }
            $existing = $this->requests->byKey($current, $key);
            if ($existing !== null) {
                if ((int) $existing['type_id'] === $typeId && $existing['start_date'] === $start && $existing['end_date'] === $end
                    && $existing['portion'] === $portion && $existing['reason'] === $reason && (int) ($existing['staff_submitted_by'] ?? 0) === (int) $staff) {
                    return;
                }
                throw new DomainException('Refresh the form before submitting a different request.');
            }
            $type = $this->activeType($current, $typeId);
            if ((new LeaveLedgerModel($this->db))->hasKind($current, $typeId, (int) substr($start, 0, 4), ['carry_out'])) {
                throw new DomainException('This leave balance year is closed.');
            }
            $allocation = (new LeaveSchedule($this->db))->allocate($current, $start, $end, $portion, $now);
            $units = array_sum($allocation);
            (new LeaveEligibility($this->db))->requireAllowed($current, $typeId, $units, $now);
            $occupied = array_merge($this->days->reservedDates($current, $start, $end), $this->attendance->activeDates($current, $start, $end));
            if (array_intersect(array_keys($allocation), $occupied) !== []) {
                throw new DomainException('A requested work date already has pending or approved leave.');
            }
            $rolling = new RollingLeaveCredits($this->db);
            $creditAllocation = $type['balance_required'] ? $rolling->allocation($current, $typeId, $allocation, $now) : [];
            $scope = $this->employeeScope($current);
            $route = (new LeaveRouting($this->db))->forSubmission($current, $typeId, $now);
            if ($staff !== null && in_array($staff, array_map('intval', [$route['route_primary'], $route['route_secondary'], $route['escalation_user_id']]), true)) {
                throw new DomainException('An assigned reviewer cannot submit this request. Ask another HR administrator.');
            }
            $id = (int) $this->requests->insert($scope + [
                'staff_submitted_by' => $staff,
                'branch_id' => $current['branch_id'], 'type_id' => $typeId, 'start_date' => $start, 'end_date' => $end,
                'units' => $units, 'timezone' => $current['timezone'], 'portion' => $portion,
                'status' => 'pending', 'reason' => $reason, 'request_key' => $key, 'created_at' => Administration::now(),
            ] + $route);
            $rolling->reserve($current, $id, $creditAllocation);
            foreach ($allocation as $date => $dayUnits) {
                $this->days->insert($scope + ['request_id' => $id, 'work_date' => $date, 'units' => $dayUnits, 'active_slot' => 1]);
            }
            $admin->record($staff ?? (int) $current['user_id'], 'leave.requested', $id, $scope + ['branch_id' => $current['branch_id']], null,
                ['employee_id' => $current['id'], 'type_id' => $typeId, 'start_date' => $start, 'end_date' => $end, 'units' => $units]);
        });
    }

    public function cancel(array $employee, int $requestId, string $reason, DateTimeImmutable $now): void
    {
        $this->requireReason($reason);
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $employee, $requestId, $reason, $now): void {
            $current = $this->lockOwnEmployee($employee);
            $request = $this->requests->findScoped($current, $requestId);
            if ($request === null || (int) $request['employee_id'] !== (int) $current['id']) {
                throw new DomainException('Select one of your leave requests.');
            }
            $status = $request['status'];
            if (in_array($status, ['cancel_pending', 'cancelled'], true) && $request['cancel_reason'] === $reason) {
                return;
            }
            if ($status === 'pending') {
                $next = 'cancelled';
                $this->days->release($current, $requestId);
            } elseif ($status === 'approved' && $request['cancel_reviewed_at'] === null) {
                $this->requireFuture($request, $now);
                $next = 'cancel_pending';
            } else {
                throw new DomainException('This request is no longer eligible for cancellation.');
            }
            $this->change($current, $requestId, $status, $next, [
                'cancel_reason' => $reason, 'cancel_requested_at' => Administration::now(),
                'escalation_due_at' => $next === 'cancel_pending' ? (new LeaveRouting($this->db))->deadline($request, $now) : null,
            ]);
            $this->audit($admin, (int) $current['user_id'], $request, $status, $next);
        });
    }

    public function review(array $company, array $scope, int $actor, int $requestId, string $expected, string $decision, string $reason, DateTimeImmutable $now): void
    {
        $this->requireReason($reason);
        if (! in_array($expected, ['pending', 'cancel_pending'], true) || ! in_array($decision, ['approve', 'reject'], true)) {
            throw new DomainException('Choose a valid leave decision.');
        }
        $target = $this->requests->findScoped($scope, $requestId);
        if ($target === null) {
            throw new DomainException('Select a leave request in your organization.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $company, $scope, $actor, $requestId, $target, $expected, $decision, $reason, $now): void {
            $this->organizations->lock($scope);
            $employeeId = (int) $target['employee_id'];
            $this->employees->lockForChange($scope, $employeeId);
            $employee = $this->employees->requireInOrganization($scope, $employeeId);
            $request = $this->requests->findScoped($scope, $requestId);
            if ((int) ($request['staff_submitted_by'] ?? 0) === $actor) {
                throw new DomainException('Another reviewer must decide a leave request you submitted.');
            }
            (new LeaveReviewAccess($this->db, $company, $actor))->requireReview(
                $employee, (int) $request['branch_id'], $this->employees->reportingManagerAccount($employee),
            );
            $cancellation = $expected === 'cancel_pending';
            $assigned = (new LeaveRouting($this->db))->assigned($request, $cancellation);
            if (! $cancellation && $decision === 'approve' && (int) $request['route_stage'] === 1
                && (int) $request['route_primary'] === $actor && $request['first_review_reason'] === $reason) {
                return;
            }
            if ($assigned !== null && $actor !== $assigned) {
                throw new DomainException('This leave request is assigned to a different reviewer.');
            }
            $next = $cancellation ? ($decision === 'approve' ? 'cancelled' : 'approved') : ($decision === 'approve' ? 'approved' : 'rejected');
            $prefix = $cancellation ? 'cancel_' : '';
            if ($request['status'] !== $expected) {
                if ($request['status'] === $next && (int) $request[$prefix . 'reviewer_id'] === $actor
                    && $request[$prefix . 'review_reason'] === $reason) {
                    return;
                }
                throw new DomainException('This request has changed. Refresh the inbox before reviewing it.');
            }

            if (! $cancellation && $decision === 'approve' && $request['route_secondary'] !== null && (int) $request['route_stage'] === 0) {
                $this->change($employee, $requestId, 'pending', 'pending', [
                    'route_stage' => 1, 'first_reviewed_at' => Administration::now(), 'first_review_reason' => $reason,
                    'escalation_due_at' => (new LeaveRouting($this->db))->deadline($request, $now),
                ]);
                $this->audit($admin, $actor, $request, 'pending', 'first_approved');
                return;
            }

            if ($decision === 'approve') {
                if ($cancellation) {
                    $this->requireFuture($request, $now);
                    $this->attendance->revokeManaged($employee, $requestId, [
                        'revoked_at' => Administration::now(), 'revoked_by' => $actor, 'revocation_reason' => $reason,
                    ]);
                    $this->postLedger($employee, $request, $actor, 'reversal', (int) $request['units'], $reason);
                    (new RollingLeaveCredits($this->db))->reconcileYearBoundary($employee, $request, $actor, true);
                } else {
                    $this->approve($employee, $request, $actor, $reason, $now);
                }
            }
            if (in_array($next, ['cancelled', 'rejected'], true)) {
                $this->days->release($employee, $requestId);
            }
            $this->change($employee, $requestId, $expected, $next, [
                $prefix . 'reviewer_id' => $actor, $prefix . 'reviewed_at' => Administration::now(), $prefix . 'review_reason' => $reason,
                'escalation_due_at' => null,
            ]);
            $this->audit($admin, $actor, $request, $expected, $next);
        });
    }

    private function approve(array $employee, array $request, int $actor, string $reason, DateTimeImmutable $now): void
    {
        $branch = $this->organizations->activeBranch($this->employeeScope($employee, false), (int) $employee['branch_id']);
        if (! $employee['active'] || $branch === null || (int) $employee['branch_id'] !== (int) $request['branch_id']
            || $branch['timezone'] !== $request['timezone']) {
            throw new DomainException('The employee’s branch or employment changed. Reject this request and have the employee submit again.');
        }
        $employee['timezone'] = $branch['timezone'];
        $typeId = (int) $request['type_id'];
        $type = $this->activeType($employee, $typeId);
        $start = $request['start_date'];
        $end = $request['end_date'];
        $allocation = (new LeaveSchedule($this->db))->allocate($employee, $start, $end, $request['portion'], $now);
        $stored = array_map('intval', array_column($this->days->forRequest($employee, (int) $request['id']), 'units', 'work_date'));
        if ($allocation !== $stored || array_intersect(array_keys($allocation), $this->attendance->activeDates($employee, $start, $end)) !== []) {
            throw new DomainException('The calendar or existing leave changed. Reject this request and ask for a new one.');
        }
        if ($type['balance_required'] && (new LeaveBalances($this->db))->available($employee, $typeId, (int) substr($start, 0, 4), $now) < 0) {
            throw new DomainException('The balance no longer covers the reserved dates.');
        }
        (new RollingLeaveCredits($this->db))->reconcileYearBoundary($employee, $request, $actor, false);
        $this->postLedger($employee, $request, $actor, 'usage', -(int) $request['units'], $reason);
        foreach (array_keys($allocation) as $date) {
            $this->attendance->insert($this->employeeScope($employee) + [
                'branch_id' => $request['branch_id'], 'work_date' => $date, 'portion' => $request['portion'],
                'reference' => 'Leave request #' . $request['id'], 'actor_id' => $actor, 'active_slot' => 1,
                'leave_request_id' => $request['id'], 'request_key' => substr(hash('sha256', 'leave:' . $request['id'] . ':' . $date), 0, 32),
                'created_at' => Administration::now(),
            ]);
        }
    }

    private function lockOwnEmployee(array $employee): array
    {
        $this->organizations->lock($employee);
        $this->employees->lockForChange($employee, (int) $employee['id']);
        $current = $this->employees->activeForAccount((int) $employee['user_id']);
        if ($current === null || (int) $current['id'] !== (int) $employee['id']) {
            throw new DomainException('Employee self-service access is unavailable.');
        }
        return $current;
    }

    private function activeType(array $scope, int $typeId): array
    {
        $type = (new LeaveTypeModel($this->db))->findScoped($scope, $typeId);
        if ($type === null || $type['archived_at'] !== null) {
            throw new DomainException('Select an active leave type in your organization.');
        }
        return $type;
    }

    private function requireFuture(array $request, DateTimeImmutable $now): void
    {
        if ($request['start_date'] <= $now->setTimezone(new DateTimeZone($request['timezone']))->format('Y-m-d')) {
            throw new DomainException('Cancellation can be approved only before the leave starts.');
        }
    }

    private function requireReason(string $reason): void
    {
        if (trim($reason) === '' || mb_strlen($reason) > 500) {
            throw new DomainException('Enter a reason of up to 500 characters.');
        }
    }

    private function employeeScope(array $employee, bool $includeEmployee = true): array
    {
        $scope = ['tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id']];
        return $includeEmployee ? $scope + ['employee_id' => $employee['id']] : $scope;
    }

    private function postLedger(array $employee, array $request, int $actor, string $kind, int $units, string $reason): void
    {
        (new LeaveLedgerModel($this->db))->insert($this->employeeScope($employee) + [
            'type_id' => $request['type_id'], 'request_id' => $request['id'], 'balance_year' => (int) substr($request['start_date'], 0, 4),
            'units' => $units, 'kind' => $kind, 'reason' => $reason, 'actor_id' => $actor, 'created_at' => Administration::now(),
        ]);
    }

    private function change(array $scope, int $id, string $status, string $next, array $changes): void
    {
        if (! $this->requests->updateStatus($scope, $id, $status, $changes + ['status' => $next])) {
            throw new DomainException('The request changed before it could be saved.');
        }
    }

    private function audit(Administration $admin, int $actor, array $request, string $before, string $after): void
    {
        // Reasons stay in the authorized request or ledger, rather than the general audit feed.
        $admin->record($actor, 'leave.' . $after, (int) $request['id'], $request, ['status' => $before],
            ['status' => $after, 'employee_id' => $request['employee_id'], 'type_id' => $request['type_id']]);
    }
}
