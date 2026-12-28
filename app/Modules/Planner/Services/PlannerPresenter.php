<?php

namespace App\Modules\Planner\Services;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Services\WeeklyOffPattern;
use DateTimeImmutable;
use DateTimeZone;

final class PlannerPresenter
{
    private const STATUSES = [
        'scheduled' => ['Scheduled', 'success', 'clock'],
        'off' => ['Weekly off', 'neutral', 'calendar'],
        'unassigned' => ['Shift unassigned', 'warning', 'audit'],
    ];
    private const LIMIT = 25;

    public function day(string $path, array $data, array $query, string $timezone): array
    {
        $filters = RecordQuery::filters($query['q'] ?? null, $query['status'] ?? null, array_keys(self::STATUSES));
        $date = $data['plannerDate'];
        $today = $data['plannerToday'];
        $branch = $data['plannerBranch'];
        $params = ['date' => $date] + ($branch === 0 ? [] : ['branch' => $branch])
            + array_filter($filters, static fn (string $value): bool => $value !== '');
        $url = site_url($path);
        $selected = new DateTimeImmutable($date, new DateTimeZone($timezone));
        $week = [];
        $monday = $selected->modify('monday this week');
        for ($offset = 0; $offset < 7; $offset++) {
            $day = $monday->modify("+$offset days");
            $iso = $day->format('Y-m-d');
            if (AttendanceDates::validDate($iso)) {
                $week[] = [
                    'day' => $day->format('D'), 'number' => $day->format('d'),
                    'label' => $day->format('l d-m-Y'), 'current' => $iso === $date, 'today' => $iso === $today,
                    'href' => $this->link($url, ['date' => $iso] + $params),
                ];
            }
        }

        $dateActions = [];
        foreach (['Previous day' => $selected->modify('-1 day')->format('Y-m-d'), 'Today' => $today,
            'Next day' => $selected->modify('+1 day')->format('Y-m-d')] as $label => $day) {
            if (AttendanceDates::validDate($day) && $day !== $date) {
                $dateActions[] = ['label' => $label, 'href' => $this->link($url, ['date' => $day] + $params), 'quiet' => true];
            }
        }

        $schedule = $this->schedule($data['plannerEmployees'], $selected, $filters);
        $tiles = [];
        foreach (['' => ['Employees', 'info', 'people']] + self::STATUSES as $status => [$label, $tone, $icon]) {
            $tiles[] = [
                'label' => $label, 'tone' => $tone, 'icon' => $icon, 'count' => $schedule['counts'][$status],
                'current' => $filters['status'] === $status,
                'href' => $this->link($url, $status === '' ? array_diff_key($params, ['status' => true]) : ['status' => $status] + $params)
                    . '#planner-schedule',
            ];
        }

        $page = min(100000, RecordQuery::positiveId($query['page'] ?? null) ?? 1);
        $rows = array_slice($schedule['rows'], ($page - 1) * self::LIMIT, self::LIMIT);
        $total = count($schedule['rows']);
        $branchNames = array_column($data['plannerBranches'], 'name', 'id');
        return [
            'dateLabel' => $selected->format('l, d-m-Y'), 'branchLabel' => $branchNames[$branch] ?? 'All active branches',
            'week' => $week, 'dateActions' => $dateActions, 'tiles' => $tiles,
            'activeFilterCount' => (int) ($date !== $today) + (int) ($branch !== 0) + (int) ($filters['q'] !== '') + (int) ($filters['status'] !== ''),
            'filters' => $filters,
            'statusOptions' => array_combine(array_keys(self::STATUSES), array_column(self::STATUSES, 0)),
            'scheduleCollection' => [
                'key' => 'planner-schedule', 'heading' => 'Employee schedule', 'nameColumn' => 'Employee',
                'columns' => ['Branch', 'Status', 'Shift', 'Shift hours'], 'rows' => $rows,
                'meta' => RecordQuery::countLabel(count($rows), $total, 'employee', 'employees'),
                'empty' => 'No employees match this schedule view.', 'responsiveRows' => true, 'readOnly' => true,
            ],
            'pager' => ['page' => $page, 'more' => $page * self::LIMIT < $total, 'filters' => $params],
        ];
    }

    private function schedule(array $employees, DateTimeImmutable $day, array $filters): array
    {
        $counts = array_fill_keys(['', ...array_keys(self::STATUSES)], 0);
        $rows = [];
        foreach ($employees as $employee) {
            if ($filters['q'] !== '' && mb_stripos($employee['name'], $filters['q']) === false) {
                continue;
            }
            $shift = $employee['assignments']['shift'] ?? null;
            $off = WeeklyOffPattern::isOff($employee['assignments']['weekly_off']['details'] ?? null, $day);
            $status = $off ? 'off' : ($shift === null ? 'unassigned' : 'scheduled');
            $counts['']++;
            $counts[$status]++;
            if ($filters['status'] !== '' && $filters['status'] !== $status) {
                continue;
            }
            [$label, $tone] = self::STATUSES[$status];
            $shiftName = $shift['name'] ?? '';
            $rows[] = [
                'name' => $employee['name'],
                'cells' => [$employee['branch'], ['badge' => $label, 'tone' => $tone],
                    $off ? '' : $shiftName, $off ? '' : ($shift['details'] ?? '')],
            ];
        }
        return compact('counts', 'rows');
    }

    private function link(string $url, array $params): string
    {
        return $params === [] ? $url : $url . '?' . http_build_query($params);
    }
}
