<?php

namespace App\Modules\Work\Services;

use App\Libraries\RecordQuery;

final class TimesheetPresenter
{
    public function filters(mixed $page, mixed $status): array
    {
        return [
            min(100000, RecordQuery::positiveId($page) ?? 1),
            is_string($status) && isset(Timesheets::STATES[$status]) ? $status : '',
        ];
    }

    public function directory(
        string $path, array $items, int $page, string $status, int $actor, bool $team, bool $canReview = true, ?int $requestId = null,
    ): array
    {
        $rows = array_map(static fn (array $row): array => $row + [
            'duration' => intdiv((int) $row['minutes'], 60) . ' h ' . ((int) $row['minutes'] % 60) . ' min',
            'canAct' => $row['status'] === 'pending' && (! $team || ($canReview && (int) $row['employee_account'] !== $actor)),
        ], array_slice($items, 0, 25));
        $records = array_map(static function (array $row) use ($team): array {
            $badge = ['badge' => Timesheets::STATES[$row['status']], 'tone' => match ($row['status']) {
                'approved' => 'success', 'pending' => 'warning', 'rejected' => 'danger', default => 'neutral',
            }];
            return [
                'name' => $team ? $row['employee'] : display_date($row['work_date']),
                'cells' => [
                    ...($team ? [['date' => $row['work_date']]] : []),
                    $row['project'] ?? '', $row['duration'], $badge, $row['description'], $row['review_reason'] ?? '',
                ],
                'actions' => $row['canAct'] ? [[
                    'label' => $team ? 'Review' : 'Withdraw', 'href' => '#timesheet-' . $row['id'],
                    'editor' => true, 'quiet' => true, 'icon' => $team ? 'audit' : 'exit',
                ]] : [],
            ];
        }, $rows);

        return compact('path', 'rows', 'team', 'status', 'requestId') + [
            'states' => Timesheets::STATES,
            'activeFilterCount' => (int) ($status !== '') + (int) ($requestId !== null),
            'pager' => ['page' => $page, 'more' => count($items) > 25, 'filters' => array_filter(['status' => $status, 'request' => $requestId])],
            'collection' => [
                'key' => $team ? 'team-timesheets' : 'my-timesheets', 'heading' => $team ? 'Team entries' : 'Timesheet entries',
                'nameColumn' => $team ? 'Employee' : 'Work date',
                'columns' => [...($team ? ['Work date'] : []), 'Project', 'Time worked', 'Status', 'Work summary', 'Review reason'],
                'rows' => $records, 'responsiveRows' => true,
                'empty' => 'No timesheets match these filters.', 'meta' => count($records) . ' on this page',
            ],
        ];
    }
}
