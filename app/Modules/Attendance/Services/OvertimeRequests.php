<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\OvertimeRequestModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeSchedule;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Services\PayrollInputs;
use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class OvertimeRequests
{
    public const STATUS = ['pending' => 'Awaiting review', 'approved' => 'Approved', 'declined' => 'Declined', 'payroll' => 'Sent to payroll'];

    private Administration $admin;
    private OvertimeRequestModel $requests;
    private EmployeeModel $employees;
    private OrganizationReadModel $organizations;

    public function __construct(private BaseConnection $db)
    {
        $this->admin = new Administration($db);
        $this->requests = new OvertimeRequestModel($db);
        $this->employees = new EmployeeModel($db);
        $this->organizations = new OrganizationReadModel($db);
    }

    public function submit(array $employee, int $actor, array $form): void
    {
        $date = $form['work_date'] ?? '';
        $key = $form['request_key'] ?? '';
        $minutes = WorkInput::id($form['minutes'] ?? null, 'Enter the extra worked time in whole minutes.');
        $reason = WorkInput::text($form['reason'] ?? null, 3, 200, 'Enter a reason of 3 to 200 characters.');
        if (! is_string($date) || ! AttendanceDates::validDate($date) || $date < '1000-01-01'
            || ! is_string($key) || preg_match('/\A[a-f0-9]{32}\z/', $key) !== 1 || $minutes > 1440) {
            throw new DomainException('Select a work date and enter up to 1,440 minutes.');
        }
        $scope = $this->scope($employee);
        $this->admin->write(function () use ($scope, $employee, $actor, $date, $key, $minutes, $reason): void {
            $this->organizations->lock($scope);
            $this->employees->lockForChange($scope, (int) $employee['id']);
            $current = $this->employees->activeForAccount($actor);
            if ($current === null || (int) $current['id'] !== (int) $employee['id']) {
                throw new DomainException('Employee access denied.');
            }
            $today = (new DateTimeImmutable('now', new DateTimeZone($current['timezone'])))->format('Y-m-d');
            if ($date > $today) {
                throw new DomainException('Choose a completed work date.');
            }
            $existing = $this->requests->byRequest($current, $key);
            if ($existing !== null) {
                if ($existing['work_date'] === $date && (int) $existing['minutes'] === $minutes && $existing['reason'] === $reason) {
                    return;
                }
                throw new DomainException('Open a new overtime form for a different request.');
            }
            if ($this->requests->byDay($current, $date) !== null) {
                throw new DomainException('There is already an overtime request for this work date.');
            }
            $facts = $this->evidence($current, $date, (int) $current['branch_id'], $minutes);
            $record = $scope + [
                'employee_id' => $current['id'], 'branch_id' => $current['branch_id'], 'work_date' => $date,
                'request_key' => $key, 'minutes' => $minutes, 'recorded_minutes' => $facts,
                'reason' => $reason, 'status' => 'pending', 'revision' => 1, 'submitted_at' => Administration::now(),
            ];
            $id = $this->requests->add($record);
            $this->audit($record + ['id' => $id], $actor, 'submitted', null);
        });
    }

    public function actions(array $company, array $employee, array $record, array $permissions, int $actor): array
    {
        if ((int) $employee['user_id'] === $actor) {
            return [];
        }
        if ($record['status'] === 'pending' && (new AttendanceReviewAccess($this->db, $company, $actor))->canReview(
            $employee, (int) $record['branch_id'], $this->employees->reportingManagerAccount($employee),
        )) {
            return ['approve', 'decline'];
        }
        if ($record['status'] === 'approved' && (int) $record['decided_by'] !== $actor
            && array_diff(['employees', 'payroll_inputs', 'attendance'], $permissions) === []) {
            return ['payroll'];
        }
        return [];
    }

    public function change(array $company, array $record, ?array $branches, array $permissions, int $actor, array $form): void
    {
        $action = WorkInput::text($form['action'] ?? null, 1, 16, 'Select an overtime action.');
        $reason = WorkInput::text($form['reason'] ?? null, 3, 200, 'Enter a reason of 3 to 200 characters.');
        $revision = WorkInput::id($form['revision'] ?? null, 'Reload the overtime request.');
        $scope = $this->scope($record);
        $id = (int) $record['id'];
        $employeeId = (int) $record['employee_id'];
        $this->admin->write(function () use ($scope, $company, $id, $employeeId, $branches, $permissions, $actor, $form, $action, $reason, $revision): void {
            $this->organizations->lock($scope);
            $this->employees->lockForChange($scope, $employeeId);
            $employee = $this->employees->requireInOrganization($scope, $employeeId);
            $record = $this->requests->record($scope, $id, $branches, null);
            if ($record === null || (int) $record['revision'] !== $revision
                || ! in_array($action, $this->actions($company, $employee, $record, $permissions, $actor), true)) {
                throw new DomainException('This overtime action is unavailable or the request has changed.');
            }
            $changes = match ($action) {
                'approve' => ['status' => 'approved', 'recorded_minutes' => $this->evidence(
                    $employee, $record['work_date'], (int) $record['branch_id'], (int) $record['minutes'],
                )],
                'decline' => ['status' => 'declined'],
                'payroll' => $this->payroll($company, $employee, $record, $form, $actor),
            };
            $changes['revision'] = $revision + 1;
            if ($action !== 'payroll') {
                $changes += ['decided_by' => $actor, 'decided_at' => Administration::now(), 'decision_reason' => $reason];
            }
            if (! $this->requests->revise($scope, $id, $revision, $changes)) {
                throw new DomainException('This overtime request changed. Reload it before continuing.');
            }
            $this->audit($changes + $record, $actor, $action, $record['status'], $reason);
        });
    }

    private function evidence(array $employee, string $date, int $branch, int $minutes): int
    {
        $recorded = (new AttendanceRecords($this->db))->completedMinutesOn($employee, $date, $branch);
        if ($recorded === null || $recorded < $minutes) {
            throw new DomainException('Complete attendance and clear outstanding corrections before requesting these minutes.');
        }
        $zone = $this->organizations->branchTimezone($this->scope($employee), $branch);
        $plan = (new EmployeeSchedule($this->db))->onDate($employee, $date);
        if ($zone === null || $plan === null) {
            throw new DomainException('A dated shift assignment is required to review overtime.');
        }
        $next = (new DateTimeImmutable($date, new DateTimeZone($zone)))->modify('+1 day')->format('Y-m-d');
        $window = AttendanceDates::shiftWindow($date, $next, $plan['shift']['details'] ?? '', $zone);
        if ($window === null || $recorded - $minutes < intdiv($window['end'] - $window['start'], 60)) {
            throw new DomainException('Requested overtime must fit within the recorded minutes above the assigned shift.');
        }
        return $recorded;
    }

    private function payroll(array $company, array $employee, array $record, array $form, int $actor): array
    {
        $recorded = $this->evidence($employee, $record['work_date'], (int) $record['branch_id'], (int) $record['minutes']);
        if ($recorded !== (int) $record['recorded_minutes']) {
            throw new DomainException('Attendance has changed since this overtime was approved. Have payroll reconcile the source first.');
        }
        $rate = WorkInput::text($form['rate'] ?? null, 1, 9, 'Enter the approved hourly overtime rate.');
        if (preg_match('/\A(\d{1,6})(?:\.(\d{1,2}))?\z/', $rate, $parts) !== 1) {
            throw new DomainException('Enter the approved hourly overtime rate with up to two decimal places.');
        }
        $rateMinor = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        $amount = intdiv((int) $record['minutes'] * $rateMinor + 30, 60);
        if ($amount <= 0) {
            throw new DomainException('Use a positive overtime amount.');
        }
        $month = $form['month'] ?? null;
        if (! is_string($month) || $month < substr($record['work_date'], 0, 7)) {
            throw new DomainException('Choose an open payroll month on or after the work date.');
        }
        $input = (new PayrollInputs($this->db))->create($this->scope($record), $actor, [
            'employee_id' => $employee['id'], 'month' => $month, 'category' => 'overtime',
            'amount' => EmployeePayrollProfilePresenter::decimal($amount), 'input_reason' => 'Approved overtime request #' . $record['id'],
            'reference' => 'HRM-OVERTIME-' . $record['id'], 'request_key' => bin2hex(random_bytes(16)),
        ], source: 'overtime');
        return ['status' => 'payroll', 'payroll_input_id' => $input, 'currency' => $company['currency'],
            'rate_minor' => $rateMinor, 'amount_minor' => $amount];
    }

    private function audit(array $record, int $actor, string $action, ?string $before, string $reason = ''): void
    {
        $this->admin->record($actor, 'overtime.' . $action, (int) $record['id'], $this->scope($record) + ['branch_id' => $record['branch_id']],
            $before === null ? null : ['status' => $before], [
                'status' => $record['status'], 'work_date' => $record['work_date'], 'revision' => $record['revision'], 'reason' => $reason,
            ]);
    }

    private function scope(array $employee): array
    {
        return array_intersect_key($employee, array_flip(['tenant_id', 'company_id']));
    }
}
