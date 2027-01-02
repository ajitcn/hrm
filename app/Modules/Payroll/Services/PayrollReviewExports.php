<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use App\Modules\Reports\Services\ExcelReport;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class PayrollReviewExports
{
    public const TYPES = ['branch' => 'Branch totals', 'department' => 'Current department totals',
        'variation' => 'Monthly changes', 'decisions' => 'Run decision history'];

    public function __construct(private BaseConnection $db)
    {
    }

    public function render(array $scope, array $run, array $snapshot, string $type): string
    {
        $month = substr($snapshot['month'], 0, 7);
        if (! isset(self::TYPES[$type]) || $run['state'] !== 'locked') {
            throw new DomainException('Choose a locked run and an available report.');
        }
        $rows = [];
        if ($type === 'decisions') {
            $columns = ['Month', 'Run', 'Action', 'Account ID', 'Time (UTC)'];
            foreach (['prepared' => 'Prepared', 'decided' => 'Locked', 'settled' => 'Payment recorded', 'published' => 'Published'] as $key => $action) {
                if ($run[$key . '_at']) {
                    $rows[] = [$month, $run['id'], $action, $run[$key . '_by'], $run[$key . '_at']];
                }
            }
        } elseif ($type === 'variation') {
            $data = (new PayrollMonthlyComparison($this->db))->forRun($scope, (int) $run['id']);
            if (! $data || $data['blocked']) {
                throw new DomainException('A locked prior month in the same currency is needed for this comparison.');
            }
            $columns = ['Month', 'Employee number', 'Employee', 'Status', 'Currency', 'Previous net', 'Current net', 'Net change', 'Gross change', 'Deduction change'];
            foreach ($data['people'] as $person) {
                $amounts = $person['amounts'];
                $rows[] = [$month, $person['number'], $person['name'], $person['status'], $snapshot['currency'],
                    ...array_map(static fn (?int $value) => $value === null ? '' : EmployeePayrollProfilePresenter::decimal($value),
                        [$amounts['net']['previous'], $amounts['net']['current'], $amounts['net']['delta'],
                            $amounts['gross']['delta'], $amounts['deductions']['delta']])];
            }
        } else {
            // Older snapshots contain the home branch but no department assignment.
            $departments = $type === 'department' ? (new PayrollFinalEmployeeModel($this->db))->currentDepartments($scope) : [];
            $columns = ['Month', $type === 'branch' ? 'Recorded branch' : 'Current department at export', 'Employees', 'Currency',
                'Gross', 'Reimbursements', 'Other deductions', 'Statutory deductions', 'Net pay'];
            $groups = [];
            foreach ($snapshot['people'] as $id => $person) {
                $label = $type === 'branch' ? $person['branch'] : ($departments[$id] ?? 'Unassigned');
                $key = $type === 'branch' ? $person['branchId'] : $label;
                $groups[$key] ??= ['name' => $label, 'employees' => 0,
                    'money' => ['gross' => 0, 'reimbursements' => 0, 'deductions' => 0, 'statutory' => 0, 'net' => 0]];
                $groups[$key]['employees']++;
                foreach ($groups[$key]['money'] as $field => $total) {
                    $groups[$key]['money'][$field] += $person['money'][$field];
                }
            }
            foreach ($groups as $group) {
                $rows[] = [$month, $group['name'], $group['employees'], $snapshot['currency'],
                    ...array_values(array_map(EmployeePayrollProfilePresenter::decimal(...), $group['money']))];
            }
        }
        return (new ExcelReport())->render($columns, $rows, array_fill(0, count($columns), 28));
    }
}
