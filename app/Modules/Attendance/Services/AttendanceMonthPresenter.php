<?php

namespace App\Modules\Attendance\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;
use DateTimeZone;

final class AttendanceMonthPresenter
{
    private const VIEWS = ['exceptions' => 'Exceptions', 'employees' => 'Employee totals', 'history' => 'Review history'];
    private const ISSUES = [
        'missing_checkout' => 'Missing Tap Out',
        'open_break' => 'Open break',
        'emergency_report_missing' => 'Emergency work report pending',
        'invalid_interval' => 'Invalid attendance interval',
        'pending_correction' => 'Attendance correction pending',
        'pending_leave' => 'Leave approval pending',
        'pending_cancellation' => 'Leave cancellation pending',
    ];

    public function __construct(private string $path, private int $companyId)
    {
    }

    public function filters(array $input): array
    {
        $query = RecordQuery::filters($input['q'] ?? null, $input['issue'] ?? null, array_keys(self::ISSUES));
        $requested = $input['view'] ?? null;
        $view = is_string($requested) && isset(self::VIEWS[$requested]) ? $requested : 'exceptions';
        return [
            'view' => $view,
            'q' => $view === 'history' ? '' : $query['q'],
            'issue' => $view === 'exceptions' ? $query['status'] : '',
            'page' => min(100000, RecordQuery::positiveId($input['page'] ?? null) ?? 1),
        ];
    }

    public function pageData(
        array $branch, array $branches, DateTimeImmutable $start, array $report, ?array $latest, array $history,
        array $filters, bool $includeRequests, bool $canReview, ?string $block, int $actor, string $defaultMonth,
        array $numbers = [],
    ): array {
        $branchId = (int) $branch['id'];
        $period = ['branch' => $branchId, 'month' => $start->format('Y-m')];
        $view = $filters['view'];
        $current = ($latest['state'] ?? null) === 'reviewed';
        $changed = $current && $includeRequests && ! hash_equals($latest['source_hash'], $report['hash']);
        $state = match (true) {
            $changed => 'Recheck required',
            $current && $includeRequests => 'Reviewed',
            $current => 'Review recorded',
            ($latest['state'] ?? null) === 'reopened' => 'Reopened',
            default => 'Awaiting review',
        };

        $canRecord = $canReview && $branch['archived_at'] === null;
        $actions = [];
        if ($canRecord && $block === null && (! $current || $changed)) {
            $actions[] = ['state' => 'reviewed', 'label' => $changed ? 'Record updated review' : 'Record review', 'icon' => 'audit'];
        }
        if ($canRecord && $current) {
            $actions[] = ['state' => 'reopened', 'label' => 'Reopen review', 'icon' => 'edit'];
        }
        $actions = array_map(static fn (array $action): array => $action + [
            'href' => '#month-review-' . $action['state'], 'editor' => true, 'quiet' => $action['state'] === 'reopened',
        ], $actions);
        $tabs = [];
        foreach (self::VIEWS as $key => $label) {
            $tabs[] = [
                'label' => $label, 'current' => $view === $key, 'href' => $this->url($period + ['view' => $key]),
            ];
        }

        $collection = match ($view) {
            'employees' => $this->employeeCollection($report['people'], $filters, $numbers),
            'history' => $this->historyCollection($history, $actor, $canReview),
            default => $this->exceptionsCollection($report['issues'], $filters, $branchId, $numbers),
        };
        $page = $filters['page'];
        $pageSize = $view === 'history' ? 10 : 25;
        $rows = $collection['rows'];
        $offset = $view === 'history' ? 0 : ($page - 1) * $pageSize;
        $collection['rows'] = array_slice($rows, $offset, $pageSize);
        $collection['meta'] = count($collection['rows']) . ' on this page';

        return [
            'title' => $branch['name'] . ' · ' . $start->format('F Y'), 'state' => $state,
            'stateTone' => $changed || ($latest['state'] ?? null) === 'reopened' ? 'warning' : ($current ? 'success' : 'neutral'),
            'totals' => $report['totals'], 'period' => $period, 'tabs' => $tabs, 'view' => $view, 'path' => $this->path,
            'collection' => $collection, 'block' => $current && ! $changed ? null : $block,
            'actions' => $actions,
            'includesLeave' => $includeRequests, 'archived' => $branch['archived_at'] !== null,
            'revision' => (int) ($latest['revision'] ?? 0), 'sourceHash' => $report['hash'],
            'search' => [
                'branches' => $branches, 'issues' => $includeRequests ? self::ISSUES : array_diff_key(self::ISSUES, array_flip(['pending_leave', 'pending_cancellation'])),
                'q' => $filters['q'], 'issue' => $filters['issue'], 'reset' => $this->url($period + ['view' => $view]),
                'active' => (int) ($period['month'] !== $defaultMonth) + (int) ($branchId !== (int) array_key_first($branches))
                    + (int) ($view !== 'history' && $filters['q'] !== '') + (int) ($view === 'exceptions' && $filters['issue'] !== ''),
            ],
            'pager' => [
                'page' => $page, 'more' => count($rows) > $offset + $pageSize,
                'filters' => $period + ['view' => $view, 'q' => $filters['q'], 'issue' => $filters['issue']],
            ],
            'dailyUrl' => site_url("organization/{$this->companyId}/attendance/daily") . '?' . http_build_query([
                'branch' => $branchId, 'date' => $start->format('Y-m-d'),
            ]),
            'calendarUrl' => site_url("organization/{$this->companyId}/attendance/register") . '?' . http_build_query([
                'branch' => $branchId, 'from' => $start->format('Y-m-d'), 'to' => $start->format('Y-m-t'), 'view' => 'calendar',
            ]),
            'verificationUrl' => site_url("organization/{$this->companyId}/attendance/verification") . '?' . http_build_query($period),
        ];
    }

    private function exceptionsCollection(array $issues, array $filters, int $branch, array $numbers): array
    {
        $rows = [];
        $search = ['q' => $filters['q'], 'status' => $filters['issue']];
        foreach (array_reverse($issues) as $item) {
            $number = $numbers[$item['employee_id']] ?? 'Record #' . $item['employee_id'];
            if (! RecordQuery::applies($search, $item['employee_name'] . ' ' . $number, $item['issue'])) {
                continue;
            }
            $rows[] = [
                'name' => $item['employee_name'],
                'subtitle' => $number,
                'sessionId' => $item['issue'] === 'missing_checkout' ? (int) $item['ref_id'] : null,
                'cells' => [['date' => $item['work_date']], ['badge' => self::ISSUES[$item['issue']], 'tone' => 'warning']],
                'actions' => [[
                    'label' => match ($item['issue']) {
                        'pending_correction' => 'View correction',
                        'pending_leave', 'pending_cancellation' => 'Review leave',
                        default => 'Open source',
                    }, 'href' => $this->source($item, $branch), 'icon' => 'file', 'quiet' => true, 'compact' => true,
                    'ariaLabel' => self::ISSUES[$item['issue']] . ' for ' . $item['employee_name'] . ' · ' . $number,
                ]],
            ];
        }
        return [
            'key' => 'attendance-month-exceptions', 'heading' => 'Attendance exceptions', 'nameColumn' => 'Employee',
            'columns' => ['Work date', 'Issue'], 'rows' => $rows, 'responsiveRows' => true,
            'empty' => 'No exceptions match this branch, month, and filter.',
        ];
    }

    private function employeeCollection(array $people, array $filters, array $numbers): array
    {
        uasort($people, static fn (array $left, array $right): int => strnatcasecmp($left['name'], $right['name']));
        $rows = [];
        foreach ($people as $employeeId => $person) {
            $number = $numbers[$employeeId] ?? 'Record #' . $employeeId;
            if (mb_stripos($person['name'] . ' ' . $number, $filters['q']) === false) {
                continue;
            }
            $rows[] = [
                'name' => $person['name'],
                'subtitle' => $number,
                'cells' => array_map('strval', [$person['recordedDays'], $person['intervals'], $person['leave'], $person['issues']]),
            ];
        }
        return [
            'key' => 'attendance-month-employees', 'heading' => 'Employee totals', 'nameColumn' => 'Employee', 'readOnly' => true,
            'columns' => ['Recorded days', 'Completed intervals', 'Approved leave entries', 'Exceptions'],
            'rows' => $rows, 'responsiveRows' => true, 'empty' => 'No employee records match this branch, month, and filter.',
        ];
    }

    private function historyCollection(array $history, int $actor, bool $canReview): array
    {
        $columns = ['State', 'Recorded at', 'Recorded days', 'Exceptions'];
        if ($canReview) {
            $columns[] = 'Reason';
        }
        $rows = [];
        foreach ($history as $item) {
            $totals = json_decode($item['totals'], true, flags: JSON_THROW_ON_ERROR);
            $time = new DateTimeImmutable($item['recorded_at']);
            $cells = [
                ['badge' => ucfirst($item['state']), 'tone' => $item['state'] === 'reviewed' ? 'success' : 'warning'],
                $time->setTimezone(new DateTimeZone($item['timezone']))->format('d-m-Y, g:i a T'),
                (string) $totals['recordedDays'], (string) $totals['issues'],
            ];
            if ($canReview) {
                $cells[] = $item['reason'];
            }
            $reviewer = (int) $item['actor_id'] === $actor ? 'You' : 'Account #' . $item['actor_id'];
            $rows[] = ['name' => "Revision {$item['revision']} · $reviewer", 'cells' => $cells];
        }
        return [
            'key' => 'attendance-month-history', 'heading' => 'Review history', 'nameColumn' => 'Revision', 'readOnly' => true,
            'columns' => $columns, 'rows' => $rows, 'responsiveRows' => true,
            'empty' => 'No review has been recorded for this branch and month.',
        ];
    }

    private function source(array $issue, int $branch): string
    {
        $base = "organization/{$this->companyId}";
        $id = (int) $issue['ref_id'];
        $query = http_build_query(['branch' => $branch, 'date' => $issue['work_date'], 'employee' => (int) $issue['employee_id']]);
        return match ($issue['issue']) {
            'pending_correction' => site_url("$base/attendance/corrections") . "?request=$id#review-correction-$id",
            'pending_leave', 'pending_cancellation' => site_url("$base/leave") . "?request=$id#review-leave-$id",
            default => site_url("$base/attendance") . '?' . $query,
        };
    }

    private function url(array $filters): string
    {
        return site_url($this->path) . '?' . http_build_query($filters);
    }
}
