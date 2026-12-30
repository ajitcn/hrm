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
            if ($calculated) {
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
                ],
            ];
        }

        return [
            'balances' => $balances, 'balanceLabel' => $balance, 'runStatus' => $state,
            'counts' => ['Matching employees' => count($rows), $balance => EmployeePayrollProfilePresenter::money($total, $saved['currency'])],
            'collection' => [
                'key' => 'payroll-summary', 'heading' => "$state · " . $saved['currency'], 'nameColumn' => 'Employee',
                'columns' => ['Monthly salary', 'Payable days', 'Unpaid days', 'Gross', 'Reimbursements', 'Deductions', $balance],
                'readOnly' => true, 'rows' => $rows, 'empty' => 'No saved employee records match this filter.',
            ],
        ];
    }

    private static function days(int $units): string
    {
        return intdiv($units, 2) . ($units % 2 ? '.5' : '');
    }
}
