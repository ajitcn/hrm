<?php

namespace App\Modules\Payroll\Services;

use DateTimeImmutable;
use DomainException;
use JsonException;

final class PayrollGrossCalculator
{
    public const VERSION = 'calendar-days-half-up-2';
    public const SCHEDULED_DEDUCTION_VERSION = 'calendar-days-half-up-3';
    private const MAX_MINOR = 999999999999;

    public function calculate(array $people, array $attendance, DateTimeImmutable $month, string $currency): array
    {
        $denominator = (int) $month->format('t') * 2;
        $rows = [];
        $totals = ['fixed' => 0, 'variable' => 0, 'gross' => 0, 'reimbursements' => 0, 'deductions' => 0, 'beforeStatutory' => 0];
        $counts = ['calculated' => 0, 'excluded' => 0, 'blocked' => 0];
        foreach ($people as $key => $person) {
            $row = $this->employee($person, $attendance[$key] ?? null, $month, $denominator, $currency);
            $counts[$row['state']]++;
            if ($row['state'] === 'calculated') {
                foreach ($totals as $category => &$total) {
                    $total += $row['totals'][$category];
                }
                unset($total);
            }
            $rows[$key] = $row;
        }
        return compact('rows', 'denominator', 'totals', 'counts');
    }

    private function employee(array $person, ?array $attendance, DateTimeImmutable $month, int $denominator, string $currency): array
    {
        $row = ['name' => $person['name'], 'number' => $person['number'], 'branch' => $person['branch'],
            'branchId' => $person['branchId'], 'payableUnits' => null, 'lines' => [], 'totals' => []];
        if ($attendance === null || ! $this->validAttendance($attendance, $person['draft'], $month)) {
            return $row + ['state' => 'blocked', 'checks' => ['Attendance allocation needs reconciliation']];
        }
        $row['payableUnits'] = (int) $attendance['payable_units'];
        $excluded = $attendance['day_codes'] === null;
        $checks = [];
        $oneTime = ['variable' => [], 'reimbursement' => [], 'deduction' => []];
        foreach ($person['oneTime'] as $input) {
            if ($input['state'] !== 'approved') {
                $checks['open'] = 'One-time inputs await a final decision';
                continue;
            }
            if ($excluded) {
                $checks['excluded'] = 'Approved inputs exist for an excluded employee';
                continue;
            }
            if ($input['currency'] !== $currency || ! $this->validAmount($input['amount']) || $input['amount'] === 0
                || ! isset(PayrollInputs::CATEGORIES[$input['category']])) {
                $checks['input'] = 'One-time input amount, type or currency needs review';
                continue;
            }
            $kind = match (true) {
                PayrollInputs::isDeduction($input['category']) => 'deduction',
                $input['category'] === 'reimbursement' => 'reimbursement',
                default => 'variable',
            };
            $line = [
                'label' => PayrollInputs::CATEGORIES[$input['category']], 'kind' => $kind,
                'base' => $input['amount'], 'amount' => $input['amount'], 'reference' => $input['reference'],
                'sourceId' => $input['id'], 'sourceRevision' => $input['revision'],
            ];
            if ($input['category'] === 'advance_recovery') {
                if (! is_int($input['advanceId'] ?? null) || $input['advanceId'] < 1) {
                    $checks['advance'] = 'Advance recovery needs a linked payment record';
                    continue;
                }
                $line['advanceId'] = $input['advanceId'];
            }
            if (isset($input['adjustedRunId'])) {
                $line['adjustedRunId'] = $input['adjustedRunId'];
            }
            $oneTime[$kind][] = $line;
        }
        if ($excluded) {
            return $row + ['state' => $checks === [] ? 'excluded' : 'blocked', 'checks' => array_values($checks)];
        }
        $deductions = $oneTime['deduction'];
        foreach ($person['planDeductions'] ?? [] as $plan) {
            if ($plan['currency'] !== $currency || ! $this->validAmount($plan['amount']) || $plan['amount'] === 0) {
                $checks['plan'] = 'Approved deduction plan amount or currency needs review';
                continue;
            }
            $deductions[] = [
                'label' => 'Scheduled deduction', 'kind' => 'deduction', 'base' => $plan['amount'], 'amount' => $plan['amount'],
                'reference' => 'Deduction plan #' . $plan['id'], 'sourceType' => 'deduction_plan', 'sourceId' => $plan['id'],
            ];
        }

        $salary = $person['salary'];
        $components = $salary['profile']['components'] ?? [];
        if ($row['payableUnits'] > 0 && ! $this->validSalary($salary, $components, $currency)) {
            $checks['salary'] = 'Fixed salary structure or currency needs review';
        }
        if ($checks !== []) {
            return $row + ['state' => 'blocked', 'checks' => array_values($checks)];
        }
        $fixed = [];
        $basic = 0;
        if ($row['payableUnits'] > 0) {
            foreach (EmployeePayrollProfiles::COMPONENTS as $key => $label) {
                $base = $components[$key];
                // Prorate and round each component separately using integer minor units.
                $amount = intdiv($base * $row['payableUnits'] + intdiv($denominator, 2), $denominator);
                if ($key === 'basic') {
                    $basic = $amount;
                }
                $fixed[] = [
                    'label' => $label, 'kind' => 'fixed', 'base' => $base, 'amount' => $amount, 'reference' => $salary['month'],
                    'sourceId' => $salary['id'], 'sourceRevision' => $salary['profile']['id'],
                ];
            }
        }
        $fixedTotal = array_sum(array_column($fixed, 'amount'));
        $variableTotal = array_sum(array_column($oneTime['variable'], 'amount'));
        $gross = $fixedTotal + $variableTotal;
        $other = $salary['profile']['deductions']['other'] ?? null;
        if ($other && $other['value'] > 0) {
            $amount = SalaryDeductions::amount($other, $gross, $basic);
            $deductions[] = [
                'label' => $other['name'], 'kind' => 'deduction', 'amount' => $amount,
                'base' => match ($other['basis']) { 'basic' => $basic, 'gross' => $gross, default => $amount },
                'reference' => 'Monthly deduction · ' . SalaryDeductions::describe($other),
                'sourceType' => 'salary_deduction', 'sourceId' => $salary['profile']['id'],
            ];
        }
        $reimbursed = array_sum(array_column($oneTime['reimbursement'], 'amount'));
        $deducted = array_sum(array_column($deductions, 'amount'));
        $balance = $gross + $reimbursed - $deducted;
        $row['lines'] = [...$fixed, ...$oneTime['variable'], ...$oneTime['reimbursement'], ...$deductions];
        $row['totals'] = [
            'fixed' => $fixedTotal, 'variable' => $variableTotal, 'gross' => $gross,
            'reimbursements' => $reimbursed, 'deductions' => $deducted, 'beforeStatutory' => $balance,
        ];
        if ($balance < 0) {
            return $row + ['state' => 'blocked', 'checks' => ['Deductions result in a negative balance before statutory deductions']];
        }
        return $row + ['state' => 'calculated', 'checks' => []];
    }

    private function validAttendance(array $line, bool $pendingSetup, DateTimeImmutable $month): bool
    {
        if (! array_key_exists('day_codes', $line)) {
            return false;
        }
        try {
            $input = $line['day_codes'] === null
                ? ['mode' => 'exclude'] : ['mode' => 'include', 'days' => json_decode($line['day_codes'], true, flags: JSON_THROW_ON_ERROR)];
            $verified = (new PayrollAttendanceDays())->allocation($month, $pendingSetup, $input);
        } catch (DomainException | JsonException) {
            return false;
        }
        foreach (['eligible_units', 'leave_units', 'absence_units', 'payable_units'] as $field) {
            if ((string) $verified[$field] !== (string) ($line[$field] ?? '')) {
                return false;
            }
        }
        return true;
    }

    private function validSalary(?array $salary, array $components, string $currency): bool
    {
        if ($salary === null || $salary['id'] === null || $salary['currency'] !== $currency || ! $this->validAmount($salary['amount'])) {
            return false;
        }
        foreach (array_keys(EmployeePayrollProfiles::COMPONENTS) as $name) {
            if (! $this->validAmount($components[$name] ?? null)) {
                return false;
            }
        }
        return count($components) === count(EmployeePayrollProfiles::COMPONENTS) && array_sum($components) === $salary['amount'];
    }

    private function validAmount(mixed $amount): bool
    {
        return is_int($amount) && $amount >= 0 && $amount <= self::MAX_MINOR;
    }
}
