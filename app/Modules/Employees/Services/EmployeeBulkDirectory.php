<?php

namespace App\Modules\Employees\Services;

use App\Libraries\RecordQuery;

final class EmployeeBulkDirectory
{
    public static function filters(array $query): array
    {
        $page = filter_var($query['page'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) ?: 1;
        return array_filter([
            'q' => RecordQuery::search($query['q'] ?? null),
            'branch' => RecordQuery::positiveId($query['branch'] ?? null),
            'page' => $page > 1 ? $page : null,
        ], static fn ($value): bool => $value !== null && $value !== '');
    }

    public static function path(string $base, array $filters): string
    {
        return $base . ($filters === [] ? '' : '?' . http_build_query($filters));
    }

    public function options(array $scope, array $permissions, ?array $allowedBranches, ?array $employee = null): array
    {
        $read = new \App\Modules\Organizations\Models\OrganizationReadModel();
        $items = [];
        foreach ($read->catalog($scope) as $item) {
            $items[$item['kind']][] = $item;
        }
        $items['shift'] = $read->shiftOptions($scope);
        $items['manager'] = (new \App\Modules\Employees\Models\EmployeeModel())->activeReportingRoster($scope, $allowedBranches);
        if (array_diff(['branches', 'users'], $permissions) === []) {
            $items['branch'] = array_filter($read->branches($scope), static fn ($branch) =>
                $branch['archived_at'] === null && ($allowedBranches === null || in_array((int) $branch['id'], $allowedBranches, true)));
        }
        $labels = ['shift' => 'Schedule a shift change', 'branch' => 'Transfer home branch today',
            'weekly_off' => 'Schedule weekly off', 'department' => 'Change department',
            'designation' => 'Change designation', 'manager' => 'Change reporting manager'];
        $targets = $operations = [];
        foreach ($labels as $kind => $label) {
            foreach ($items[$kind] ?? [] as $item) {
                $id = (int) $item['id'];
                if ($employee && (($kind === 'manager' && $id === (int) $employee['id'])
                    || (! in_array($kind, EmployeeBulkActions::DATED, true) && $id === (int) $employee[$kind . '_id']))) {
                    continue;
                }
                $operations[$kind] = $label;
                $targets[$kind][$id] = $item['name'] . ($kind === 'manager' ? ' · ' . $item['branch'] : '');
            }
        }
        $captions = EmployeeBulkActions::JOB + ['branch' => 'Destination branch', 'shift' => 'New shift', 'weekly_off' => 'Weekly off'];
        return compact('operations', 'targets', 'captions');
    }

    public function selection(array $employees, array $branches, ?array $draft, bool $selectable): array
    {
        $selected = array_fill_keys($draft['ids'] ?? [], true);
        $rows = array_map(static fn (array $employee): array => [
            'id' => (int) $employee['id'], 'name' => $employee['name'], 'subtitle' => $employee['number'] ?? '',
            'selected' => isset($selected[$employee['id']]), 'selectable' => $selectable,
            'cells' => [
                ['badge' => $branches[$employee['branch_id']]['name'] ?? 'Unassigned'],
                $employee['designation'] ?? 'Unassigned',
            ],
        ], $employees);
        return [
            'key' => 'employee-bulk-selection', 'heading' => 'Select employees', 'nameColumn' => 'Employee',
            'columns' => ['Home branch', 'Designation'], 'rows' => $rows,
            'identityView' => 'App\Modules\Employees\Views\bulk_employee_identity',
            'cardView' => 'App\Modules\Employees\Views\bulk_employee_card',
            'meta' => count($rows) . ' on this page', 'empty' => 'No active employees match these filters.',
            'responsiveRows' => true, 'readOnly' => true,
        ];
    }

    public function review(array $preview): array
    {
        $kind = $preview['operation'];
        $label = strtolower((EmployeeBulkActions::JOB + ['weekly_off' => 'Weekly off'])[$kind] ?? $kind);
        $rows = array_map(static fn (array $row): array => [
            'name' => $row['name'], 'cells' => [
                $row['from'], ['badge' => $row['to'], 'tone' => 'info'], ['date' => $row['date']],
            ],
        ], $preview['display']);
        $count = count($rows);
        return [
            'key' => 'employee-bulk-review', 'heading' => $kind === 'branch' ? 'Review branch transfers' : "Review $label changes",
            'nameColumn' => 'Employee',
            'columns' => ["Current $label", $kind === 'branch' ? 'Destination branch' : "New $label", 'Effective date'],
            'rows' => $rows, 'meta' => $count . ($count === 1 ? ' employee' : ' employees'),
            'responsiveRows' => true, 'readOnly' => true, 'empty' => 'No changes to review.',
        ];
    }
}
