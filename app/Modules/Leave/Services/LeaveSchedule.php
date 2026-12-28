<?php

namespace App\Modules\Leave\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeScheduleModel;
use App\Modules\Employees\Services\WeeklyOffPattern;
use App\Modules\Leave\Models\LeaveHolidayModel;
use App\Modules\Leave\Models\FloatingHolidayPickModel;
use App\Modules\Planner\Models\ShiftRosterModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class LeaveSchedule
{
    public const PORTIONS = ['full' => 'Full day', 'first_half' => 'First half', 'second_half' => 'Second half'];

    public function __construct(private BaseConnection $db)
    {
    }

    public function allocate(array $employee, string $start, string $end, string $portion, DateTimeImmutable $now): array
    {
        if (! AttendanceDates::validDate($start) || ! AttendanceDates::validDate($end)) {
            throw new DomainException('Enter a valid start date and end date.');
        }
        if ($end < $start) {
            throw new DomainException('End date must be on or after the start date.');
        }
        if (substr($start, 0, 4) !== substr($end, 0, 4)) {
            throw new DomainException('Submit separate requests for dates in different calendar years.');
        }
        if (! isset(self::PORTIONS[$portion])) {
            throw new DomainException('Choose a valid leave portion.');
        }
        if ($portion !== 'full' && $start !== $end) {
            throw new DomainException('Choose the same start and end date for half-day leave.');
        }
        $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
        $placement = (new EmployeeHistoryModel($this->db))->attendancePlacementSince($employee);
        $employment = is_string($profile['start_date'] ?? null) ? $profile['start_date'] : '';
        if ($start < max($employment, $placement ?? '')) {
            throw new DomainException('These dates precede your recorded employment or current branch assignment.');
        }
        $zone = new DateTimeZone($employee['timezone']);
        $today = $now->setTimezone($zone)->format('Y-m-d');
        $holidays = (new LeaveHolidayModel($this->db))->forBranch($employee, (int) $employee['branch_id'], $start, $end)
            + (new FloatingHolidayPickModel($this->db))->dates($employee, $start, $end);
        $defaults = (new EmployeeModel($this->db))->dashboardAssignments($employee);
        $employeeScope = $employee + ['employee_id' => $employee['id']];
        $versions = array_reverse((new EmployeeScheduleModel($this->db))->historyForEmployee($employeeScope));
        $roster = new ShiftRosterModel($this->db);
        $version = 0;
        $schedule = null;
        $result = [];
        for ($day = new DateTimeImmutable($start, $zone); $day->format('Y-m-d') <= $end; $day = $day->modify('+1 day')) {
            $date = $day->format('Y-m-d');
            while (isset($versions[$version]) && $versions[$version]['effective_date'] <= $date) {
                $schedule = json_decode($versions[$version++]['assignments'], true, flags: JSON_THROW_ON_ERROR);
            }
            if (isset($holidays[$date])) {
                continue;
            }
            $plan = $schedule ?? ($date >= $today ? $defaults : []);
            $daysOff = $plan['weekly_off']['details'] ?? null;
            if ($daysOff === null || $daysOff === '') {
                throw new DomainException('A weekly-off assignment is required for ' . display_date($date) . '. Ask HR to check your schedule.');
            }
            if (! WeeklyOffPattern::isOff($daysOff, $day)) {
                $override = $portion === 'full' ? null : $roster->current($employee, $date)['shift_snapshot'] ?? null;
                if ($portion !== 'full' && $override === null && empty($plan['shift']['details'])) {
                    throw new DomainException('An assigned shift is required for half-day leave.');
                }
                $result[$date] = $portion === 'full' ? 2 : 1;
            }
        }
        if ($result === []) {
            throw new DomainException('This date range contains only holidays or weekly days off.');
        }
        return $result;
    }
}
