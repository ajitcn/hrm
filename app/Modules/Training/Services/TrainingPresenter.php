<?php

namespace App\Modules\Training\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;
use DateTimeZone;

final class TrainingPresenter
{
    public const STATUSES = ['Assigned', 'In progress', 'Overdue', 'Completed', 'Expires soon', 'Expired', 'Cancelled'];
    public const COURSE_STATUSES = ['Active', 'Archived'];
    private const PAGE_SIZE = 25;

    public function catalog(array $courses, string $path, array $filters, bool $canUpdate = true, bool $canArchive = true): array
    {
        $rows = $editors = [];
        foreach ($courses as $course) {
            $active = $course['archived_at'] === null;
            $status = $active ? 'Active' : 'Archived';
            if (! RecordQuery::applies($filters, $course['code'] . ' ' . $course['name'], $status)) {
                continue;
            }
            $id = (int) $course['id'];
            $editors[] = $course + ['statusAction' => $active ? 'archive' : 'restore', 'statusLabel' => $active ? 'Archive' : 'Restore'];
            $rows[] = [
                'name' => $course['name'],
                'cells' => [$course['code'], (int) $course['validity_months'] === 0 ? 'Optional expiry' : $course['validity_months'] . ' month(s)',
                    ['badge' => $status, 'active' => $active]],
                'actions' => [
                    ...($canUpdate ? [$this->editor('Edit', "#training-course-$id", 'Edit ' . $course['code'])] : []),
                    ...($canArchive ? [$this->editor($active ? 'Archive' : 'Restore', "#training-course-state-$id")] : []),
                ],
            ];
        }
        return [
            'collection' => [
                'key' => 'training-courses', 'heading' => 'Courses', 'columns' => ['Code', 'Certificate validity', 'Status'],
                'rows' => $rows, 'meta' => RecordQuery::countLabel(count($rows), count($courses), 'course', 'courses'),
                'empty' => $courses === [] ? 'Add a course to start assigning training.' : 'No courses match these filters.',
            ],
            'searchForm' => $this->searchForm($filters, $path, 'Course name or code', self::COURSE_STATUSES),
            'courseEditors' => $canUpdate || $canArchive ? $editors : [],
        ];
    }

    public function assignments(array $assignments, string $path, array $filters, int $page, ?array $employee, bool $canManage, bool $selfService = false, ?int $actorId = null, array $reasons = []): array
    {
        $matrix = $employee === null;
        $employeeHistory = ! $matrix && ! $selfService;
        $selects = [];
        if ($matrix) {
            $branches = array_column($assignments, 'branch_name', 'branch_id');
            $courses = [];
            foreach ($assignments as $record) {
                $courses[$record['course_id']] ??= $record['course_code'] . ' · ' . $record['course_name'];
            }
            natcasesort($branches);
            natcasesort($courses);
            foreach ([
                'branch' => ['Branch', 'All branches', $branches],
                'course' => ['Course', 'All courses', $courses],
            ] as $name => [$label, $placeholder, $options]) {
                $value = $filters[$name] ?? '';
                $filters[$name] = isset($options[$value]) ? $value : '';
                $selects[$name] = compact('label', 'placeholder', 'options') + ['value' => $filters[$name]];
            }
        }
        $now = new DateTimeImmutable();
        $calendars = [];
        $matches = [];
        $alerts = ['Overdue' => 0, 'Expires soon' => 0, 'Expired' => 0];
        $available = 0;
        foreach ($assignments as $record) {
            $today = $calendars[$record['timezone']] ??= $now->setTimezone(new DateTimeZone($record['timezone']))->setTime(0, 0);
            $date = $today->format('Y-m-d');
            $overdue = in_array($record['status'], ['assigned', 'in_progress'], true) && $record['due_on'] < $date;
            $expiry = match (true) {
                $record['certificate_expires_on'] === null => '',
                $record['certificate_expires_on'] < $date => 'Expired',
                $record['certificate_expires_on'] <= $today->modify('+30 days')->format('Y-m-d') => 'Expires soon',
                default => 'Current',
            };
            $status = match ($record['status']) {
                'assigned' => 'Assigned', 'in_progress' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled',
            };
            $text = implode(' ', [$record['course_name'], $record['course_code'], $record['employee_name'] ?? '',
                $record['employee_number'] ?? '', $record['branch_name'] ?? '']);
            $matchesScope = ! $matrix
                || (($filters['branch'] === '' || $filters['branch'] === (string) $record['branch_id'])
                    && ($filters['course'] === '' || $filters['course'] === (string) $record['course_id']));
            $matchesSearch = $filters['q'] === '' || mb_stripos($text, $filters['q']) !== false;
            if ($employeeHistory || ($matchesScope && $matchesSearch)) {
                $alerts['Overdue'] += (int) $overdue;
                if (isset($alerts[$expiry])) {
                    ++$alerts[$expiry];
                }
            }
            if (! $matchesScope || ! $matchesSearch) {
                continue;
            }
            $available++;
            if ($filters['status'] !== '' && $filters['status'] !== $status && $filters['status'] !== $expiry
                && ! ($overdue && $filters['status'] === 'Overdue')) {
                continue;
            }
            $matches[] = $record + [
                'today' => $date, 'displayStatus' => $overdue ? 'Overdue · ' . strtolower($status) : $status,
                'expiryStatus' => $expiry, 'overdue' => $overdue,
            ];
        }

        $summary = [];
        $queueLinks = [];
        $baseFilters = array_filter(array_diff_key($filters, ['status' => true]), static fn (string $value): bool => $value !== '');
        if ($matrix || $selfService) {
            $queueLinks[] = ['label' => 'All assignments', 'count' => $available, 'active' => $filters['status'] === '',
                'url' => site_url(self::withQuery($path, $baseFilters))];
        }
        foreach (['Overdue' => 'danger', 'Expires soon' => 'warning', 'Expired' => 'danger'] as $status => $tone) {
            $item = [
                'label' => match ($status) { 'Overdue' => 'Overdue training', 'Expires soon' => 'Expiring certificates', default => 'Expired certificates' },
                'count' => $alerts[$status], 'tone' => $tone, 'selected' => $filters['status'] === $status,
                'url' => site_url(self::withQuery($path, ['status' => $status] + $baseFilters)),
            ];
            $summary[] = $item;
            if ($matrix || $selfService) {
                $queueLinks[] = $item + ['active' => $item['selected']];
            }
        }
        $editors = $rows = [];
        $page = min($page, max(1, (int) ceil(count($matches) / self::PAGE_SIZE)));
        $assignmentReturn = [];
        if ($matrix) {
            foreach ($filters as $key => $value) {
                $assignmentReturn['return_' . $key] = $value;
            }
        }
        foreach (array_slice($matches, ($page - 1) * self::PAGE_SIZE, self::PAGE_SIZE) as $record) {
            $id = (int) $record['id'];
            $assignmentReasons = $reasons[$id] ?? [];
            $record['changeReasons'] = array_filter([
                'Assignment reason' => $assignmentReasons['training.assigned'] ?? '',
                'Latest progress update reason' => $assignmentReasons['training.update'] ?? '',
                'Completion reason' => $assignmentReasons['training.complete'] ?? '',
            ], static fn (string $reason): bool => $reason !== '');
            $actions = [];
            if ($matrix) {
                $historyPath = dirname($path) . "/employees/{$record['employee_id']}/training";
                $actions[] = [
                    'label' => 'Training history', 'href' => site_url($historyPath),
                    'ariaLabel' => 'Training history for ' . $record['employee_name'], 'quiet' => true, 'compact' => true, 'icon' => 'clock',
                ];
                if ($actorId !== null && (int) $record['employee_user_id'] !== $actorId
                    && in_array($record['status'], ['assigned', 'in_progress'], true)) {
                    $actions[] = $this->editor('Update progress', "#training-manage-$id", icon: 'edit');
                    $actions[] = $this->editor('Record completion', "#training-complete-$id", icon: 'file');
                    $editors[] = $record + [
                        'editorType' => 'queue', 'savePath' => "$historyPath/$id",
                        'returnFields' => ['return_to' => 'assignments', 'return_page' => (string) $page] + $assignmentReturn,
                    ];
                }
            } else {
                $finished = in_array($record['status'], ['completed', 'cancelled'], true);
                if ($finished || $record['changeReasons'] !== []) {
                    $actions[] = $this->editor('View details', "#training-history-$id");
                    $evidenceUrl = $record['status'] === 'completed' && $record['has_evidence_pdf'] ? site_url("$path/$id/evidence") : '';
                    if ($employeeHistory && $evidenceUrl !== '') {
                        $actions[] = [
                            'label' => 'Evidence PDF', 'href' => $evidenceUrl, 'icon' => 'file', 'quiet' => true, 'compact' => true,
                            'ariaLabel' => 'Download evidence PDF for ' . $record['course_name'],
                        ];
                    }
                    $editors[] = $record + ['editorType' => 'history', 'evidenceUrl' => $evidenceUrl];
                }
                if (! $finished && $canManage) {
                    $actions[] = $this->editor('Record completion', "#training-complete-$id");
                    $actions[] = $this->editor('Manage', "#training-manage-$id");
                    $editors[] = $record + ['editorType' => 'manage', 'savePath' => "$path/$id"];
                }
            }
            $cells = $matrix ? [
                ['name' => $record['employee_name'], 'number' => $record['employee_number'] ?? ''],
                ['badge' => $record['branch_name']],
            ] : [];
            $statusCell = ['badge' => $record['displayStatus'], 'active' => $record['status'] === 'completed'];
            $expiryCell = '';
            $statusCell['tone'] = match (true) {
                $record['overdue'] => 'danger',
                $record['status'] === 'completed' => 'success',
                $record['status'] === 'in_progress' => 'warning',
                $record['status'] === 'assigned' => 'info',
                default => 'neutral',
            };
            if ($record['certificate_expires_on'] !== null) {
                $expiryCell = [
                    'date' => $record['certificate_expires_on'], 'statusLabel' => $record['expiryStatus'],
                    'statusTone' => match ($record['expiryStatus']) {
                        'Expired' => 'danger', 'Expires soon' => 'warning', default => 'success',
                    },
                ];
            }
            $rows[] = [
                'name' => $record['course_name'], 'subtitle' => $matrix || $employeeHistory ? $record['course_code'] : '',
                'cells' => [
                    ...$cells,
                    ['date' => $record['due_on']], $statusCell,
                    $record['completed_on'] === null ? '' : ['date' => $record['completed_on']],
                    $expiryCell,
                ],
                'actions' => $actions,
            ];
        }
        $count = count($matches);
        return [
            'collection' => [
                'key' => $matrix ? 'training-organization-assignments' : 'training-assignments',
                'heading' => $matrix ? 'Training assignments' : ($selfService ? 'My assignments and certificates' : 'Assignments and certificates'),
                'nameColumn' => 'Course',
                'columns' => [...($matrix ? ['Employee', 'Branch'] : []), 'Due date', 'Status', 'Completed on', 'Certificate expiry'],
                'rows' => $rows, 'meta' => RecordQuery::countLabel($count, count($assignments), 'assignment', 'assignments'),
                'empty' => $assignments === [] ? 'No training assignments yet.' : 'No assignments match these filters.',
                'readOnly' => array_filter(array_column($rows, 'actions')) === [],
                'responsiveRows' => true,
                'identityIcon' => 'file',
                'cellViews' => $matrix ? ['App\Modules\Training\Views\training_employee_cell'] : [],
                'cardView' => $matrix ? 'App\Modules\Training\Views\training_assignment_card' : null,
            ],
            'assignmentEditors' => $editors,
            'trainingSummary' => $summary,
            'queueLinks' => $queueLinks,
            'assignmentReturn' => $assignmentReturn,
            'searchForm' => $this->searchForm($filters, $path, $matrix ? 'Course, employee name or number' : 'Course name or code', self::STATUSES)
                + ['selects' => $selects, 'statusLabels' => ['Overdue' => 'Overdue training', 'Expires soon' => 'Expiring certificates', 'Expired' => 'Expired certificates']],
            'pager' => ['page' => $page, 'more' => $page * self::PAGE_SIZE < $count, 'filters' => array_filter($filters)],
        ];
    }

    public static function assignmentReturnPath(string $path, array $input): string
    {
        $filters = RecordQuery::filters($input['return_q'] ?? null, $input['return_status'] ?? null, self::STATUSES);
        foreach (['branch', 'course'] as $field) {
            $filters[$field] = (string) (RecordQuery::positiveId($input['return_' . $field] ?? null) ?? '');
        }
        $page = RecordQuery::positiveId($input['return_page'] ?? null);
        if ($page !== null && $page > 1) {
            $filters['page'] = (string) $page;
        }
        return self::withQuery($path, array_filter($filters, static fn (string $value): bool => $value !== ''));
    }

    private static function withQuery(string $path, array $filters): string
    {
        return $path . ($filters === [] ? '' : '?' . http_build_query($filters));
    }

    private function editor(string $label, string $href, ?string $ariaLabel = null, ?string $icon = null): array
    {
        return ['label' => $label, 'href' => $href, 'ariaLabel' => $ariaLabel, 'editor' => true, 'quiet' => true, 'compact' => true, 'icon' => $icon];
    }

    private function searchForm(array $filters, string $path, string $label, array $statuses): array
    {
        return $filters + [
            'path' => $path, 'resetUrl' => site_url($path), 'label' => $label, 'statuses' => $statuses,
            'activeCount' => count(array_filter($filters, static fn (string $value): bool => $value !== '')),
        ];
    }
}
