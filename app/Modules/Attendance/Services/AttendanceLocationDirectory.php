<?php

namespace App\Modules\Attendance\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;
use DateTimeZone;

final class AttendanceLocationDirectory
{
    public const SAVED_STATUSES = ['Enabled', 'Scheduled', 'Expired', 'Off'];

    private const PIN_SUBTITLE_VIEW = 'App\Modules\Attendance\Views\location_pin_subtitle';

    public function radiusSettings(?int $metres = null): array
    {
        $radius = $metres === null ? '' : AttendanceGeofence::radiusLabel($metres);
        $presets = ['1', '4', '6'];
        if ($radius !== '' && ! in_array($radius, $presets, true)) {
            array_unshift($presets, $radius);
        }

        return ['radius' => $radius, 'radiusPresets' => $presets];
    }

    public function branchRecords(array $rows, int $total): array
    {
        return $this->collection('branch-locations', 'Branch attendance radius', 'Branch', ['Location check', 'Radius'],
            array_map(static fn (array $row): array => [
                'name' => $row['name'],
                'cells' => [['badge' => $row['enabled'] ? 'Required' : 'Off', 'tone' => $row['enabled'] ? 'success' : 'neutral'],
                    $row['enabled'] && $row['radius'] !== '' ? $row['radius'] . ' km' : ''],
                'actions' => [['label' => 'Edit radius', 'ariaLabel' => 'Edit radius for ' . $row['name'],
                    'href' => '#' . $row['editor'], 'editor' => true, 'icon' => 'edit', 'quiet' => true, 'compact' => true]],
            ] + ($row['pinSubtitle'] ?? ['subtitle' => $row['branchAddress']]), $rows),
            RecordQuery::countLabel(count($rows), $total, 'branch', 'branches'),
            $total === 0 ? 'There are no active branches you can configure.' : 'No branches match these filters.',
        ) + ['subtitleView' => self::PIN_SUBTITLE_VIEW];
    }

    public function pinSubtitle(string $editor, string $placeholder, string $address = '', bool $lookupAddress = false): array
    {
        return [
            'subtitle' => $address !== '' ? $address : $placeholder,
            'hasSavedAddress' => $address !== '',
            'pinEditor' => $editor,
            'lookupAddress' => $lookupAddress,
        ];
    }

    public function employees(array $rows, string $path): array
    {
        return $this->collection('eligible-employees', 'Employee attendance locations', 'Employee', ['Home branch'],
            array_map(static fn (array $row): array => [
                'name' => $row['name'], 'cells' => [$row['branch_name']],
                'actions' => [['label' => 'Manage locations', 'ariaLabel' => 'Manage locations for ' . $row['name'],
                    'href' => site_url($path . '/' . $row['id']), 'quiet' => true, 'compact' => true]],
            ], $rows), count($rows) . (count($rows) === 1 ? ' employee' : ' employees'),
            'No employees match the current filters and branch access.');
    }

    public function requests(array $rows, string $path, DateTimeZone $zone): array
    {
        return $this->collection('location-requests', 'Work location requests', 'Employee', ['Location', 'Submitted', 'Status'],
            array_map(fn (array $row): array => [
                'name' => $row['employee_name'], 'subtitle' => 'Request #' . $row['id'],
                'cells' => [$row['label'], $this->submitted($row['submitted_at'], $zone), $this->pendingStatus()],
                'actions' => [['label' => 'Review request', 'ariaLabel' => 'Review ' . $row['label'] . ' for ' . $row['employee_name'],
                    'href' => site_url($path . '/' . $row['employee_id']) . '#review-location-' . $row['id'], 'quiet' => true, 'compact' => true]],
            ], $rows), count($rows) . ' pending', 'No work location requests are waiting for your review.');
    }

    public function submitted(string $value, DateTimeZone $zone): array
    {
        $date = (new DateTimeImmutable($value, new DateTimeZone('UTC')))->setTimezone($zone);
        return ['date' => $date->format(DATE_ATOM), 'dateLabel' => $date->format('d-m-Y, g:i a T')];
    }

    public function expiring(array $rows, string $path): array
    {
        return $this->collection('expiring-locations', 'Locations expiring in the next 14 days', 'Employee', ['Location', 'Last valid date'],
            array_map(static fn (array $row): array => [
                'name' => $row['employee_name'], 'cells' => [$row['label'], display_date($row['ends_on']) . ' · ' . $row['period_timezone']],
                'actions' => [['label' => 'Edit location', 'ariaLabel' => 'Edit ' . $row['label'] . ' for ' . $row['employee_name'],
                    'href' => site_url($path . '/' . $row['employee_id']) . '#employee-location-' . $row['id'], 'quiet' => true, 'compact' => true]],
            ], $rows), count($rows) . ' expiring', 'No temporary locations are due to expire.');
    }

    public function employeeOverview(array $rows, array $pending, string $path, array $filters): array
    {
        $counts = array_count_values(array_column($rows, 'locationStatus'));
        $matches = array_values(array_filter($rows, static fn (array $row): bool =>
            RecordQuery::applies($filters, $row['label'], $row['locationStatus'])));
        $summary = [];
        foreach (['Enabled', 'Scheduled'] as $status) {
            $summary[] = [
                'label' => $status === 'Enabled' ? 'Available now' : 'Scheduled locations', 'count' => $counts[$status] ?? 0,
                'selected' => $status === $filters['status'],
                'url' => site_url($path) . '?' . http_build_query(array_filter(
                    ['status' => $status, 'q' => $filters['q']], static fn (string $value): bool => $value !== '',
                )),
            ];
        }
        $summary[] = [
            'label' => 'Pending requests', 'count' => count($pending), 'selected' => false,
            'url' => $pending === [] ? null : '#employee-location-requests',
        ];

        return [
            'summary' => $summary, 'rows' => $matches,
            'savedLocations' => $this->savedLocations($matches, count($rows)),
            'locationRequests' => $this->employeeRequests($pending),
            'searchForm' => $filters + [
                'path' => $path, 'label' => 'Location name', 'statuses' => self::SAVED_STATUSES,
                'resetUrl' => site_url($path),
                'activeCount' => (int) ($filters['q'] !== '') + (int) ($filters['status'] !== ''),
            ],
        ];
    }

    private function savedLocations(array $rows, int $total): array
    {
        return $this->collection(
            'saved-employee-locations',
            'Saved locations',
            'Location',
            ['Radius', 'Availability', 'Status'],
            array_map(fn (array $row): array => [
                'name' => $row['label'],
                'cells' => [
                    $row['radius'] . ' km',
                    $this->periodLabel($row),
                    ['badge' => $row['locationStatus'] === 'Enabled' ? 'Available' : $row['locationStatus'], 'tone' => match ($row['locationStatus']) {
                        'Enabled' => 'success', 'Scheduled' => 'info', 'Expired' => 'warning', default => 'neutral',
                    }],
                ],
                'actions' => [[
                    'label' => 'Edit location', 'ariaLabel' => 'Edit ' . $row['label'],
                    'href' => '#' . $row['editor'], 'editor' => true, 'icon' => 'edit', 'quiet' => true, 'compact' => true,
                ]],
            ] + $this->pinSubtitle($row['editor'], 'Address not recorded', $row['address'] ?? '', true), $rows),
            RecordQuery::countLabel(count($rows), $total, 'location', 'locations'),
            $total === 0 ? 'No employee locations have been saved.' : 'No locations match these filters.',
        ) + ['subtitleView' => self::PIN_SUBTITLE_VIEW];
    }

    private function employeeRequests(array $rows): array
    {
        return $this->collection(
            'pending-employee-location-requests',
            'Pending location requests',
            'Location',
            ['Requested dates', 'Submitted', 'Status'],
            array_map(fn (array $row): array => [
                'name' => $row['label'],
                'cells' => [$this->periodLabel($row), $row['submitted'], $this->pendingStatus()],
                'actions' => [[
                    'label' => 'Review request', 'ariaLabel' => 'Review ' . $row['label'],
                    'href' => '#' . $row['editor'], 'editor' => true, 'icon' => 'edit', 'quiet' => true, 'compact' => true,
                ]],
            ] + $row['pinSubtitle'], $rows),
            count($rows) . ' pending',
            'No work location requests are waiting for review.',
        ) + ['subtitleView' => self::PIN_SUBTITLE_VIEW];
    }

    private function pendingStatus(): array
    {
        return ['badge' => 'Pending HR approval', 'tone' => 'warning'];
    }

    private function periodLabel(array $row): string
    {
        if ($row['starts_on'] === null) {
            return 'Ongoing';
        }
        $start = new DateTimeImmutable($row['starts_on']);
        if ($row['starts_on'] === $row['ends_on']) {
            return $start->format('d-m-Y');
        }
        $end = new DateTimeImmutable($row['ends_on']);

        return $start->format('d-m-Y') . ' – ' . $end->format('d-m-Y');
    }

    private function collection(string $key, string $heading, string $nameColumn, array $columns, array $rows, string $meta, string $empty): array
    {
        return compact('key', 'heading', 'nameColumn', 'columns', 'rows', 'meta', 'empty') + ['responsiveRows' => true];
    }
}
