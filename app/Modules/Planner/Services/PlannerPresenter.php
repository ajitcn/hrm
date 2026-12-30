<?php

namespace App\Modules\Planner\Services;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Services\AttendanceDates;
use DateTimeImmutable;
use DateTimeZone;

final class PlannerPresenter
{
    private const STATUSES = [
        'scheduled' => ['Scheduled', 'success', 'clock'],
        'present' => ['Tapped in', 'success', 'clock'],
        'late' => ['Late', 'warning', 'clock'],
        'absent' => ['Absent', 'danger', 'audit'],
        'half' => ['Half-day', 'warning', 'clock'],
        'leave' => ['Approved leave', 'info', 'calendar'],
        'remote' => ['Work from home', 'info', 'people'],
        'duty' => ['Field duty', 'info', 'pin'],
        'holiday' => ['Holiday', 'neutral', 'calendar'],
        'off' => ['Weekly off', 'neutral', 'calendar'],
        'unassigned' => ['Shift unassigned', 'warning', 'audit'],
        'gap' => ['Coverage gaps', 'danger', 'audit'],
    ];
    private const LIMIT = 25;

    public function day(string $path, array $data, array $query, string $timezone): array
    {
        $filters = RecordQuery::filters($query['q'] ?? null, $query['status'] ?? null, array_keys(self::STATUSES));
        $date = $data['plannerDate'];
        $today = $data['plannerToday'];
        $branch = $data['plannerBranch'];
        $period = $data['period'];
        $view = $period['view'];
        $department = $data['department'];
        $scope = ['date' => $date, 'view' => $view] + ($branch === 0 ? [] : ['branch' => $branch])
            + ($department === '' ? [] : ['department' => $department]);
        $params = $scope
            + array_filter($filters, static fn (string $value): bool => $value !== '');
        $url = site_url($path);
        $selected = new DateTimeImmutable($date, new DateTimeZone($timezone));
        $dates = [];
        $shortages = 0;
        foreach ($period['days'] as $iso => $day) {
            $team = $data['calendar'][$iso];
            $shortages += (int) ($team['gap'] > 0);
            if (AttendanceDates::validDate($iso)) {
                $dates[] = $team + [
                    'number' => $day->format('j'), 'weekday' => $day->format('N'),
                    'tone' => $this->tone($team),
                    'label' => $day->format('l d-m-Y') . " · {$team['available']} of {$team['scheduled']} on site expected · {$team['gap']} short",
                    'current' => $iso === $date, 'today' => $iso === $today,
                    'href' => $this->link($url, ['date' => $iso] + $params),
                ];
            }
        }

        $dateActions = [];
        $anchor = $view === 'month' ? $selected->modify('first day of this month') : $selected;
        foreach (["Previous $view" => $anchor->modify("-1 $view")->format('Y-m-d'), 'Today' => $today,
            "Next $view" => $anchor->modify("+1 $view")->format('Y-m-d')] as $label => $day) {
            if (AttendanceDates::validDate($day) && $day !== $date) {
                $dateActions[] = ['label' => $label, 'href' => $this->link($url, ['date' => $day] + $params), 'quiet' => true];
            }
        }

        $schedule = $this->schedule($data['people'], $filters);
        $tiles = [];
        $primary = ['', 'scheduled', 'off', 'unassigned'];
        if ($data['attendanceVisible']) {
            array_push($primary, 'present', 'late', 'absent', 'leave');
        }
        foreach (['' => ['Employees', 'info', 'people']] + self::STATUSES as $status => [$label, $tone, $icon]) {
            if (! in_array($status, $primary, true)
                && ! $schedule['counts'][$status] && $filters['status'] !== $status) {
                continue;
            }
            $tiles[] = [
                'label' => $label, 'tone' => $tone, 'icon' => $icon, 'count' => $schedule['counts'][$status],
                'current' => $filters['status'] === $status,
                'href' => $this->link($url, $status === '' ? array_diff_key($params, ['status' => true]) : ['status' => $status] + $params)
                    . '#planner-schedule',
            ];
        }

        $page = min(100000, RecordQuery::positiveId($query['page'] ?? null) ?? 1);
        $total = count($schedule['rows']);
        $page = min($page, max(1, (int) ceil($total / self::LIMIT)));
        $rows = array_slice($schedule['rows'], ($page - 1) * self::LIMIT, self::LIMIT);
        $breakdowns = [];
        foreach (['branch' => 'By branch', 'department' => 'By department'] as $key => $heading) {
            $teams = [];
            foreach ($data['groups'][$key] ?? [] as $id => $team) {
                $teams[] = $team + [
                    'href' => $this->link($url, [$key => $id] + $scope),
                    'tone' => $this->tone($team),
                    'percent' => (int) round(100 * $team['available'] / max(1, $team['scheduled'])),
                ];
            }
            usort($teams, static fn ($a, $b) => $b['gap'] <=> $a['gap'] ?: strnatcasecmp($a['name'], $b['name']));
            $breakdowns[] = compact('heading', 'teams');
        }
        $branchNames = array_column($data['plannerBranches'], 'name', 'id');
        $coverage = $data['calendar'][$date];
        return [
            'pageTitle' => 'Workforce planner',
            'pageDescription' => 'Check on-site coverage and find staffing gaps before adjusting shifts.',
            'breakdowns' => $breakdowns, 'coverage' => $coverage, 'coverageTone' => $this->tone($coverage),
            'shortages' => $shortages, 'dates' => $dates,
            'weekUrl' => $this->link($url, ['view' => 'week'] + $params),
            'monthUrl' => $this->link($url, ['view' => 'month'] + $params),
            'gapUrl' => $this->link($url, ['status' => 'gap'] + $scope) . '#planner-schedule',
            'clearUrl' => $this->link($url, ['date' => $date, 'view' => $view]),
            'dateLabel' => $selected->format('l, d-m-Y'), 'branchLabel' => $branchNames[$branch] ?? 'All active branches',
            'dateActions' => $dateActions, 'tiles' => $tiles,
            'activeFilterCount' => (int) ($date !== $today) + (int) ($branch !== 0) + (int) ($department !== '') + (int) ($filters['q'] !== '') + (int) ($filters['status'] !== ''),
            'filters' => $filters,
            'statusOptions' => array_combine(array_keys(self::STATUSES), array_column(self::STATUSES, 0)),
            'scheduleCollection' => [
                'key' => 'planner-schedule', 'heading' => 'Employee schedule', 'nameColumn' => 'Employee',
                'columns' => ['Branch', 'Department', 'Status', 'Shift', 'Shift hours'], 'rows' => $rows,
                'meta' => RecordQuery::countLabel(count($rows), $total, 'employee', 'employees'),
                'empty' => 'No employees match this schedule view.', 'responsiveRows' => true, 'readOnly' => true,
            ],
            'pager' => ['page' => $page, 'more' => $page * self::LIMIT < $total, 'filters' => $params],
        ];
    }

    private function tone(array $team): string
    {
        if (! $team['scheduled']) {
            return 'neutral';
        }
        return $team['gap'] > 0 ? ($team['available'] > 0 ? 'warning' : 'danger') : 'success';
    }

    private function schedule(array $employees, array $filters): array
    {
        $counts = array_fill_keys(['', ...array_keys(self::STATUSES)], 0);
        $rows = [];
        foreach ($employees as $employee) {
            $counts['']++;
            $tags = $employee['tags'];
            foreach ($tags as $tag) {
                $counts[$tag]++;
            }
            if (($filters['status'] !== '' && ! in_array($filters['status'], $tags, true))
                || ($filters['q'] !== '' && mb_stripos($employee['name'], $filters['q']) === false)) {
                continue;
            }
            $shift = $employee['shift'];
            $off = in_array($employee['base'], ['off', 'holiday'], true);
            $labels = array_diff($tags, ['gap']);
            if (count($labels) > 1) {
                $labels = array_diff($labels, ['scheduled']);
            }
            $label = implode(' · ', array_map(static fn ($tag) => self::STATUSES[$tag][0], $labels));
            $tone = self::STATUSES[end($labels)][1];
            if (in_array('absent', $tags, true)) {
                $tone = 'danger';
            } elseif (in_array('half', $tags, true)) {
                $tone = 'warning';
            }
            if ($employee['gap'] === 0.5 && ! in_array('half', $tags, true)) {
                $label .= ' · ½ day';
            }
            $shiftName = $shift['name'] ?? '';
            $rows[] = [
                'name' => $employee['name'],
                'cells' => [$employee['branch'], $employee['department'], ['badge' => $label, 'tone' => $tone],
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
