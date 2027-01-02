<?php

namespace App\Modules\Organizations\Services;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Services\AttendanceRegister;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

final class DashboardAttendance
{
    private const METRICS = [
        'in' => ['Tapped in', 'green'],
        'out' => ['Tapped out', 'tap-out'],
        'clocked-in' => ['Clocked in', 'accent'],
        'waiting' => ['Awaiting Tap In', 'blue'],
        'late' => ['Late arrival', 'amber'],
        'absent' => ['Absent', 'rose'],
        'half' => ['Half-day', 'amber'],
        'missing-out' => ['Missing Tap Out', 'amber'],
        'pending' => ['Correction pending', 'violet'],
    ];
    private const EXTRA_FILTERS = ['leave' => 'Approved leave'];

    public function __construct(private BaseConnection $db)
    {
    }

    public function build(
        array $scope, array $branches, array $selectedBranches, DateTimeImmutable $now,
        string $path, int $branch, int $days, array $query,
    ): array {
        $statusOptions = array_map(static fn (array $metric): string => $metric[0], self::METRICS) + self::EXTRA_FILTERS;
        $status = $query['attendance_status'] ?? '';
        $status = is_string($status) && isset($statusOptions[$status]) ? $status : '';
        $search = RecordQuery::search($query['attendance_q'] ?? null);
        $metricKeys = array_keys(self::METRICS);
        $counts = array_fill_keys($metricKeys, 0);
        $branchTotals = array_fill_keys(array_keys($selectedBranches), $counts);
        $rows = $localDays = [];
        $registerCount = 0;
        foreach ($selectedBranches as $id => $record) {
            $date = $now->setTimezone(new DateTimeZone($record['timezone']))->format('Y-m-d');
            $localDays[$date][$id] = $record;
        }
        $register = new AttendanceRegister($this->db);
        foreach ($localDays as $date => $localBranches) {
            // Use the register’s evidence and shift rules for each branch’s local work date.
            foreach ($register->rows($scope, $localBranches, ['from' => $date, 'to' => $date], $now) as $record) {
                ++$registerCount;
                $states = $this->states($record);
                foreach ($metricKeys as $key) {
                    $increment = (int) $states[$key];
                    $counts[$key] += $increment;
                    $branchTotals[$record['branchId']][$key] += $increment;
                }
                if (($status !== '' && ! $states[$status]) || ! $this->matchesSearch($record, $search)) {
                    continue;
                }
                $rows[] = $this->present($record);
            }
        }

        $total = count($rows);
        $params = array_filter(['branch' => $branch, 'days' => $days, 'attendance_q' => $search], static fn ($value): bool => $value !== 0 && $value !== '');
        $url = static function (array $values) use ($path): string {
            $queryString = http_build_query($values);
            return $path . ($queryString === '' ? '' : '?' . $queryString) . '#today-attendance';
        };
        $metrics = [[
            'label' => 'All', 'tone' => 'accent', 'count' => $registerCount,
            'href' => $url($params), 'selected' => $status === '',
        ]];
        foreach (self::METRICS as $key => [$label, $tone]) {
            $metrics[] = [
                'label' => $label, 'tone' => $tone, 'count' => $counts[$key],
                'href' => $url($status === $key ? $params : ['attendance_status' => $key] + $params), 'selected' => $status === $key,
            ];
        }
        $branchLinks = [];
        $measureLinks = [];
        foreach (array_keys($branchTotals) as $id) {
            $branchLinks[$id] = $url(['branch' => $id, 'days' => $days]);
            // Branch totals cover everyone, even when the employee list has a search term.
            foreach ($metricKeys as $key) {
                $measureLinks[$id][$key] = $url(['branch' => $id, 'days' => $days, 'attendance_status' => $key]);
            }
        }
        $dates = array_keys($localDays);
        return [
            'measureLinks' => $measureLinks,
            'resetList' => $url(array_diff_key($params, ['attendance_q' => true])),
            'metrics' => $metrics, 'branchLinks' => $branchLinks, 'branchTotals' => $branchTotals, 'branches' => $branches, 'branch' => $branch,
            'branchLabel' => $branches[$branch]['name'] ?? 'All attendance branches',
            'status' => $status, 'statusOptions' => $statusOptions, 'search' => $search,
            'path' => $path . '#today-attendance', 'days' => $days,
            'date' => count($dates) === 1 ? display_date($dates[0]) . ' · Branch local time' : 'Today in each branch’s time zone',
            'filterCount' => (int) ($branch > 0) + (int) ($status !== '') + (int) ($search !== ''),
            'clear' => $url(['days' => $days]),
            'collection' => [
                'rows' => $rows,
                'meta' => $total . ($total === 1 ? ' record' : ' records'),
            ],
        ];
    }

    private function states(array $record): array
    {
        return [
            'in' => $record['firstIn'] !== null,
            'out' => $record['lastOut'] !== null,
            'clocked-in' => $record['status'] === 'Clocked in',
            'late' => $record['late'],
            'absent' => $record['status'] === 'Absent',
            'half' => $record['status'] === 'Half-day',
            'missing-out' => $record['status'] === 'Missing checkout',
            'pending' => $record['status'] === 'Correction pending',
            'waiting' => $record['status'] === 'Awaiting Tap In',
            'leave' => $record['leave'],
        ];
    }

    private function matchesSearch(array $record, string $search): bool
    {
        return $search === '' || mb_stripos($record['name'], $search) !== false
            || mb_stripos($record['number'] ?? '', $search) !== false;
    }

    private function present(array $record): array
    {
        $tone = match ($record['status']) {
            'Present', 'Clocked in' => $record['late'] ? 'warning' : 'success',
            'Absent', 'Missing checkout' => 'danger',
            'Awaiting Tap In', 'Correction pending', 'Half-day' => 'warning',
            'On approved leave' => 'info',
            default => 'neutral',
        };
        $label = $record['status'] === 'Present' ? 'Tapped out' : $record['status'];
        if ($record['status'] === 'Missing checkout') {
            $label = 'Missing Tap Out';
        }
        if ($record['late']) {
            $label .= ' · Late';
        }
        return [
            'name' => $record['name'], 'number' => $record['number'], 'branch' => $record['branch'],
            'shift' => $record['shift'] ?: '—',
            'duration' => $record['open'] ? 'In progress' : ($record['minutes'] === null || $record['firstIn'] === null
                ? '—' : sprintf('%dh %02dm', intdiv($record['minutes'], 60), $record['minutes'] % 60)),
            'tapIn' => $record['calendarIn'] ?? '—', 'tapOut' => $record['calendarOut'] ?? '—',
            'status' => ['badge' => $label, 'tone' => $tone],
        ];
    }
}
