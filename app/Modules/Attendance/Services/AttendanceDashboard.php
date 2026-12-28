<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceBreakModel;
use App\Modules\Attendance\Models\AttendanceCorrectionModel;
use App\Modules\Attendance\Models\AttendanceSessionModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeSchedule;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

final class AttendanceDashboard
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function summary(array $employee, DateTimeImmutable $now): array
    {
        $today = $now->setTimezone(new DateTimeZone($employee['timezone']));
        $date = $today->format('Y-m-d');
        $periodStart = $today->modify('-6 days');
        $sessions = new AttendanceSessionModel($this->db);
        $period = (new AttendanceRecords($this->db))->period($employee, $periodStart->format('Y-m-d'), $date);
        $records = $period['sessions'];
        $open = $sessions->openFor($employee);
        $pendingCheckout = $open === null ? null : MissedCheckout::pendingBeforeTapIn(
            new AttendanceCorrectionModel($this->db), $employee, $open, $now,
        );
        $ids = array_values(array_filter(array_column($records, 'id')));
        if ($open !== null && ! in_array($open['id'], $ids, true)) {
            $ids[] = $open['id'];
        }

        $breaks = [];
        foreach ((new AttendanceBreakModel($this->db))->forSessions($employee, $ids) as $break) {
            $breaks[$break['session_id']][] = $break;
        }

        $todaySessions = [];
        $completedSecondsByDay = [];
        $workSeconds = 0;
        $breakSeconds = 0;
        $nowSeconds = $now->getTimestamp();
        foreach ($records as $record) {
            $day = $record['work_date'];
            $start = strtotime($record['in_utc']);
            $end = $record['out_utc'] === null ? $nowSeconds : strtotime($record['out_utc']);
            $breakTime = 0;
            $record['breaks'] = $breaks[$record['id'] ?? 0] ?? [];
            foreach ($record['breaks'] as $break) {
                $breakStart = max($start, strtotime($break['start_utc']));
                $breakEnd = $break['end_utc'] === null ? $end : min($end, strtotime($break['end_utc']));
                $breakTime += max(0, $breakEnd - $breakStart);
            }
            $workTime = max(0, $end - $start - $breakTime);
            if ($day === $date) {
                $todaySessions[] = $record;
                $workSeconds += $workTime;
                $breakSeconds += $breakTime;
            }
            if ($record['out_utc'] !== null) {
                $completedSecondsByDay[$day] = ($completedSecondsByDay[$day] ?? 0) + $workTime;
            }
        }

        $assignments = (new EmployeeModel($this->db))->dashboardAssignments($employee);
        $scheduled = (new EmployeeSchedule($this->db))->onDate($employee, $date);
        $openBreak = null;
        foreach ($breaks[$open['id'] ?? 0] ?? [] as $break) {
            if ($break['end_utc'] === null) {
                $openBreak = $break;
            }
        }
        $recordedDays = count($completedSecondsByDay);
        return [
            'date' => $today,
            'periodStart' => $periodStart,
            'sessions' => $todaySessions,
            'open' => $pendingCheckout === null ? $open : null,
            'openBreak' => $pendingCheckout === null ? $openBreak : null,
            'pendingCheckout' => $pendingCheckout,
            'minutes' => intdiv($workSeconds, 60),
            'breakMinutes' => intdiv($breakSeconds, 60),
            'recordedDays' => $recordedDays,
            'averageMinutes' => $recordedDays === 0 ? null : intdiv(array_sum($completedSecondsByDay), 60 * $recordedDays),
            'assignments' => array_replace($assignments, $scheduled ?? []),
        ];
    }
}
