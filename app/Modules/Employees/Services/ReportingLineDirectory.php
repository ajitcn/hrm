<?php

namespace App\Modules\Employees\Services;

use App\Libraries\RecordQuery;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeNumberModel;
use CodeIgniter\Database\BaseConnection;

final class ReportingLineDirectory
{
    private const STATUS_LABELS = ['assigned' => 'Assigned', 'unassigned' => 'Unassigned'];

    public function __construct(private BaseConnection $db)
    {
    }

    public function prepare(array $scope, array $query, array $permissions, ?array $branches = null): array
    {
        $employees = new EmployeeModel($this->db);
        $roster = array_column($employees->activeReportingRoster($scope, $branches), null, 'id');
        $numbers = (new EmployeeNumberModel($this->db))->forOrganization($scope);
        $employeeNumbers = array_column(array_filter($numbers, static fn (array $number): bool => $number['employee_id'] !== null), 'number', 'employee_id');

        $reports = $managerIds = [];
        foreach ($roster as $id => $employee) {
            $managerId = (int) ($employee['manager_id'] ?? 0);
            $managerIds[$id] = isset($roster[$managerId]) && $managerId !== $id ? $managerId : 0;
            $reports[$managerIds[$id]][] = $id;
        }
        $branches = array_column($roster, 'branch', 'branch_id');
        natcasesort($branches);
        $filters = RecordQuery::filters($query['q'] ?? null, $query['status'] ?? null, array_keys(self::STATUS_LABELS));
        $branch = RecordQuery::positiveId($query['branch'] ?? null);
        $manager = RecordQuery::positiveId($query['manager'] ?? null);
        // Keep a selected manager available when their last direct report is reassigned.
        $managerKeys = $manager === null ? $reports : $reports + [$manager => []];
        $managers = array_column(array_intersect_key($roster, $managerKeys), 'name', 'id');
        $filters['branch'] = isset($branches[$branch]) ? (string) $branch : '';
        $filters['manager'] = isset($managers[$manager]) ? (string) $manager : '';
        $activeFilterCount = count(array_filter($filters, static fn (string $value): bool => $value !== ''));

        $base = 'organization/' . $scope['company_id'] . '/employees';
        $path = "$base/reporting-lines";
        $rows = $editors = [];
        $reportingLine = AdminAccess::canUpdateEmployees($permissions) ? new ReportingLine($employees->reportingAssignments($scope)) : null;
        $candidateLabels = [];
        if ($reportingLine !== null) {
            foreach ($roster as $id => $employee) {
                $number = $employeeNumbers[$id] ?? '';
                $candidateLabels[$id] = $employee['name'] . ($number === '' ? '' : ' · ' . $number) . ' · ' . $employee['branch'];
            }
        }
        $counts = ['assigned' => 0, 'unassigned' => 0];
        foreach ($this->orderedIds($roster, $reports) as $id) {
            $employee = $roster[$id];
            $number = $employeeNumbers[$id] ?? '';
            $managerId = $managerIds[$id];
            $managerName = $roster[$managerId]['name'] ?? '';
            $status = $managerId === 0 ? 'unassigned' : 'assigned';
            if (($filters['branch'] !== '' && (int) $filters['branch'] !== (int) $employee['branch_id'])
                || ($filters['manager'] !== '' && (int) $filters['manager'] !== $managerId)
                || ($filters['q'] !== '' && mb_stripos($employee['name'] . ' ' . $number . ' ' . $managerName, $filters['q']) === false)) {
                continue;
            }
            $counts[$status]++;
            if ($filters['status'] !== '' && $filters['status'] !== $status) {
                continue;
            }

            $reportsTo = $managerName !== '' ? $managerName : [
                'badge' => $employee['manager_id'] === null ? 'Unassigned' : 'Manager unavailable', 'tone' => 'neutral',
            ];
            $designation = $employee['designation'] ?? 'Unassigned';
            $directReports = count($reports[$id] ?? []);
            $profileUrl = site_url("$base/$id/employment");
            $actions = [['label' => 'Employment history', 'href' => $profileUrl, 'icon' => 'clock', 'compact' => true, 'quiet' => true]];
            if ($reportingLine !== null) {
                $editorFields = [
                    'name' => $employee['name'], 'currentManager' => $managerName !== '' ? $managerName : $reportsTo['badge'],
                    'formPath' => "$path/$id/manager", 'fields' => ['expected_manager_id' => (string) (int) $employee['manager_id']] + $filters,
                ];
                $options = array_intersect_key($candidateLabels, $reportingLine->managerOptions((int) $id));
                if ($options !== []) {
                    $editorId = "reporting-manager-$id";
                    $label = $employee['manager_id'] === null ? 'Assign reporting manager' : 'Change reporting manager';
                    $actions[] = ['label' => $label, 'href' => '#' . $editorId, 'icon' => 'people', 'editor' => true];
                    $editors[] = compact('editorId', 'label', 'options', 'managerId') + $editorFields;
                }
                if ($employee['manager_id'] !== null) {
                    $editorId = "remove-reporting-manager-$id";
                    $label = 'Remove reporting manager';
                    $actions[] = ['label' => $label, 'href' => '#' . $editorId, 'icon' => 'exit', 'editor' => true, 'tone' => 'danger'];
                    $editors[] = compact('editorId', 'label') + ['remove' => true, 'fields' => ['operation' => 'remove'] + $editorFields['fields']] + $editorFields;
                }
                $actions[] = ['label' => 'Edit employee', 'href' => site_url("$base/$id") . "#employee-$id-edit", 'icon' => 'edit'];
            }
            $rows[] = [
                'name' => $employee['name'], 'subtitle' => $number, 'profileUrl' => $profileUrl,
                'cells' => [$reportsTo, $designation, $employee['branch'], (string) $directReports],
                'card' => compact('reportsTo', 'designation', 'directReports') + ['branch' => $employee['branch']],
                'actions' => $actions,
            ];
        }

        $links = [];
        $linkFilters = array_filter(array_diff_key($filters, ['status' => '']), static fn (string $value): bool => $value !== '');
        foreach (['' => 'All employees'] + self::STATUS_LABELS as $value => $label) {
            $params = $value === '' ? $linkFilters : $linkFilters + ['status' => $value];
            $links[] = ['label' => $label, 'count' => $counts[$value] ?? array_sum($counts), 'active' => $filters['status'] === $value,
                'url' => site_url($path) . ($params === [] ? '' : '?' . http_build_query($params))];
        }
        $collection = [
            'key' => 'reporting-lines', 'heading' => 'Reporting hierarchy', 'nameColumn' => 'Employee',
            'columns' => ['Reports to', 'Designation', 'Branch', 'Direct reports'],
            'identityView' => 'App\Modules\Employees\Views\reporting_line_identity',
            'cardView' => 'App\Modules\Employees\Views\reporting_line_card', 'responsiveRows' => true,
            'rows' => $rows, 'meta' => RecordQuery::countLabel(count($rows), count($roster), 'employee', 'employees'),
            'empty' => $roster === [] ? 'No active employees to show.' : 'No reporting lines match these filters.',
        ];

        return compact('path', 'branches', 'managers', 'filters', 'activeFilterCount', 'links', 'collection', 'editors');
    }

    public static function returnPath(int $companyId, array $input): string
    {
        $filters = array_filter(RecordQuery::filters($input['q'] ?? null, $input['status'] ?? null, array_keys(self::STATUS_LABELS)) + [
            'branch' => RecordQuery::positiveId($input['branch'] ?? null),
            'manager' => RecordQuery::positiveId($input['manager'] ?? null),
        ], static fn (mixed $value): bool => $value !== '' && $value !== null);

        return "organization/$companyId/employees/reporting-lines" . ($filters === [] ? '' : '?' . http_build_query($filters));
    }

    private function orderedIds(array $roster, array $reports): array
    {
        // Visit each employee once, including employees in an imported or malformed hierarchy.
        $visited = [];
        foreach ([...($reports[0] ?? []), ...array_keys($roster)] as $root) {
            $stack = [$root];
            while ($stack !== []) {
                $id = array_pop($stack);
                if (isset($visited[$id])) {
                    continue;
                }
                $visited[$id] = true;
                foreach (array_reverse($reports[$id] ?? []) as $report) {
                    $stack[] = $report;
                }
            }
        }
        return array_keys($visited);
    }
}
