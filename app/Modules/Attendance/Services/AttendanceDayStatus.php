<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceBreakModel;
use App\Modules\Attendance\Models\AttendanceLeaveDayModel;
use App\Modules\Attendance\Models\WorkFromHomeModel;
use App\Modules\Attendance\Models\EmergencyCheckoutModel;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeSchedule;
use App\Modules\Employees\Services\WeeklyOffPattern;
use App\Modules\Leave\Models\LeaveHolidayModel;
use App\Modules\Leave\Models\FloatingHolidayPickModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

final class AttendanceDayStatus
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function evaluate(array $employee, string $date, DateTimeImmutable $now, bool $includeTimeTotals = false): array
    {
        $zone = new DateTimeZone($employee['timezone']);
        $today = $now->setTimezone($zone)->format('Y-m-d');
        $day = new DateTimeImmutable($date, $zone);
        $nextDate = $day->modify('+1 day')->format('Y-m-d');
        $branch = (int) $employee['branch_id'];
        $previousDate = $day->modify('-1 day')->format('Y-m-d');
        $holidays = (new LeaveHolidayModel($this->db))->forBranch($employee, $branch, $previousDate, $date)
            + (new FloatingHolidayPickModel($this->db))->dates($employee, $previousDate, $date);
        $leaveDays = new AttendanceLeaveDayModel($this->db);
        $leave = $leaveDays->activeOn($employee, $date, $branch);
        $remote = (new WorkFromHomeModel($this->db))->activeDay($employee, $date);
        $plan = (new EmployeeSchedule($this->db))->onDate($employee, $date);
        // Current masters may have changed since a historical date; use dated schedule snapshots for historical classifications.
        $assignments = $plan ?? ($date >= $today ? (new EmployeeModel($this->db))->dashboardAssignments($employee) : []);
        $previousPlan = (new EmployeeSchedule($this->db))->onDate($employee, $previousDate);
        $records = (new AttendanceRecords($this->db))->period($employee, $date, $nextDate, $branch);
        $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
        $placementDate = (new EmployeeHistoryModel($this->db))->attendancePlacementSince($employee);
        $startDate = $profile['start_date'] ?? '';
        $startKnown = AttendanceDates::validDate($startDate) || $placementDate !== null;
        $eligible = $startKnown && $date >= max($startDate, $placementDate ?? '');
        $arrivalPolicy = new AttendanceArrivalPolicy($this->db);
        $daily = self::classify($day, $now, [
            'assignments' => $assignments, 'previousPlan' => $previousPlan, 'holidays' => $holidays, 'leave' => $leave,
            'previousLeave' => $previousPlan === null ? null : $leaveDays->activeOn($employee, $previousDate, $branch),
            'remote' => (int) ($remote['branch_id'] ?? 0) === $branch ? $remote : null,
            'records' => $records, 'startKnown' => $startKnown, 'eligible' => $eligible,
            'emergencyDue' => (new EmergencyCheckoutModel($this->db))->deadline($employee, $branch, $date),
            'grace' => fn (): int => $arrivalPolicy->graceMinutes($employee, $branch, $date),
            'defaultShift' => fn (): ?array => $arrivalPolicy->defaultShift($employee, $branch, $date),
        ]);
        $limits = $daily['hoursEligible'] ? $arrivalPolicy->minimumHours($employee, $branch, $date) : null;
        if (($limits['mode'] ?? null) === 'contract') {
            $history = (new EmployeeHistoryModel($this->db))->contractChanges($employee, [(int) $employee['id']], $date);
            $limits = ContractWorkday::resolve($limits, ContractWorkday::weekly($employee, $history, $date),
                $assignments['weekly_off']['details'] ?? null, $day);
        }
        if ($includeTimeTotals || $limits !== null) {
            $daily += $this->timeTotals($employee, $date, $daily);
        }
        $daily = WorkingHoursPolicy::apply($daily, $limits, $daily['workingMinutes'] ?? null, $now->getTimestamp());
        unset($daily['sessions']);
        return $daily;
    }

    private function timeTotals(array $employee, string $date, array $facts): array
    {
        // Use the classified shift's sessions so after-midnight punches stay with the correct workday.
        $sessions = $facts['sessions'];
        $checkout = array_column($sessions, 'out_utc');
        $open = in_array(null, $checkout, true);
        $lastOut = $checkout === [] || $open ? null : max($checkout);
        $endsByTime = $lastOut === null ? [] : array_column($sessions, null, 'out_utc');
        $breaks = [];
        $sessionIds = array_values(array_filter(array_column($sessions, 'id')));
        foreach ((new AttendanceBreakModel($this->db))->forSessions($employee, $sessionIds) as $break) {
            $breaks[$break['session_id']][] = $break;
        }

        return [
            'tapIn' => $this->punchLabel($sessions[0]['in_utc'] ?? null, $sessions[0]['timezone'] ?? $employee['timezone'], $date),
            'tapOut' => $this->punchLabel($lastOut, $endsByTime[$lastOut]['timezone'] ?? $employee['timezone'], $date),
            'workingMinutes' => AttendanceRecords::netMinutesForDay($facts, $breaks),
            'openSession' => $open,
            'hasApprovedCorrection' => in_array(true, array_column($sessions, 'corrected'), true),
        ];
    }

    private function punchLabel(?string $utc, string $timezone, string $date): ?string
    {
        if ($utc === null) {
            return null;
        }
        $local = (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone($timezone));
        return $local->format($local->format('Y-m-d') === $date ? 'g:i a T' : 'd-m-Y, g:i a T');
    }

    /** Classify the same workday from either live queries or a bounded register batch. */
    public static function classify(DateTimeImmutable $day, DateTimeImmutable $now, array $facts): array
    {
        $zone = $day->getTimezone();
        $date = $day->format('Y-m-d');
        $nextDate = $day->modify('+1 day')->format('Y-m-d');
        $previousDate = $day->modify('-1 day')->format('Y-m-d');
        ['assignments' => $assignments, 'previousPlan' => $previousPlan, 'holidays' => $holidays, 'leave' => $leave,
            'remote' => $remote, 'records' => $records, 'startKnown' => $startKnown, 'eligible' => $eligible,
            'emergencyDue' => $emergencyDue] = $facts;
        $holiday = $holidays[$date]['name'] ?? null;
        $portion = $leave['portion'] ?? null;
        $remotePortion = ($remote['status'] ?? null) === 'approved'
            && ($portion === null || ($portion !== 'full' && $remote['portion'] !== 'full' && $portion !== $remote['portion']))
            ? $remote['portion'] : null;
        $weeklyOff = $assignments['weekly_off']['details'] ?? null;
        $off = WeeklyOffPattern::isOff($weeklyOff, $day);
        $shift = $assignments['shift']['details'] ?? '';
        $window = AttendanceDates::shiftWindow($date, $nextDate, $shift, $zone->getName());
        $previousOff = WeeklyOffPattern::isOff($previousPlan['weekly_off']['details'] ?? null, $day->modify('-1 day'));
        $previousLeave = $previousPlan === null || $previousOff ? null : $facts['previousLeave'];
        $previousWindow = isset($holidays[$previousDate]) || $previousOff || ($previousLeave['portion'] ?? null) === 'full' ? null
            : AttendanceDates::shiftWindow($previousDate, $date, $previousPlan['shift']['details'] ?? '', $zone->getName());
        $expected = $eligible && $holiday === null && $weeklyOff !== null && ! $off && $portion !== 'full' && $window !== null;

        $sessions = self::forShiftDay($records['sessions'], $date, $holiday !== null || $off || $portion === 'full' ? null : $window, $previousWindow);
        $first = $sessions[0]['in_utc'] ?? null;
        $open = in_array(null, array_column($sessions, 'out_utc'), true);
        $releasedWithoutCheckout = array_filter($sessions, static fn (array $session): bool =>
            $session['out_utc'] === null && array_key_exists('open_slot', $session) && $session['open_slot'] === null) !== [];
        $nowTime = $now->getTimestamp();
        $emergency = $emergencyDue === null ? null : (strtotime($emergencyDue) < $nowTime ? 'Emergency work report overdue' : 'Emergency work report pending');
        $start = $window['start'] ?? 0;
        $end = $window['end'] ?? 0;
        $middle = $start + intdiv($end - $start, 2);
        $due = $portion === 'first_half' ? $middle : $start;
        $until = $portion === 'second_half' ? $middle : $end;
        $late = false;
        $early = false;
        if (! isset($records['pending'][$date]) && $first !== null) {
            if (($eligible || ! $startKnown) && $holiday === null && ! $off && $portion !== 'full') {
                $fallback = $shift === '' ? $facts['defaultShift']() : null;
                $arrivalWindow = $window ?? AttendanceDates::shiftWindow($date, $nextDate, $fallback['details'] ?? '', $zone->getName());
                if ($arrivalWindow !== null) {
                    $arrivalDue = $portion === 'first_half'
                        ? $arrivalWindow['start'] + intdiv($arrivalWindow['end'] - $arrivalWindow['start'], 2)
                        : $arrivalWindow['start'];
                    $late = strtotime($first) > $arrivalDue + $facts['grace']() * 60;
                }
            }
            // Missing schedule details can support an observed late arrival, but cannot establish required work hours.
            if ($expected) {
                $lastOut = $open ? null : max(array_column($sessions, 'out_utc'));
                $early = $lastOut !== null && $nowTime >= $until && strtotime($lastOut) < $until;
            }
        }

        $status = match (true) {
            isset($records['pending'][$date]) => 'Correction pending',
            $releasedWithoutCheckout => 'Missing checkout',
            $open && $expected && $nowTime >= $until => 'Missing checkout',
            $open => 'Clocked in',
            $first !== null => 'Present',
            $portion === 'full' => 'On approved leave',
            $holiday !== null => 'Holiday',
            $off => 'Weekly off',
            $startKnown && ! $eligible => 'Outside recorded assignment',
            ! $expected && $portion !== null => 'Half-day leave · schedule unavailable',
            ! $expected => 'Schedule unavailable',
            $nowTime < $due => 'Scheduled',
            $nowTime < $until => 'Awaiting Tap In',
            default => 'Absent',
        };
        return [
            'label' => $status, 'late' => $late, 'earlyDeparture' => $early, 'leave' => $leave, 'holiday' => $holiday,
            'hoursEligible' => $holiday === null && ! $off && $portion !== 'full'
                && ($expected || ($first !== null && (! $startKnown || $eligible))),
            'hoursDue' => $expected ? $until : $day->modify('+1 day')->getTimestamp(),
            'shiftName' => $assignments['shift']['name'] ?? '—', 'remotePortion' => $remotePortion, 'emergencyReport' => $emergency,
            'shiftHours' => $shift, 'startsAt' => $expected ? $due : null, 'endsAt' => $expected ? $until : null,
            'firstIn' => $first === null ? null : (new DateTimeImmutable($first))->setTimezone($zone)->format('d-m-Y, g:i a T'),
            'sessions' => $sessions, 'presetWeeklyOff' => $eligible && $off && WeeklyOffPattern::isPreset($weeklyOff),
        ];
    }

    private static function forShiftDay(array $sessions, string $date, ?array $window, ?array $previousWindow): array
    {
        // Session work dates are Tap In dates. Keep any after-midnight start inside an overnight shift visible on that shift's date.
        return array_values(array_filter($sessions, static function (array $session) use ($date, $window, $previousWindow): bool {
            $arrival = strtotime($session['in_utc']);
            if ($session['work_date'] === $date) {
                return ! ($previousWindow['overnight'] ?? false) || $arrival >= $previousWindow['end'];
            }
            return ($window['overnight'] ?? false) && $arrival < $window['end'];
        }));
    }
}
