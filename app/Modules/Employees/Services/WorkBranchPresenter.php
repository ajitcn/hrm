<?php

namespace App\Modules\Employees\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;

final class WorkBranchPresenter
{
    public const STATUSES = ['Current', 'Scheduled', 'Ended', 'Revoked', 'Branch archived'];

    public function prepare(array $assignments, array $branches, string $path, string $today, array $filters, bool $canManage, array $reasons = []): array
    {
        $counts = array_fill_keys(self::STATUSES, 0);
        $groups = array_fill_keys(self::STATUSES, []);
        $editors = [];
        foreach ($assignments as $assignment) {
            // Attendance uses the home branch work date and treats the end date as inclusive.
            $status = match (true) {
                $assignment['revoked_at'] !== null => 'Revoked',
                $assignment['ends_on'] !== null && $assignment['ends_on'] < $today => 'Ended',
                ($branches[$assignment['branch_id']]['archived_at'] ?? null) !== null => 'Branch archived',
                $assignment['starts_on'] > $today => 'Scheduled',
                default => 'Current',
            };
            ++$counts[$status];
            if (! RecordQuery::applies($filters, $assignment['branch_name'], $status)) {
                continue;
            }

            $starts = $this->date($assignment['starts_on']);
            $ends = $assignment['ends_on'] === null ? 'Open-ended' : $this->date($assignment['ends_on']);
            $id = (int) $assignment['id'];
            $assignmentReasons = $reasons[$id] ?? [];
            $tone = match ($status) {
                'Current' => 'success',
                'Scheduled' => 'info',
                'Revoked', 'Branch archived' => 'warning',
                default => 'neutral',
            };
            $actions = [];
            if ($canManage && $assignment['revoked_at'] === null) {
                $editor = "revoke-branch-$id";
                $editors[] = [
                    'id' => $id, 'editor' => $editor, 'name' => $assignment['branch_name'],
                    'starts' => $starts['dateLabel'], 'ends' => is_array($ends) ? $ends['dateLabel'] : $ends,
                ];
                $actions[] = [
                    'label' => 'Revoke', 'icon' => 'key', 'href' => "#$editor", 'quiet' => true, 'editor' => true,
                    'ariaLabel' => 'Revoke assignment for ' . $assignment['branch_name'] . ' starting ' . $starts['dateLabel'],
                ];
            }
            $groups[$status][] = [
                'name' => $assignment['branch_name'],
                'cells' => [$starts, $ends, ['badge' => $status, 'tone' => $tone],
                    $assignmentReasons['employee_work_branch.assigned'] ?? '', $assignmentReasons['employee_work_branch.revoked'] ?? ''],
                'actions' => $actions,
            ];
        }

        $rows = array_merge(...array_values($groups));
        $summary = [];
        foreach (['Current' => 'Current assignments', 'Scheduled' => 'Scheduled assignments'] as $status => $label) {
            $summary[] = [
                'label' => $label, 'count' => $counts[$status], 'selected' => $filters['status'] === $status,
                'url' => site_url($path) . '?' . http_build_query(array_filter([
                    'status' => $status, 'q' => $filters['q'],
                ], static fn (string $value): bool => $value !== '')),
            ];
        }

        return compact('summary', 'editors') + [
            'collection' => [
                'key' => 'employee-work-branches', 'heading' => 'Additional branch assignments', 'nameColumn' => 'Branch',
                'columns' => ['From', 'Through', 'Status', 'Assignment reason', 'Revocation reason'], 'rows' => $rows, 'readOnly' => $editors === [],
                'meta' => RecordQuery::countLabel(count($rows), count($assignments), 'assignment', 'assignments'),
                'empty' => $assignments === [] ? 'This employee has no additional work branches.' : 'No branch assignments match these filters.',
                'responsiveRows' => true,
            ],
            'searchForm' => $filters + [
                'path' => $path, 'resetUrl' => site_url($path), 'label' => 'Branch name', 'statuses' => self::STATUSES,
                'activeCount' => (int) ($filters['q'] !== '') + (int) ($filters['status'] !== ''),
            ],
        ];
    }

    private function date(string $date): array
    {
        return ['date' => $date, 'dateLabel' => (new DateTimeImmutable($date))->format('d-m-Y')];
    }
}
