<?php

namespace App\Modules\Duties\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;
use DateTimeZone;

final class FieldDutyPresenter
{
    private const TONES = [
        'pending' => 'warning', 'approved' => 'success', 'started' => 'info', 'arrived' => 'info',
        'completed' => 'success', 'returned' => 'success', 'declined' => 'danger', 'cancelled' => 'neutral',
    ];

    public function filters(mixed $search, mixed $status): array
    {
        $filters = RecordQuery::filters($search, $status, FieldDuties::STATUSES);
        $filters['status'] = array_search($filters['status'], FieldDuties::STATUSES, true) ?: '';
        return $filters;
    }

    public function directory(string $path, array $records, int $count, array $filters, int $page): array
    {
        $collection = $this->collection($path, $records, $count, 'Field duty register');
        $status = FieldDuties::STATUSES[$filters['status']] ?? '';
        $search = [
            'path' => $path, 'label' => 'Duty title or employee', 'q' => $filters['q'], 'status' => $status,
            'statuses' => array_values(FieldDuties::STATUSES), 'resetUrl' => site_url($path),
            'activeCount' => (int) ($filters['q'] !== '') + (int) ($status !== ''),
        ];
        $pager = ['path' => $path, 'page' => $page, 'more' => $page * 30 < $count, 'filters' => array_filter(['q' => $filters['q'], 'status' => $status])];
        return compact('collection', 'search', 'pager');
    }

    public function collection(string $path, array $records, int $count, string $heading): array
    {
        $rows = array_map(static fn (array $row): array => [
            'name' => $row['title'],
            'cells' => [
                $row['employee_name'], $row['work_branch'] ?? $row['destination'],
                self::dates($row),
                ['badge' => FieldDuties::STATUSES[$row['status']], 'tone' => self::TONES[$row['status']]],
            ],
            'actions' => [['label' => 'View duty', 'href' => site_url("$path/{$row['id']}"), 'quiet' => true]],
        ], $records);
        return [
            'key' => 'field-duties', 'heading' => $heading, 'nameColumn' => 'Duty',
            'columns' => ['Employee', 'Work location', 'Dates', 'Status'], 'rows' => $rows,
            'meta' => RecordQuery::countLabel(count($rows), $count, 'duty', 'duties'), 'empty' => 'No field duties match this view.',
            'responsiveRows' => true,
        ];
    }

    public function detail(array $duty, array $events): array
    {
        $zone = new DateTimeZone($duty['timezone']);
        $utc = new DateTimeZone('UTC');
        $facts = [
            'Employee' => $duty['employee_name'], 'Home branch' => $duty['home_branch'],
            'Work branch' => $duty['work_branch'] ?? 'Off site', 'Destination' => $duty['destination'],
            'Duty type' => FieldDuties::KINDS[$duty['kind']], 'Scheduled dates' => self::dates($duty),
            'Cost centre' => $duty['cost_center'], 'Internal reference' => $duty['case_reference'],
        ];
        $history = [];
        $travel = 0;
        $departure = null;
        $finished = null;
        foreach ($events as $event) {
            $when = new DateTimeImmutable($event['recorded_at'], $utc);
            $stamp = $when->getTimestamp();
            switch ($event['action']) {
                case 'start':
                    $departure = $stamp;
                    break;
                case 'arrive':
                    $travel += max(0, $stamp - ($departure ?? $stamp));
                    break;
                case 'complete':
                    $finished = $stamp;
                    break;
                case 'return':
                    $travel += max(0, $stamp - ($finished ?? $stamp));
                    break;
            }
            $history[] = [
                'label' => FieldDuties::STATUSES[$event['status']], 'reason' => $event['reason'],
                'localTime' => $when->setTimezone($zone)->format('d-m-Y, H:i T'),
            ];
        }
        if ($departure !== null && count(array_filter($events, static fn (array $event): bool => $event['action'] === 'arrive')) > 0) {
            $facts['Recorded travel intervals'] = intdiv($travel, 3600) . ' h ' . intdiv($travel % 3600, 60) . ' min';
        }
        return ['facts' => array_filter($facts, static fn (string $value): bool => $value !== ''), 'history' => $history,
            'status' => FieldDuties::STATUSES[$duty['status']], 'statusTone' => self::TONES[$duty['status']]];
    }

    private static function dates(array $duty): string
    {
        $start = display_date($duty['starts_on']);
        return $duty['starts_on'] === $duty['ends_on'] ? $start : $start . ' to ' . display_date($duty['ends_on']);
    }
}
