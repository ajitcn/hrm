<?php

namespace App\Modules\Organizations\Services;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Services\AttendanceRegister;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;

final class DashboardAttendance
{
    private const PER_PAGE = 3;
    private const METRICS = [
        'in' => ['Tapped in', 'green'],
        'out' => ['Tapped out', 'tap-out'],
        'clocked-in' => ['Clocked in', 'accent'],
        'late' => ['Late arrival', 'amber'],
        'absent' => ['Absent', 'rose'],
        'half' => ['Half-day', 'amber'],
        'missing-out' => ['Missing Tap Out', 'amber'],
    ];
    private const EXTRA_FILTERS = ['waiting' => 'Awaiting Tap In', 'leave' => 'Approved leave'];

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
        $requestedPage = min(100000, RecordQuery::positiveId($query['attendance_page'] ?? null) ?? 1);
        $metricKeys = array_keys(self::METRICS);
        $counts = array_fill_keys($metricKeys, 0);
        $branchTotals = array_fill_keys(array_keys($selectedBranches), $counts);
        $rows = $localDays = [];
        $total = 0;
        foreach ($selectedBranches as $id => $record) {
            $date = $now->setTimezone(new DateTimeZone($record['timezone']))->format('Y-m-d');
            $localDays[$date][$id] = $record;
        }
        $register = new AttendanceRegister($this->db);
        foreach ($localDays as $date => $localBranches) {
            // Use the register’s evidence and shift rules for each branch’s local work date.
            foreach ($register->rows($scope, $localBranches, ['from' => $date, 'to' => $date], $now) as $record) {
                $states = $this->states($record);
                foreach ($metricKeys as $key) {
                    $increment = (int) $states[$key];
                    $counts[$key] += $increment;
                    $branchTotals[$record['branchId']][$key] += $increment;
                }
                if (($status !== '' && ! $states[$status]) || ! $this->matchesSearch($record, $search)) {
                    continue;
                }
                ++$total;
                // Keep just the requested page, or the last populated page if a bookmark is stale.
                if ($total <= $requestedPage * self::PER_PAGE) {
                    if (($total - 1) % self::PER_PAGE === 0) {
                        $rows = [];
                    }
                    $rows[] = $this->present($record);
                }
            }
        }

        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min($requestedPage, $lastPage);
        $params = array_filter(['branch' => $branch, 'days' => $days, 'attendance_q' => $search], static fn ($value): bool => $value !== 0 && $value !== '');
        $url = static function (array $values) use ($path): string {
            $queryString = http_build_query($values);
            return $path . ($queryString === '' ? '' : '?' . $queryString) . '#today-attendance';
        };
        $metrics = [];
        foreach (self::METRICS as $key => [$label, $tone]) {
            $metrics[] = [
                'label' => $label, 'tone' => $tone, 'count' => $counts[$key],
                'href' => $url(['attendance_status' => $key] + $params), 'selected' => $status === $key,
            ];
        }
        $paging = ($status === '' ? [] : ['attendance_status' => $status]) + $params;
        $dates = array_keys($localDays);
        return [
            'metrics' => $metrics, 'branchTotals' => $branchTotals, 'branches' => $branches, 'branch' => $branch,
            'branchLabel' => $branches[$branch]['name'] ?? 'All attendance branches',
            'status' => $status, 'statusOptions' => $statusOptions, 'search' => $search,
            'path' => $path . '#today-attendance', 'days' => $days,
            'date' => count($dates) === 1 ? display_date($dates[0]) . ' · Branch local time' : 'Today in each branch’s time zone',
            'filterCount' => (int) ($branch > 0) + (int) ($status !== '') + (int) ($search !== ''),
            'clear' => $url(['days' => $days]),
            'previous' => $page > 1 ? $url(['attendance_page' => $page - 1] + $paging) : null,
            'next' => $page < $lastPage ? $url(['attendance_page' => $page + 1] + $paging) : null,
            'range' => $total === 0 ? '' : (($page - 1) * self::PER_PAGE + 1) . '–' . min($page * self::PER_PAGE, $total) . ' of ' . $total,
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
            'tapIn' => $record['calendarIn'] ?? '—', 'tapOut' => $record['calendarOut'] ?? '—',
            'status' => ['badge' => $label, 'tone' => $tone],
        ];
    }
}
