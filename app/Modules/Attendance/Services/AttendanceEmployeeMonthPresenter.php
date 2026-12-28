<?php

namespace App\Modules\Attendance\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;
use Generator;

final class AttendanceEmployeeMonthPresenter
{
    private const PAGE_SIZE = 25;
    private const DAY_TYPES = ['worked', 'half', 'leave', 'absent', 'off', 'late', 'early', 'review', 'open'];
    public const VERIFICATION_FILTERS = [
        'attention' => 'Any open flag',
        'review' => 'Days to verify',
        'open' => 'Open attendance sessions',
        'clear' => 'No open flags',
    ];
    public const EXCEL_COLUMNS = [
        'Month', 'Employee', 'Employee number', 'Branches', 'Worked days', 'Leave days', 'Absent days',
        'Days off', 'Late arrivals', 'Early departures', 'Working hours', 'Working minutes',
        'Days to verify', 'Open days', 'Verification status', 'Half-days',
        'Target minutes', 'Shortfall minutes', 'Extra minutes',
    ];

    public function directory(iterable $rows, string $path, string $register, DateTimeImmutable $month, array $branches, ?int $branch, array $selection, int $page): array
    {
        $period = ['from' => $month->format('Y-m-01'), 'to' => $month->format('Y-m-t')] + ($branch === null ? [] : ['branch' => $branch]);
        $filters = ['month' => $month->format('Y-m'), 'q' => $selection['q']]
            + ($branch === null ? [] : ['branch' => $branch])
            + ($selection['status'] === '' ? [] : ['status' => $selection['status']]);
        $offset = ($page - 1) * self::PAGE_SIZE;
        $matches = 0;
        $needsReview = 0;
        $open = 0;
        $minutes = 0;
        $items = [];
        $statusCounts = array_fill_keys(['', ...array_keys(self::VERIFICATION_FILTERS)], 0);
        foreach ($this->people($rows, $selection['q']) as $id => $person) {
            $statusCounts['']++;
            foreach (array_keys(self::VERIFICATION_FILTERS) as $status) {
                $statusCounts[$status] += (int) $this->matchesStatus($person['counts'], $status);
            }
            if (! $this->matchesStatus($person['counts'], $selection['status'])) {
                continue;
            }
            $index = $matches++;
            $needsReview += (int) ($person['counts']['review'] > 0);
            $open += (int) ($person['counts']['open'] > 0);
            $minutes += $person['minutes'] ?? 0;
            if ($index >= $offset && count($items) < self::PAGE_SIZE) {
                $items[] = $this->row($person, site_url($register), $period + ['employee' => $id]);
            }
        }

        $tabFilters = $filters;
        unset($tabFilters['status']);
        $statusTabs = [];
        foreach (['' => 'All employees'] + self::VERIFICATION_FILTERS as $status => $label) {
            $statusTabs[] = [
                'label' => $label, 'count' => $statusCounts[$status], 'current' => $status === $selection['status'],
                'href' => site_url($path) . '?' . http_build_query($tabFilters + ($status === '' ? [] : ['status' => $status])),
            ];
        }

        return [
            'collection' => [
                'key' => 'attendance-employee-verification', 'nameColumn' => 'Employee', 'heading' => $month->format('F Y') . ' verification',
                'columns' => ['Working hours', 'Worked days', 'Leave days', 'Absent days', 'Days off', 'Late / early', 'Verification'],
                'rows' => $items, 'responsiveRows' => true, 'meta' => RecordQuery::countLabel(count($items), $matches, 'employee', 'employees'),
                'cardView' => 'App\Modules\Attendance\Views\attendance_verification_card',
                'identityView' => 'App\Modules\Attendance\Views\attendance_review_identity',
                'empty' => 'No employees match the selected filters.',
            ],
            'summary' => [
                ['label' => 'Matching employees', 'value' => (string) $matches, 'tone' => 'info'],
                ['label' => 'Employees with days to verify', 'value' => (string) $needsReview, 'tone' => $needsReview > 0 ? 'warning' : 'neutral'],
                ['label' => 'Employees with open sessions', 'value' => (string) $open, 'tone' => $open > 0 ? 'warning' : 'neutral'],
                ['label' => 'Completed work', 'value' => AttendanceRegisterSummary::duration($minutes), 'tone' => 'success'],
            ],
            'periodLabel' => $month->format('F Y') . ' · ' . ($branches[$branch]['name'] ?? 'All available branches'),
            'statusTabs' => $statusTabs,
            'filters' => $filters, 'branches' => $branches, 'verificationFilters' => self::VERIFICATION_FILTERS, 'path' => $path,
            'export' => $matches === 0 ? null : [
                'label' => 'Download Excel', 'href' => site_url("$path/export") . '?' . http_build_query($filters), 'icon' => 'file',
            ],
            'pager' => ['page' => $page, 'more' => $matches > $offset + self::PAGE_SIZE, 'filters' => $filters],
            'tabs' => [
                ['label' => 'Records', 'href' => site_url($register) . '?' . http_build_query($period)],
                ['label' => 'Calendar', 'href' => site_url($register) . '?' . http_build_query($period + ['view' => 'calendar'])],
            ],
        ];
    }

    public function excelRows(iterable $rows, DateTimeImmutable $month, array $selection): Generator
    {
        foreach ($this->people($rows, $selection['q']) as $person) {
            $counts = $person['counts'];
            if (! $this->matchesStatus($counts, $selection['status'])) {
                continue;
            }
            yield [
                $month->format('Y-m'), $person['name'], $person['number'], $person['branches'],
                $counts['worked'], $counts['leave'], $counts['absent'], $counts['off'],
                $counts['late'], $counts['early'], $person['hours'], $person['minutes'],
                $counts['review'], $counts['open'], $person['verification'], $counts['half'],
                $person['comparison']['target'] ?? '', $person['comparison']['shortfall'] ?? '', $person['comparison']['extra'] ?? '',
            ];
        }
    }

    private function people(iterable $rows, string $search): Generator
    {
        $people = [];
        foreach ($rows as $row) {
            $id = $row['employeeId'];
            $people[$id] ??= ['name' => $row['name'], 'number' => $row['number'], 'branches' => [], 'days' => [], 'minutes' => null];
            $people[$id]['branches'][$row['branchId']] = $row['branch'];
            foreach ($row['hoursComparison'] ?? [] as $measure => $minutes) {
                $people[$id]['comparison'][$measure] = ($people[$id]['comparison'][$measure] ?? 0) + $minutes;
            }
            if ($row['minutes'] !== null) {
                $people[$id]['minutes'] = ($people[$id]['minutes'] ?? 0) + $row['minutes'];
            }
            // Count each measure once per employee and date across the selected branches.
            foreach (self::DAY_TYPES as $kind) {
                if (AttendanceRegisterSummary::matches($row, $kind)) {
                    $people[$id]['days'][$kind][$row['date']] = true;
                }
            }
        }
        uasort($people, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        foreach ($people as $id => $person) {
            $person['branches'] = implode(', ', $person['branches']);
            if ($search !== '' && mb_stripos($person['name'] . ' ' . $person['number'] . ' ' . $person['branches'], $search) === false) {
                continue;
            }
            $counts = array_map('count', $person['days']) + array_fill_keys(self::DAY_TYPES, 0);
            $flags = array_filter([$counts['review'] > 0 ? $counts['review'] . ' to verify' : '', $counts['open'] > 0 ? $counts['open'] . ' open' : '']);
            yield $id => $person + [
                'counts' => $counts, 'hours' => $person['minutes'] === null ? '—' : AttendanceRegisterSummary::duration($person['minutes']),
                'verification' => $flags === [] ? 'No open flags' : implode(' · ', $flags),
            ];
        }
    }

    private function matchesStatus(array $counts, string $status): bool
    {
        return match ($status) {
            'attention' => $counts['review'] > 0 || $counts['open'] > 0,
            'review' => $counts['review'] > 0,
            'open' => $counts['open'] > 0,
            'clear' => $counts['review'] === 0 && $counts['open'] === 0,
            default => true,
        };
    }

    private function row(array $person, string $register, array $period): array
    {
        $counts = $person['counts'];
        $reviewFilters = $counts['review'] > 0 ? ['status' => 'review'] : ($counts['open'] > 0 ? ['status' => 'open'] : []);
        return [
            'name' => $person['name'], 'number' => $person['number'], 'branch' => $person['branches'],
            'comparison' => ContractWorkday::summary($person['comparison'] ?? null),
            'cells' => [
                $person['hours'], $counts['worked'] . ($counts['half'] ? ' + ' . $counts['half'] . ' half' : ''),
                (string) $counts['leave'], (string) $counts['absent'], (string) $counts['off'],
                $counts['late'] . ' / ' . $counts['early'],
                ['badge' => $person['verification'], 'tone' => $reviewFilters === [] ? 'success' : 'warning'],
            ],
            'actions' => [
                ['label' => 'Review records', 'href' => $register . '?' . http_build_query($period + $reviewFilters), 'icon' => 'audit', 'quiet' => true],
                ['label' => 'Open calendar', 'href' => $register . '?' . http_build_query($period + ['view' => 'calendar']), 'icon' => 'calendar', 'quiet' => true],
            ],
        ];
    }
}
