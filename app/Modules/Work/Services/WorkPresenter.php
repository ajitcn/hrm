<?php

namespace App\Modules\Work\Services;

use App\Libraries\RecordQuery;
use App\Modules\Work\Models\WorkTaskModel;
use DateTimeImmutable;
use DateTimeZone;

final class WorkPresenter
{
    public const STATUS = [
        'assigned' => 'Assigned', 'in_progress' => 'In progress', 'blocked' => 'Blocked',
        'completed' => 'Awaiting review', 'reviewed' => 'Completed', 'cancelled' => 'Cancelled',
    ];

    private const FILTERS = [
        'Open' => WorkTaskModel::OPEN, 'Assigned' => ['assigned'], 'In progress' => ['in_progress'], 'Blocked' => ['blocked'],
        'Awaiting review' => ['completed'], 'Completed' => ['reviewed'], 'Cancelled' => ['cancelled'],
    ];

    private const TONES = [
        'assigned' => 'neutral', 'in_progress' => 'info', 'blocked' => 'danger',
        'completed' => 'warning', 'reviewed' => 'success', 'cancelled' => 'neutral',
    ];

    public function filters(mixed $query, mixed $status): array
    {
        $statuses = [...array_keys(self::FILTERS), 'Overdue', 'Due today', 'Upcoming'];
        return RecordQuery::filters($query, $status, $statuses) + ['states' => self::FILTERS, 'statuses' => $statuses];
    }

    public function directory(array $result, string $path, array $filters, int $page, bool $team, DateTimeImmutable $now): array
    {
        $rows = array_map(fn (array $task): array => $this->record($task, $path, $team, $now), $result['rows']);
        $searchForm = $this->search($path, $filters, $team ? 'Task, employee, project, or branch' : 'Task, project, or branch');
        return [
            'collection' => [
                'key' => $team ? 'team-work-tasks' : 'my-work-tasks', 'heading' => $team ? 'Team tasks' : 'Assigned work',
                'nameColumn' => 'Task', 'columns' => $this->columns($team), 'rows' => $rows,
                'meta' => RecordQuery::countLabel(count($rows), $result['total'], 'task', 'tasks'),
                'responsiveRows' => true,
                'empty' => $searchForm['activeCount'] > 0 ? 'No tasks match these filters.' : 'No tasks to show.',
            ],
            'searchForm' => $searchForm,
            'quickTabs' => $team ? [] : RecordQuery::statusTabs($path, [
                '' => 'All tasks', 'Open' => 'Open', 'Overdue' => 'Overdue', 'Awaiting review' => 'Awaiting review',
            ], $filters['status'], $filters['q']),
            'pager' => ['page' => $page, 'more' => $result['more'], 'filters' => array_filter(array_intersect_key($filters, ['q' => true, 'status' => true]))],
        ];
    }

    public function planner(array $tasks, string $path, DateTimeImmutable $now): array
    {
        return [
            'key' => 'planner-tasks', 'heading' => 'Tasks due', 'nameColumn' => 'Task', 'columns' => $this->columns(true),
            'rows' => array_map(fn (array $task): array => $this->record($task, $path, true, $now), $tasks),
            'meta' => RecordQuery::countLabel(count($tasks), count($tasks), 'task', 'tasks'),
            'responsiveRows' => true,
            'empty' => 'No tasks are due on this date in the selected branches.',
        ];
    }

    public function detail(array $task, array $history, string $path, bool $team, int $actor, array $projects = []): array
    {
        $open = in_array($task['status'], WorkTaskModel::OPEN, true);
        $manager = $team && (int) $task['employee_user_id'] !== $actor;
        if ($task['project_id'] !== null && ! in_array((int) $task['project_id'], array_map('intval', array_column($projects, 'id')), true)) {
            $projects[] = ['id' => $task['project_id'], 'name' => $task['project_name'], 'branch_name' => $task['branch_name']];
        }
        $history = array_map(static function (array $event) use ($task): array {
            $event['label'] = match ($event['kind']) {
                'assigned' => 'Assigned',
                'edited' => 'Task edited',
                'progress' => self::STATUS[$event['status']],
                'review' => 'Reviewed and completed',
                'return' => 'Returned for follow-up',
                'cancel' => 'Cancelled',
                default => $event['kind'],
            };
            $event['localTime'] = (new DateTimeImmutable($event['recorded_at']))->setTimezone(new DateTimeZone($task['timezone']))
                ->format('d-m-Y, g:i a T');
            return $event;
        }, $history);
        return [
            'task' => $task, 'history' => $history, 'path' => "$path/{$task['id']}", 'backPath' => site_url($path),
            'status' => self::STATUS[$task['status']], 'statusTone' => self::TONES[$task['status']], 'team' => $team, 'projects' => $projects,
            'canEdit' => $manager && $open, 'canCancel' => $manager && $open, 'canReview' => $manager && $task['status'] === 'completed',
            'canUpdate' => ! $team && $open,
            'progressOptions' => array_intersect_key(self::STATUS, ['in_progress' => true, 'blocked' => true]) + ['completed' => 'Submit as complete'],
        ];
    }

    public function search(string $path, array $filters, string $label): array
    {
        return [
            'path' => $path, 'label' => $label, 'resetUrl' => site_url($path),
            'activeCount' => (int) ($filters['q'] !== '') + (int) ($filters['status'] !== ''),
        ] + $filters;
    }

    private function columns(bool $team): array
    {
        return [...($team ? ['Assigned to'] : []), 'Branch', 'Project', 'Due date', 'Status', 'Deadline'];
    }

    private function record(array $task, string $path, bool $team, DateTimeImmutable $now): array
    {
        $due = '';
        if (in_array($task['status'], WorkTaskModel::OPEN, true)) {
            $today = $now->setTimezone(new DateTimeZone($task['timezone']))->format('Y-m-d');
            $due = match (true) {
                $task['due_on'] < $today => 'Overdue',
                $task['due_on'] === $today => 'Due today',
                default => '',
            };
        }
        return [
            'name' => $task['title'],
            'cells' => [
                ...($team ? [$task['employee_name']] : []), $task['branch_name'], $task['project_name'] ?? '',
                ['date' => $task['due_on']], ['badge' => self::STATUS[$task['status']], 'tone' => self::TONES[$task['status']]],
                $due === '' ? '' : ['badge' => $due, 'tone' => $due === 'Overdue' ? 'danger' : 'warning'],
            ],
            'actions' => [[
                'label' => 'Open task', 'ariaLabel' => 'Open task ' . $task['title'],
                'href' => site_url("$path/{$task['id']}"), 'quiet' => true, 'compact' => true,
            ]],
        ];
    }
}
