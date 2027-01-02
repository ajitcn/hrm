<?php

namespace App\Modules\Attendance\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use Generator;

final class AttendanceRegisterPresenter
{
    private const PAGE_SIZE = 31;
    private const COLUMNS = ['Branch', 'Status', 'Shift', 'First in', 'Last out', 'Work minutes', 'Verification', 'Details'];

    public function defaults(DateTimeImmutable $now, string $zone): array
    {
        $date = $now->setTimezone(new DateTimeZone($zone));
        return ['from' => $date->format('Y-m-01'), 'to' => $date->format('Y-m-t')];
    }

    public function period(array $input, array $defaults): array
    {
        $from = $input['from'] ?? $defaults['from'];
        $to = $input['to'] ?? $defaults['to'];
        if (! is_string($from) || ! is_string($to) || ! AttendanceDates::validDate($from) || ! AttendanceDates::validDate($to)
            || $from < '1001-01-01' || $to > '9998-12-31' || $to < $from
            || (new DateTimeImmutable($from, new DateTimeZone('UTC')))->diff(new DateTimeImmutable($to, new DateTimeZone('UTC')))->days > 30) {
            throw new DomainException('Choose a valid date range of up to 31 days.');
        }
        return compact('from', 'to');
    }

    public function directory(
        iterable $rows, string $path, array $period, array $defaults, array $branches, ?int $branch, int $page, bool $team,
        ?string $error, bool $calendar, string $status, string $today, ?int $employee, bool $grid = false,
    ): array
    {
        $items = [];
        $gridRows = $gridPeople = [];
        $seen = 0;
        $employeeOptions = [];
        $summary = new AttendanceRegisterSummary();
        $offset = ($page - 1) * self::PAGE_SIZE;
        foreach ($rows as $row) {
            if ($team) {
                $employeeOptions[$row['employeeId']] = trim($row['name'] . ($row['number'] === '' ? '' : ' · ' . $row['number']));
            }
            if ($employee !== null && $employee !== $row['employeeId']) {
                continue;
            }
            $summary->add($row, $calendar && (! $team || $employee !== null));
            if (! AttendanceRegisterSummary::matches($row, $status)) {
                continue;
            }
            $index = $seen++;
            if ($grid) {
                $person = $row['employeeId'] . '-' . $row['branchId'];
                $gridPeople[$person] ??= count($gridPeople);
                if (intdiv($gridPeople[$person], 20) === $page - 1) {
                    $gridRows[] = $row;
                }
                continue;
            }
            if ($calendar || $index < $offset || count($items) >= self::PAGE_SIZE) {
                continue;
            }
            $items[] = $team ? $this->teamDay($row) : $this->personalDay($row);
        }
        natcasesort($employeeOptions);
        $peopleFilters = ($branch === null ? [] : ['branch' => $branch]) + ($employee === null ? [] : ['employee' => $employee]);
        $scopeFilters = $period + $peopleFilters;
        $filters = $scopeFilters + ($status === '' ? [] : ['status' => $status]);
        $calendarFilters = $scopeFilters + ['view' => 'calendar'];
        $monthFilters = $peopleFilters;
        if ($grid) {
            $monthFilters['view'] = 'grid';
        }
        $monthFilters += $calendar ? ['view' => 'calendar'] : ($status === '' ? [] : ['status' => $status]);
        $month = (new DateTimeImmutable($period['from'], new DateTimeZone('UTC')))->modify('first day of this month');
        $monthLinks = [];
        foreach (['Previous month' => $month->modify('-1 month'), 'This month' => new DateTimeImmutable($today),
            'Next month' => $month->modify('+1 month')] as $label => $date) {
            $monthLinks[] = ['label' => $label, 'href' => site_url($path) . '?' . http_build_query([
                'from' => $date->format('Y-m-01'), 'to' => $date->format('Y-m-t'),
            ] + $monthFilters), 'quiet' => true];
        }
        $exportFilters = $calendar ? $scopeFilters : $filters;
        $totals = $summary->totals();
        $periodLabel = display_date($period['from']) . ' to ' . display_date($period['to']);
        $scopeLabel = $branch === null ? 'All available branches' : $branches[$branch]['name'];
        $selectionLabel = $employee === null ? $scopeLabel : $scopeLabel . ' · ' . ($employeeOptions[$employee] ?? 'Selected employee');
        $teamMeta = $calendar ? $selectionLabel : $seen . ($seen === 1 ? ' record' : ' records') . ' · ' . $selectionLabel;
        $personalMeta = $calendar ? $scopeLabel : $seen . ($seen === 1 ? ' day' : ' days') . ' · ' . $scopeLabel;
        if ($status !== '') {
            $personalMeta .= ' · ' . AttendanceRegisterSummary::FILTERS[$status];
        }
        return [
            'collection' => [
                'key' => $team ? 'attendance-register' : 'attendance-history',
                'heading' => $team ? 'Employee attendance' : 'Daily attendance', 'nameColumn' => $team ? 'Employee' : 'Work date',
                'columns' => $team ? ['Work date', 'Status', 'Tap In', 'Tap Out', 'Working hours', 'Shift and notes']
                    : ['Status', 'Tap In', 'Tap Out', 'Working hours', 'Branch and shift', 'Details'],
                'rows' => $items, 'readOnly' => true, 'responsiveRows' => true,
                'meta' => $team ? $teamMeta : $personalMeta,
                'empty' => 'No attendance days match these filters.',
                'cellViews' => $team ? array_fill(2, 4, 'App\Modules\Attendance\Views\attendance_history_fact')
                    : array_fill(1, 5, 'App\Modules\Attendance\Views\attendance_history_fact'),
            ] + ($team ? [
                'identityView' => 'App\Modules\Attendance\Views\attendance_review_identity',
                'cardView' => 'App\Modules\Attendance\Views\attendance_register_card',
            ] : []),
            'filters' => $filters,
            'gridRows' => $gridRows, 'gridMore' => count($gridPeople) > 20 * $page,
            'pager' => ['page' => $page, 'more' => $seen > $offset + self::PAGE_SIZE, 'filters' => $filters],
            'activeFilterCount' => (int) ($period !== $defaults) + count($peopleFilters) + (int) ($status !== ''),
            'branches' => $branches, 'employees' => $employeeOptions, 'path' => $path, 'error' => $error, 'monthLinks' => $monthLinks,
            'periodLabel' => $periodLabel,
            'selectionLabel' => $selectionLabel,
            'activeStatusLabel' => AttendanceRegisterSummary::FILTERS[$status] ?? '',
            'clearStatusUrl' => site_url($path) . '?' . http_build_query($scopeFilters),
            'calendar' => $calendar, 'statusOptions' => AttendanceRegisterSummary::FILTERS,
            'calendarMonths' => $calendar ? (new AttendanceRegisterCalendar())->months($summary, $path, $period, $peopleFilters, $today) : [],
            'teamCalendar' => $team && $employee === null,
            'calendarLegend' => $team ? AttendanceRegisterSummary::CALENDAR_LEGEND : [],
            'tabs' => [
                ['label' => 'Records', 'href' => site_url($path) . '?' . http_build_query($scopeFilters), 'current' => ! $calendar],
                ['label' => 'Calendar', 'href' => site_url($path) . '?' . http_build_query($calendarFilters), 'current' => $calendar],
            ],
            'metrics' => $this->metrics($totals, $path, $scopeFilters, $team),
            'reasons' => $summary->reasons(), 'team' => $team,
            'export' => $error === null && ($calendar ? $totals['records'] : $seen) > 0 ? [
                'label' => 'Download Excel', 'href' => site_url($path . '/export') . '?' . http_build_query($exportFilters), 'icon' => 'file',
            ] : null,
        ];
    }

    private function teamDay(array $row): array
    {
        $notes = array_unique(array_filter([$row['review'], $row['details']]));
        return [
            'name' => $row['name'], 'number' => $row['number'], 'branch' => $row['branch'],
            'cells' => [
                ['date' => $row['date']], AttendanceRegisterSummary::statusCell($row),
                ['primary' => $row['calendarIn'] ?? '—', 'secondary' => '', 'measure' => 'Tap In', 'title' => $row['firstIn']],
                ['primary' => $row['calendarOut'] ?? ($row['open'] ? 'Open' : '—'), 'secondary' => '',
                    'measure' => $row['open'] ? 'Open session' : 'Tap Out', 'title' => $row['lastOut']],
                ['primary' => $row['minutes'] === null ? '—' : AttendanceRegisterSummary::duration($row['minutes']),
                    'secondary' => '', 'measure' => 'Total work'],
                ['primary' => $row['shift'] ?? '—', 'secondary' => implode(' · ', $notes),
                    'measure' => $row['review'] === null ? null : 'Needs verification'],
            ],
        ];
    }

    private function personalDay(array $row): array
    {
        $minutes = $row['minutes'];
        return [
            'name' => display_date($row['date']),
            'cells' => [
                AttendanceRegisterSummary::statusCell($row),
                ['primary' => $row['calendarIn'] ?? '—', 'secondary' => '',
                    'measure' => $row['calendarIn'] === null ? null : 'Tap In', 'title' => $row['firstIn']],
                ['primary' => $row['calendarOut'] ?? ($row['open'] ? 'Open' : '—'), 'secondary' => '',
                    'measure' => $row['open'] ? 'Open session' : ($row['calendarOut'] === null ? null : 'Tap Out'),
                    'title' => $row['lastOut']],
                ['primary' => $minutes === null ? '—' : AttendanceRegisterSummary::duration($minutes),
                    'secondary' => '', 'title' => $minutes === null ? null : $minutes . ' minutes',
                    'measure' => $minutes === null ? null : 'Total work'],
                ['primary' => $row['branch'], 'secondary' => $row['shift'] ?? ''],
                ['primary' => $row['review'] ?? ($row['details'] === '' ? '—' : $row['details']),
                    'secondary' => $row['review'] === null || $row['details'] === $row['review'] ? '' : $row['details'],
                    'measure' => $row['review'] === null ? null : 'Needs verification'],
            ],
        ];
    }

    private function metrics(array $totals, string $path, array $scopeFilters, bool $team): array
    {
        $metrics = [
            'records' => ['label' => 'Attendance records', 'value' => $totals['records'], 'tone' => 'neutral', 'secondary' => $team],
            'completed' => ['label' => 'Completed work', 'value' => AttendanceRegisterSummary::duration($totals['minutes']),
                'tone' => $team && $totals['minutes'] > 0 ? 'success' : 'neutral'],
        ];
        foreach ([
            'worked' => 'success', 'half' => 'warning', 'absent' => 'danger', 'leave' => 'info', 'off' => 'neutral',
            'review' => 'warning', 'open' => 'warning', 'late' => 'warning', 'early' => 'warning',
        ] as $status => $tone) {
            $metrics[$status] = [
                'label' => AttendanceRegisterSummary::FILTERS[$status], 'value' => $totals[$status],
                'tone' => $team && $totals[$status] === 0 ? 'neutral' : $tone,
                'secondary' => $status === 'half' || in_array($status, $team ? ['off', 'late', 'early'] : ['off', 'open', 'late', 'early'], true),
                'href' => $totals[$status] === 0 ? null : site_url($path) . '?' . http_build_query($scopeFilters + ['status' => $status]),
            ];
        }
        if ($team) {
            return array_replace(array_fill_keys(['review', 'open', 'absent', 'worked', 'completed', 'leave'], null), $metrics);
        }
        return $metrics;
    }

    public function excelColumns(bool $team): array
    {
        return [...($team ? ['Employee', 'Employee number'] : []), 'Work date', ...self::COLUMNS,
            'Target minutes', 'Shortfall minutes', 'Extra minutes'];
    }

    public function excelRows(iterable $rows, bool $team, string $status = '', ?int $employee = null): Generator
    {
        foreach ($rows as $row) {
            if (($employee !== null && $employee !== $row['employeeId']) || ! AttendanceRegisterSummary::matches($row, $status)) {
                continue;
            }
            yield [
                ...($team ? [$row['name'], $row['number']] : []), $row['date'], $row['branch'], $row['status'], $row['shift'],
                $row['firstIn'] ?? '', $row['lastOut'] ?? '', $row['minutes'] ?? '', $row['review'] ?? '', $row['details'],
                $row['hoursComparison']['target'] ?? '', $row['hoursComparison']['shortfall'] ?? '', $row['hoursComparison']['extra'] ?? '',
            ];
        }
    }
}
