<?php

namespace App\Modules\Work\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Work\Models\TimesheetModel;
use App\Modules\Work\Models\WorkProjectModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class Timesheets
{
    public const STATES = ['pending' => 'Pending review', 'approved' => 'Approved', 'rejected' => 'Rejected', 'withdrawn' => 'Withdrawn'];

    public function __construct(private BaseConnection $db)
    {
    }

    public function submit(array $employee, int $actor, array $form, DateTimeImmutable $now): int
    {
        $date = $form['work_date'] ?? '';
        $minutes = filter_var($form['minutes'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1440]]);
        $description = WorkInput::text($form['description'] ?? null, 3, 500, 'Describe the work in 3 to 500 characters.');
        $key = $form['request_key'] ?? null;
        $project = ($form['project_id'] ?? '') === '' ? null : WorkInput::id($form['project_id'], 'Choose an available project.');
        if (! is_string($date) || ! AttendanceDates::validDate($date) || $minutes === false
            || ! is_string($key) || preg_match('/\A[a-f0-9]{32}\z/', $key) !== 1) {
            throw new DomainException('Enter a valid date and duration, then submit from the current timesheet form.');
        }
        $admin = new Administration($this->db);
        return $admin->write(function () use ($employee, $actor, $date, $minutes, $description, $project, $key, $now, $admin): int {
            (new OrganizationReadModel($this->db))->lock($employee);
            $current = $this->lockSelf($employee, $actor);
            $model = new TimesheetModel($this->db);
            $prior = $model->byKey($current, $key);
            if ($prior !== null) {
                if ($prior['work_date'] === $date && (int) $prior['minutes'] === $minutes
                    && (int) $prior['project_id'] === (int) $project && $prior['description'] === $description) {
                    return (int) $prior['id'];
                }
                throw new DomainException('Open a new timesheet form before changing a submitted entry.');
            }
            $today = $now->setTimezone(new DateTimeZone($current['timezone']))->format('Y-m-d');
            $profile = json_decode($current['onboarding_profile'] ?? '', true) ?: [];
            if ($date > $today || $date < ($profile['start_date'] ?? '')) {
                throw new DomainException('Enter a work date within your employment up to today.');
            }
            $projectRow = $project === null ? null : (new WorkProjectModel($this->db))->forBranch($current, (int) $current['branch_id'], $project, true);
            if ($project !== null && ($projectRow === null || $projectRow['archived_at'] !== null)) {
                throw new DomainException('Choose an available project for your home branch.');
            }
            if ($model->recordedMinutes($current, $date) + $minutes > 1440) {
                throw new DomainException('Pending and approved timesheet entries can total at most 24 hours per day.');
            }
            $id = $model->add($current, [
                'project_id' => $project, 'work_date' => $date, 'minutes' => $minutes, 'description' => $description,
                'timezone' => $current['timezone'], 'request_key' => $key, 'status' => 'pending', 'submitted_at' => Administration::now(),
            ]);
            $admin->record($actor, 'timesheet.submitted', $id, $current, null, ['work_date' => $date, 'status' => 'pending']);
            return $id;
        });
    }

    public function withdraw(array $employee, int $actor, int $id, mixed $input): void
    {
        $reason = $this->reason($input);
        $admin = new Administration($this->db);
        $admin->write(function () use ($employee, $actor, $id, $reason, $admin): void {
            $current = $this->lockSelf($employee, $actor);
            $this->resolve($current, $actor, $id, 'withdrawn', $reason, $admin);
        });
    }

    public function review(array $scope, ?array $branches, int $actor, int $id, string $decision, mixed $input): void
    {
        $reason = $this->reason($input);
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw new DomainException('Choose an approval decision.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $branches, $actor, $id, $decision, $reason, $admin): void {
            $entry = (new TimesheetModel($this->db))->findInScope($scope, $id);
            if ($entry === null) {
                throw new DomainException('This timesheet is unavailable.');
            }
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, (int) $entry['employee_id']);
            $owner = $employees->requireInOrganization($scope, (int) $entry['employee_id']);
            if ((int) $owner['user_id'] === $actor || ($branches !== null
                && (! in_array((int) $entry['branch_id'], $branches, true) || ! in_array((int) $owner['branch_id'], $branches, true)))) {
                throw new DomainException('A separate reviewer needs access to the recorded and current branches.');
            }
            $this->resolve($owner, $actor, $id, $decision, $reason, $admin);
        });
    }

    private function lockSelf(array $employee, int $actor): array
    {
        $employees = new EmployeeModel($this->db);
        $employees->lockForChange($employee, (int) $employee['id']);
        $current = $employees->activeForAccount($actor);
        if ($current === null || (int) $current['id'] !== (int) $employee['id']) {
            throw new DomainException('Employee access denied.');
        }
        return $current;
    }

    private function reason(mixed $input): string
    {
        return WorkInput::text($input, 3, 240, 'Enter a reason of 3 to 240 characters.');
    }

    private function resolve(array $owner, int $actor, int $id, string $status, string $reason, Administration $admin): void
    {
        if (! (new TimesheetModel($this->db))->resolve($owner, $id, [
            'status' => $status, 'review_reason' => $reason, 'reviewer_id' => $actor, 'reviewed_at' => Administration::now(),
        ])) {
            throw new DomainException('This timesheet is unavailable or has already been resolved.');
        }
        $admin->record($actor, 'timesheet.' . $status, $id, $owner, ['status' => 'pending'], ['status' => $status, 'reason' => $reason]);
    }
}
