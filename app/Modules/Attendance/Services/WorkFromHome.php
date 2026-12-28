<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceLeaveDayModel;
use App\Modules\Attendance\Models\WorkFromHomeModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Leave\Services\LeaveSchedule;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Organizations\Services\PolicyDefaults;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class WorkFromHome
{
    public const STATUS = ['pending' => 'Awaiting review', 'approved' => 'Approved', 'declined' => 'Declined', 'withdrawn' => 'Withdrawn'];

    private WorkFromHomeModel $model;
    private EmployeeModel $employees;
    private Administration $admin;
    private OrganizationReadModel $organizations;

    public function __construct(private BaseConnection $db)
    {
        $this->model = new WorkFromHomeModel($db);
        $this->employees = new EmployeeModel($db);
        $this->admin = new Administration($db);
        $this->organizations = new OrganizationReadModel($db);
    }

    public function request(array $employee, int $actor, array $form): void
    {
        $date = $form['work_date'] ?? '';
        $portion = WorkInput::text($form['portion'] ?? null, 1, 12, 'Choose a full or half day.');
        $reason = WorkInput::text($form['reason'] ?? null, 3, 200, 'Enter a reason of 3 to 200 characters.');
        $key = $form['request_key'] ?? '';
        if (! is_string($date) || ! AttendanceDates::validDate($date) || ! isset(LeaveSchedule::PORTIONS[$portion])
            || ! is_string($key) || preg_match('/\A[a-f0-9]{32}\z/', $key) !== 1) {
            throw new DomainException('Choose a valid date and portion.');
        }
        $this->admin->write(function () use ($employee, $actor, $date, $portion, $key, $reason): void {
            $scope = $this->scope($employee);
            $this->organizations->lock($scope);
            $this->employees->lockForChange($employee, (int) $employee['id']);
            $current = $this->employees->activeForAccount($actor);
            if ($current === null || (int) $current['id'] !== (int) $employee['id']) {
                throw new DomainException('Employee access denied.');
            }
            $existing = $this->model->byKey($current, $key);
            if ($existing !== null) {
                if ($existing['work_date'] === $date && $existing['portion'] === $portion && $existing['reason'] === $reason) {
                    return;
                }
                throw new DomainException('Open a new form to request a different day.');
            }
            $units = $portion === 'full' ? 2 : 1;
            $limit = $this->requireAvailable($current, $date, $portion, $units);
            if ($this->model->activeDay($current, $date) !== null) {
                throw new DomainException('There is already an active request for this date.');
            }
            $record = $scope + [
                'employee_id' => $current['id'], 'branch_id' => $current['branch_id'], 'work_date' => $date,
                'portion' => $portion, 'units' => $units, 'policy_limit' => $limit, 'status' => 'pending', 'active_slot' => 1,
                'reason' => $reason, 'request_key' => $key, 'requested_at' => Administration::now(),
            ];
            $id = $this->model->add($record);
            $this->admin->record($actor, 'wfh.requested', $id, $scope + ['branch_id' => $current['branch_id']], null,
                ['work_date' => $date, 'portion' => $portion, 'limit' => $limit]);
        });
    }

    public function decide(array $scope, ?array $company, ?array $branches, ?int $owner, int $actor, int $id, array $form): void
    {
        $action = WorkInput::text($form['decision'] ?? null, 1, 12, 'Select an available WFH decision.');
        $reason = WorkInput::text($form['reason'] ?? null, 3, 200, 'Enter a reason of 3 to 200 characters.');
        if (! in_array($action, $owner === null ? ['approved', 'declined'] : ['withdrawn'], true)) {
            throw new DomainException('Select an available WFH decision.');
        }
        $initial = $this->model->visible($scope, $branches, $owner)->where('hr_wfh_requests.id', $id)->get()->getRowArray()
            ?? throw new DomainException('This request is unavailable.');
        $employeeId = (int) $initial['employee_id'];
        $this->admin->write(function () use ($scope, $company, $branches, $owner, $actor, $id, $action, $reason, $employeeId): void {
            $this->organizations->lock($scope);
            $this->employees->lockForChange($scope, $employeeId);
            $record = $this->model->visible($scope, $branches, $owner)->where('hr_wfh_requests.id', $id)->get()->getRowArray();
            if ($record === null || $record['status'] !== 'pending') {
                throw new DomainException('This request is unavailable or has already been reviewed.');
            }
            $employee = $this->employees->requireInOrganization($scope, $employeeId);
            $branch = (int) $record['branch_id'];
            $current = $this->employees->activeForAccount((int) $employee['user_id']);
            if ($owner === null) {
                (new AttendanceReviewAccess($this->db, $company, $actor))->requireReview(
                    $employee, $branch, $this->employees->reportingManagerAccount($employee),
                );
            } elseif ((int) $employee['user_id'] !== $actor) {
                throw new DomainException('This request belongs to another employee.');
            }
            $limit = (int) $record['policy_limit'];
            if ($action === 'approved') {
                if ($current === null || (int) $current['branch_id'] !== $branch) {
                    throw new DomainException('The employee’s assignment changed. Ask for a new request.');
                }
                $limit = $this->requireAvailable($current, $record['work_date'], $record['portion'], 0);
            }
            if (! $this->model->decide($scope, $id, [
                'status' => $action, 'active_slot' => $action === 'approved' ? 1 : null, 'policy_limit' => $limit,
                'reviewer_id' => $actor, 'decision_reason' => $reason, 'decided_at' => Administration::now(),
            ])) {
                throw new DomainException('This request already has a decision.');
            }
            $this->admin->record($actor, 'wfh.' . $action, $id, $this->scope($record) + ['branch_id' => $branch],
                ['status' => 'pending'], ['status' => $action, 'work_date' => $record['work_date'], 'limit' => $limit]);
        });
    }

    private function requireAvailable(array $employee, string $date, string $portion, int $additional): int
    {
        $now = new DateTimeImmutable('now', new DateTimeZone($employee['timezone']));
        if ($date < $now->format('Y-m-d')) {
            throw new DomainException('Choose today or a future date.');
        }
        $branch = (int) $employee['branch_id'];
        (new LeaveSchedule($this->db))->allocate($employee, $date, $date, $portion, $now);
        $leave = (new AttendanceLeaveDayModel($this->db))->activeOn($employee, $date, $branch);
        if ($leave !== null && ($portion === 'full' || $leave['portion'] === 'full' || $leave['portion'] === $portion)) {
            throw new DomainException('Approved leave overlaps with this work-from-home period.');
        }
        $settings = (new PolicyDefaults($this->db))->onDate($employee, $branch, 'work', $date);
        $limit = (int) ($settings['wfh_monthly_half_days'] ?? 0);
        if ($limit === 0 || $this->model->reservedUnits($employee, substr($date, 0, 7)) + $additional > $limit) {
            throw new DomainException('The branch policy has no remaining WFH allowance for this month.');
        }
        return $limit;
    }

    private function scope(array $employee): array
    {
        return array_intersect_key($employee, array_flip(['tenant_id', 'company_id']));
    }
}
