<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\PayrollAttendanceEventModel;
use App\Modules\Payroll\Models\PayrollDraftCalculationModel;
use App\Modules\Payroll\Models\PayrollDraftRunModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class PayrollPaySummary
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function report(array $scope, string $month, array $progress, ?int $branch, string $search): array
    {
        $draft = $progress['draft'];
        $calculation = (int) $progress['calculation'];
        $record = (new PayrollDraftCalculationModel($this->db))->record($scope, $draft, $calculation);
        $source = (new PayrollDraftRunModel($this->db))->record($scope, $draft);
        if (! $record || ! $source || $source['month_start'] !== $month) {
            throw new DomainException('The selected payroll calculation is unavailable.');
        }
        $saved = (new PayrollDraftCalculations($this->db))->read($record);
        $inputs = (new PayrollDraftRuns($this->db))->read($source);
        $event = (new PayrollAttendanceEventModel($this->db))->lockById($scope, $saved['attendanceId']);
        $lock = json_decode($event['payload'] ?? 'null', true, flags: JSON_THROW_ON_ERROR);
        if ($saved['month'] !== $month || $saved['draftHash'] !== $source['source_hash']
            || ($lock['month'] ?? null) !== $month || ($lock['draft_id'] ?? null) !== $saved['attendanceDraftId']) {
            throw new DomainException('The saved attendance and salary sources could not be verified.');
        }

        $final = null;
        $state = 'Saved calculation';
        if ($progress['final']) {
            $run = (new PayrollFinalRunModel($this->db))->active($scope, $month);
            if (! $run || (int) $run['id'] !== (int) $progress['final']['id'] || $run['state'] !== $progress['final']['state']) {
                throw new DomainException('The payroll run changed. Reload the month.');
            }
            $final = (new PayrollRunSnapshot($this->db))->read($run);
            if ($final['calculationHash'] !== $record['source_hash']) {
                throw new DomainException('The final payroll calculation could not be verified.');
            }
            $state = PayrollFinalRuns::STATES[$run['state']];
        }

        $rows = [];
        $balances = [];
        $total = 0;
        $gross = $deducted = $reimbursed = 0;
        $warnings = [];
        $branches = [];
        $balance = $final === null ? 'Before statutory' : 'Net pay';
        $format = static fn (int $amount): string => EmployeePayrollProfilePresenter::decimal($amount);
        foreach ($saved['rows'] as $key => $row) {
            if (($branch !== null && (int) $row['branchId'] !== $branch)
                || mb_stripos($row['name'] . ' ' . $row['number'], $search) === false) {
                continue;
            }
            $employee = $inputs['people'][$key];
            $line = $lock['lines'][$key] ?? null;
            if ($line === null || (int) $line['payable_units'] !== $row['payableUnits']) {
                throw new DomainException('The saved payable days could not be verified.');
            }
            $calculated = $row['state'] === 'calculated';
            $money = $row['totals'];
            if ($calculated && $final !== null) {
                $money = $final['people'][$employee['id']]['money'] ?? throw new DomainException('Missing final employee amount.');
            }
            $amount = $calculated ? ($final ? $money['net'] : $money['beforeStatutory']) : null;
            $total += $amount ?? 0;
            $branchId = (int) $row['branchId'];
            $branches[$branchId] ??= [
                'name' => $row['branch'], 'employees' => 0, 'checks' => 0,
                'amounts' => ['Gross' => 0, 'Reimbursements' => 0, 'Deductions' => 0, $balance => 0],
                'href' => site_url('organization/' . (int) $scope['company_id'] . '/payroll/preparation')
                    . '?' . http_build_query(['month' => substr($month, 0, 7), 'view' => 'summary', 'branch' => $branchId]),
            ];
            $branches[$branchId]['employees']++;
            if (! $calculated || $amount <= 0) {
                $branches[$branchId]['checks']++;
                $warnings[] = $row['name'] . ' · ' . $row['branch'] . ' · '
                    . (! $calculated ? 'Not calculated' : ($amount < 0 ? 'Negative balance' : 'Zero balance'));
            }
            if ($calculated) {
                // Aggregate the saved amounts only. Never substitute current salary estimates.
                $gross += $money['gross'];
                $reimbursed += $money['reimbursements'];
                $deducted += $money['deductions'] + ($money['statutory'] ?? 0);
                $branches[$branchId]['amounts']['Gross'] += $money['gross'];
                $branches[$branchId]['amounts']['Reimbursements'] += $money['reimbursements'];
                $branches[$branchId]['amounts']['Deductions'] += $money['deductions'] + ($money['statutory'] ?? 0);
                $branches[$branchId]['amounts'][$balance] += $amount;
                $balances[$key] = [
                    'branch' => (int) $row['branchId'],
                    'gross' => $format($money['gross']),
                    'days' => self::days($row['payableUnits']),
                    'reimbursements' => $format($money['reimbursements']),
                    'deductions' => $format($money['deductions'] + ($money['statutory'] ?? 0)),
                    'balance' => $format($amount),
                ];
            }
            $salary = $employee['salary'];
            $rows[] = [
                'name' => $row['name'],
                'subtitle' => implode(' · ', array_filter([$row['number'], $row['branch']])),
                'cells' => [
                    $salary ? EmployeePayrollProfilePresenter::money($salary['amount'], $salary['currency']) : null,
                    $calculated ? self::days($row['payableUnits']) : null,
                    $calculated ? self::days((int) $line['leave_units'] + (int) $line['absence_units']) : null,
                    $calculated ? $format($money['gross']) : null,
                    $calculated ? $format($money['reimbursements']) : null,
                    $calculated ? $format($money['deductions'] + ($money['statutory'] ?? 0)) : null,
                    $calculated ? $format($amount) : ['badge' => ucfirst($row['state']), 'tone' => 'warning'],
                    $calculated ? self::days((int) $line['leave_units']) : null,
                    $calculated ? self::days((int) $line['absence_units']) : null,
                ],
            ];
        }

        foreach ($branches as $id => $item) {
            $branches[$id]['amounts'] = array_map(EmployeePayrollProfilePresenter::decimal(...), $item['amounts']);
        }
        return [
            'branches' => $branches, 'currency' => $saved['currency'],
            'warnings' => $warnings,
            'totals' => array_map(static fn (int $value) => EmployeePayrollProfilePresenter::money($value, $saved['currency']),
                ['Gross' => $gross, 'Reimbursements' => $reimbursed, 'Deductions' => $deducted, $balance => $total]),
            'balances' => $balances, 'balanceLabel' => $balance, 'runStatus' => $state,
            'counts' => ['Matching employees' => count($rows), $balance => EmployeePayrollProfilePresenter::money($total, $saved['currency'])],
            'collection' => [
                'key' => 'payroll-summary', 'heading' => "$state · " . $saved['currency'], 'nameColumn' => 'Employee',
                'columns' => ['Monthly salary', 'Payable days', 'Unpaid days', 'Gross', 'Reimbursements', 'Deductions', $balance, 'Unpaid leave', 'Unpaid absence'],
                'readOnly' => true, 'rows' => $rows, 'empty' => 'No saved employee records match this filter.',
            ],
        ];
    }

    private static function days(int $units): string
    {
        return intdiv($units, 2) . ($units % 2 ? '.5' : '');
    }
}
