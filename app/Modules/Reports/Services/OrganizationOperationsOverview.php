<?php

namespace App\Modules\Reports\Services;

use App\Modules\Attendance\Models\AttendanceRosterModel;
use App\Modules\Attendance\Models\AttendanceFollowupModel;
use App\Modules\Reports\Models\OperationsReportModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

final class OrganizationOperationsOverview
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function today(
        array $scope, ?array $attendance, ?array $leave, int $branchId = 0,
        ?DateTimeImmutable $now = null, bool $includeSessionCounts = true,
    ): array {
        $branches = (new AttendanceRosterModel($this->db))->branches($scope, $attendance);
        $attendanceIds = array_map('intval', array_column($branches, 'id'));
        $leaveIds = $leave ?? $attendanceIds;
        $records = new OperationsReportModel($this->db);
        $now ??= new DateTimeImmutable();
        $followups = $this->db->tableExists('hr_attendance_followups') ? new AttendanceFollowupModel($this->db) : null;
        $rows = [];
        $totals = ['tappedIn' => 0, 'openTaps' => 0];
        $localDates = [];
        $byDate = [];
        foreach ($branches as $branch) {
            $id = (int) $branch['id'];
            if ($branchId !== 0 && $id !== $branchId) {
                continue;
            }
            $date = $now->setTimezone(new DateTimeZone($branch['timezone']))->format('Y-m-d');
            $localDates[$id] = $date;
            $byDate[$date][] = $id;
        }
        $attendanceCounts = [];
        $leaveCounts = [];
        $snapshots = [];
        $exceptions = ['waiting' => 0, 'absent' => 0, 'checkout' => 0];
        foreach ($byDate as $date => $ids) {
            // Branches in different time zones can have different work dates at the same instant.
            $snapshots += $followups?->forBranches($scope, $ids, $date) ?? [];
            if ($includeSessionCounts) {
                $attendanceCounts += $records->branchAttendanceCounts($scope, $ids, $attendanceIds, $date);
            }
            $leaveBranches = array_values(array_intersect($ids, $leaveIds));
            if ($leaveBranches !== []) {
                $leaveCounts += $records->branchLeaveCounts($scope, $leaveBranches, $leaveIds, $date);
            }
        }
        foreach ($branches as $branch) {
            $id = (int) $branch['id'];
            $date = $localDates[$id] ?? null;
            if ($date === null) {
                continue;
            }
            $local = [];
            if ($includeSessionCounts) {
                $local = ['tappedIn' => (int) ($attendanceCounts[$id]['tapped_in'] ?? 0), 'openTaps' => (int) ($attendanceCounts[$id]['open_taps'] ?? 0)];
                $totals['tappedIn'] += $local['tappedIn'];
                $totals['openTaps'] += $local['openTaps'];
            }
            $leaveCount = in_array($id, $leaveIds, true) ? ($leaveCounts[$id] ?? 0) : null;
            $snapshot = $snapshots[$id] ?? null;
            $counts = [
                'waiting' => (int) ($snapshot['waiting'] ?? 0),
                'absent' => (int) ($snapshot['absent'] ?? 0),
                'checkout' => (int) ($snapshot['missing_checkout'] ?? 0),
            ];
            foreach ($counts as $category => $count) {
                $exceptions[$category] += $count;
            }
            $rows[] = [
                'id' => $id, 'name' => $branch['name'], 'date' => $date, 'leaveCount' => $leaveCount,
                'issues' => array_sum($counts),
                'url' => site_url("organization/{$scope['company_id']}/attendance/daily") . '?' . http_build_query(['branch' => $id, 'date' => $date]),
                'followup' => $snapshot === null ? null : $counts + [
                    'at' => (new DateTimeImmutable($snapshot['captured_at']))->setTimezone(new DateTimeZone($branch['timezone']))->format('H:i'),
                ],
            ] + $local;
        }
        usort($rows, static fn (array $a, array $b): int =>
            $b['issues'] <=> $a['issues'] ?: strnatcasecmp($a['name'], $b['name']));

        return compact('rows', 'exceptions') + ($includeSessionCounts ? ['totals' => $totals] : []) + [
            'branchCount' => count($localDates),
            'snapshotCount' => count($snapshots),
            'hasIssues' => array_sum($exceptions) > 0,
        ];
    }
}
