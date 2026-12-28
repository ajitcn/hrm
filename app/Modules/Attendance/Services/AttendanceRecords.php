<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceBreakModel;
use App\Modules\Attendance\Models\AttendanceCorrectionModel;
use App\Modules\Attendance\Models\AttendanceSessionModel;
use App\Modules\Attendance\Models\EmergencyCheckoutModel;
use CodeIgniter\Database\BaseConnection;

final class AttendanceRecords
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function period(array $employee, string $start, string $end, ?int $branch = null): array
    {
        $sessions = array_column((new AttendanceSessionModel($this->db))->forPeriod($employee, $start, $end, $branch), null, 'id');
        $pending = [];
        foreach ((new AttendanceCorrectionModel($this->db))->period($employee, $start, $end, $branch) as $correction) {
            if ($correction['status'] === 'pending') {
                $pending[$correction['work_date']] = true;
                continue;
            }
            $sessionId = $correction['session_id'];
            $key = $sessionId ?? 'correction_' . $correction['id'];
            $sessions[$key] = [
                'id' => $sessionId,
                'work_date' => $correction['work_date'],
                'in_utc' => $correction['in_utc'],
                'out_utc' => $correction['out_utc'],
                'timezone' => $correction['timezone'],
                'corrected' => true,
            ];
        }
        $sessions = array_values($sessions);
        usort($sessions, static fn (array $a, array $b): int => strcmp($a['in_utc'], $b['in_utc']));
        return ['sessions' => $sessions, 'pending' => $pending];
    }

    public function completedMinutesOn(array $employee, string $date, int $branch): ?int
    {
        $records = $this->period($employee, $date, $date, $branch);
        if (isset($records['pending'][$date]) || (new EmergencyCheckoutModel($this->db))->pendingOn($employee, $branch, $date)) {
            return null;
        }
        $breaks = [];
        foreach ((new AttendanceBreakModel($this->db))->forSessions($employee, array_values(array_filter(array_column($records['sessions'], 'id')))) as $break) {
            $breaks[$break['session_id']][] = $break;
        }
        return self::netMinutes($records['sessions'], $breaks);
    }

    public static function netMinutesForDay(array $facts, array $breaks): ?int
    {
        return $facts['sessions'] === [] || $facts['label'] === 'Correction pending' || $facts['emergencyReport'] !== null
            ? null : self::netMinutes($facts['sessions'], $breaks);
    }

    public static function netMinutes(array $sessions, array $breaks): ?int
    {
        $seconds = 0;
        $previousEnd = null;
        foreach ($sessions as $session) {
            $start = strtotime($session['in_utc']);
            $end = $session['out_utc'] === null ? null : strtotime($session['out_utc']);
            if ($end === null || $end <= $start || ($previousEnd !== null && $start < $previousEnd)) {
                return null;
            }
            $net = $end - $start;
            foreach ($breaks[$session['id'] ?? 0] ?? [] as $break) {
                if ($break['end_utc'] === null) {
                    return null;
                }
                $net -= max(0, min($end, strtotime($break['end_utc'])) - max($start, strtotime($break['start_utc'])));
            }
            $seconds += max(0, $net);
            $previousEnd = $end;
        }
        return intdiv($seconds, 60);
    }
}
