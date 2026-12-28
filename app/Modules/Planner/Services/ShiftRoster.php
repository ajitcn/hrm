<?php

namespace App\Modules\Planner\Services;

use App\Modules\Attendance\Models\AttendanceLeaveDayModel;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeSchedule;
use App\Modules\Employees\Services\WeeklyOffPattern;
use App\Modules\Leave\Models\LeaveHolidayModel;
use App\Modules\Leave\Models\FloatingHolidayPickModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Planner\Models\ShiftRosterModel;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class ShiftRoster
{
    private Administration $admin;
    private OrganizationReadModel $organizations;
    private EmployeeModel $employees;
    private ShiftRosterModel $roster;

    public function __construct(private BaseConnection $db)
    {
        $this->admin = new Administration($db);
        $this->organizations = new OrganizationReadModel($db);
        $this->employees = new EmployeeModel($db);
        $this->roster = new ShiftRosterModel($db);
    }

    public function assign(array $scope, ?array $branches, int $actor, array $form): void
    {
        $employeeId = WorkInput::id($form['employee_id'] ?? null, 'Select an available employee.');
        $shiftId = ($form['shift_id'] ?? '') === '' ? null : WorkInput::id($form['shift_id'], 'Select an available shift.');
        $reason = WorkInput::text($form['reason'] ?? null, 3, 160, 'Enter a reason of 3 to 160 characters.');
        $date = $this->date($form['work_date'] ?? null);
        $expected = filter_var($form['revision'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($expected === false) {
            throw new DomainException('Reload the roster before continuing.');
        }
        $this->admin->write(function () use ($scope, $branches, $actor, $employeeId, $shiftId, $reason, $date, $expected): void {
            $this->organizations->lock($scope);
            $employee = $this->lock($scope, $employeeId);
            $this->checkDate($employee, $date, $shiftId !== null);
            if ((int) $employee['user_id'] === $actor || ($branches !== null && ! in_array((int) $employee['branch_id'], $branches, true))) {
                throw new DomainException('Choose a different employee in your roster scope.');
            }
            $master = $shiftId === null ? null : $this->shiftMaster($scope, $shiftId);
            $current = $this->roster->current($employee, $date);
            $rev = (int) ($current['revision'] ?? 0);
            if ($rev !== $expected) {
                throw new DomainException('This shift changed. Reload the roster before continuing.');
            }
            if ($master === null && ($current['shift_snapshot'] ?? null) === null) {
                return;
            }
            $this->append($employee, $date, $current, $master, $actor, $reason);
        });
    }

    private function date(mixed $value): string
    {
        if (! is_string($value) || ! AttendanceDates::validDate($value)) {
            throw new DomainException('Choose a valid roster date.');
        }
        return $value;
    }

    private function checkDate(array $employee, string $date, bool $working): void
    {
        $zone = new DateTimeZone($employee['timezone']);
        $today = (new DateTimeImmutable('today', $zone))->format('Y-m-d');
        if ($date <= $today) {
            throw new DomainException('Choose a future date so existing attendance is preserved.');
        }
        if (! $working) {
            return;
        }
        $branch = (int) $employee['branch_id'];
        $plan = (new EmployeeSchedule($this->db))->onDate($employee, $date) ?? $this->employees->dashboardAssignments($employee);
        $off = WeeklyOffPattern::isOff($plan['weekly_off']['details'] ?? null, new DateTimeImmutable($date, $zone));
        if ($off || isset((new LeaveHolidayModel($this->db))->forBranch($employee, $branch, $date, $date)[$date])
            || isset((new FloatingHolidayPickModel($this->db))->dates($employee, $date, $date)[$date])
            || (new AttendanceLeaveDayModel($this->db))->activeOn($employee, $date, $branch) !== null) {
            throw new DomainException('Choose a roster workday without a holiday or approved leave.');
        }
    }

    private function shiftMaster(array $scope, int $id): array
    {
        $choices = array_column($this->organizations->shiftOptions($scope), null, 'id');
        return $this->shiftSnapshot($choices[$id] ?? []);
    }

    private function shiftSnapshot(array $shift): array
    {
        if (empty($shift['details']) || empty($shift['name'])) {
            throw new DomainException('Select a configured shift for each employee.');
        }
        return ['id' => (int) $shift['id'], 'name' => $shift['name'], 'details' => $shift['details']];
    }

    private function append(array $employee, string $date, ?array $current, ?array $shift, int $actor, string $reason): void
    {
        $scope = $this->scope($employee);
        $record = $scope + [
            'employee_id' => $employee['id'], 'branch_id' => $employee['branch_id'], 'work_date' => $date, 'actor_id' => $actor,
            'shift_snapshot' => $shift === null ? null : json_encode($shift, JSON_THROW_ON_ERROR),
            'revision' => (int) ($current['revision'] ?? 0) + 1, 'recorded_at' => Administration::now(),
        ];
        $id = $this->roster->append($record);
        $this->admin->record($actor, 'shift_roster.revised', $id, $scope + ['branch_id' => $employee['branch_id']],
            $current === null ? null : ['revision' => $current['revision'], 'shift' => $current['shift_snapshot']],
            ['employee_id' => $employee['id'], 'date' => $date, 'revision' => $record['revision'], 'shift' => $shift, 'reason' => $reason]);
    }

    private function lock(array $scope, int $id): array
    {
        $this->employees->lockForChange($scope, $id);
        $row = $this->employees->requireInOrganization($scope, $id, true);
        $employee = $this->employees->activeForAccount((int) $row['user_id']);
        if ($employee === null || (int) $employee['id'] !== $id) {
            throw new DomainException('Select an active roster employee.');
        }
        return $employee;
    }

    private function scope(array $record): array
    {
        return array_intersect_key($record, array_flip(['tenant_id', 'company_id']));
    }
}
