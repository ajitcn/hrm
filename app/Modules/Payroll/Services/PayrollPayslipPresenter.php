<?php

namespace App\Modules\Payroll\Services;

use DateTimeImmutable;

final class PayrollPayslipPresenter
{
    public function fromRun(array $run, array $snapshot, int $employee): array
    {
        $person = $snapshot['people'][$employee];
        $currency = $snapshot['currency'];
        $money = static fn (int $value): string => EmployeePayrollProfilePresenter::money($value, $currency);
        $lines = [];
        foreach ($person['lines'] as $line) {
            $label = match ($line['kind']) {
                'reimbursement' => 'Reimbursement', 'deduction' => 'Other deduction', default => 'Earnings',
            };
            $lines[] = ['label' => $line['label'], 'type' => $label, 'amount' => $money($line['amount'])];
        }
        foreach ($person['statutoryLines'] as $scheme => $amount) {
            $lines[] = [
                'label' => PayrollStatutoryPolicies::SCHEMES[$scheme], 'type' => 'Employee statutory deduction',
                'amount' => $money($amount['employee']),
            ];
            if (in_array($scheme, ['pf', 'esi'], true)) {
                $lines[] = [
                    'label' => PayrollStatutoryPolicies::SCHEMES[$scheme], 'type' => 'Employer contribution',
                    'amount' => $money($amount['employer']),
                ];
            }
        }
        return [
            'company' => $snapshot['companyName'], 'title' => 'Payslip · ' . (new DateTimeImmutable($snapshot['month']))->format('F Y'),
            'reference' => 'Run #' . $run['id'], 'published' => $run['published_at'] !== null,
            'facts' => [
                'Employee' => $person['name'], 'Employee number' => $person['number'] ?? '', 'Home branch' => $person['branch'],
                'Payable days' => PayrollAttendanceDays::label($person['payableUnits']) . ' / ' . PayrollAttendanceDays::label($snapshot['denominator']),
            ],
            'lines' => $lines, 'totals' => [
                'Gross earnings' => $money($person['money']['gross']), 'Reimbursements' => $money($person['money']['reimbursements']),
                'Other deductions' => $money($person['money']['deductions']), 'Employee statutory deductions' => $money($person['money']['statutory']),
                'Employer contributions' => $money($person['money']['employer']), 'Net pay' => $money($person['money']['net']),
            ],
        ];
    }
}
