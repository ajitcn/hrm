<?php

namespace App\Modules\Payroll\Services;

use DomainException;

final class PayrollStatutoryAmounts
{
    private const CONTRIBUTIONS = ['pf', 'esi'];

    public function requirements(array $draft, array $calculation, int $employee): array
    {
        $key = "employee:$employee";
        $row = $calculation['rows'][$key] ?? [];
        $profile = $draft['people'][$key]['salary']['profile'] ?? [];
        $flags = $profile['applicability'] ?? [];
        $rules = $profile['deductions'] ?? [];
        $gross = $row['totals']['gross'] ?? 0;
        $basic = 0;
        foreach ($row['lines'] ?? [] as $line) {
            if ($line['kind'] === 'fixed' && $line['label'] === EmployeePayrollProfiles::COMPONENTS['basic']) {
                $basic = $line['amount'];
                break;
            }
        }
        $schemes = [];
        foreach (PayrollStatutoryPolicies::SCHEMES as $scheme => $label) {
            $scope = $scheme === 'pt' ? ($row['branchId'] ?? 0) : 'company';
            $policy = $calculation['statutory']["$scheme:$scope"] ?? null;
            $flag = $flags[$scheme] ?? '';
            $problem = match (true) {
                $policy === null => 'Missing approved policy',
                $scheme === 'tds' => null,
                $flag === '' => 'Employee applicability needs a decision',
                $flag === 'yes' && $policy['coverage'] === 'not_applicable' => 'Employee applicability conflicts with the policy',
                default => null,
            };
            $enabled = $problem === null && $policy['coverage'] === 'configured' && ($scheme === 'tds' || $flag === 'yes');
            $computed = null;
            if ($enabled && $scheme === 'pt' && ($policy['formula']['automatic'] ?? false)) {
                try {
                    $computed = (new PayrollStatutoryFormula())->calculate(
                        'pt', $policy['formula'], ['pt_group' => $draft['people'][$key]['ptGroup'] ?? null],
                        $row['totals']['gross'] ?? -1, $calculation['month'],
                    );
                } catch (DomainException $error) {
                    $problem = $error->getMessage();
                }
            }
            $manual = $enabled && $problem === null && $computed === null;
            $schemes[$scheme] = [
                'suggested' => $manual && isset($rules[$scheme])
                    ? SalaryDeductions::amount($rules[$scheme], $gross, $basic)
                    : ($manual && $scheme === 'pt' ? ($profile['ptMinor'] ?? null) : null),
                'employerSuggested' => $manual && isset($rules[$scheme . '_employer'])
                    ? SalaryDeductions::amount($rules[$scheme . '_employer'], $gross, $basic) : null,
                'computed' => $computed,
                'label' => $label, 'policy' => $policy, 'problem' => $problem, 'employee' => $enabled,
                'employer' => $enabled && in_array($scheme, self::CONTRIBUTIONS, true),
            ];
        }
        return $schemes;
    }

    public function ready(array $schemes): bool
    {
        return array_filter($schemes, static fn (array $scheme): bool => $scheme['problem'] !== null) === [];
    }

    public function amounts(array $schemes, array $input, int $balance, array $automatic = [], int $gross = 0, string $month = ''): array
    {
        if (! $this->ready($schemes)) {
            throw new DomainException('Resolve missing policies and employee applicability in a fresh payroll draft first.');
        }
        $lines = [];
        foreach ($schemes as $key => $scheme) {
            $line = ['policyId' => $scheme['policy']['id']];
            // Always use the captured policy and payroll gross for automatic PT, never posted amounts.
            $computed = $scheme['computed'] ?? null;
            if ($computed === null && ($automatic[$key]['use'] ?? null) === '1') {
                $rule = $scheme['policy']['formula'] ?? null;
                if (! $scheme['employee'] || $rule === null) {
                    throw new DomainException('This employee and policy do not support automatic calculation for ' . $scheme['label'] . '.');
                }
                $computed = (new PayrollStatutoryFormula())->calculate($key, $rule, $automatic[$key], $gross, $month);
            }
            if ($computed !== null) {
                $lines[$key] = $line + [
                    'employee' => $computed['employee'], 'employer' => $computed['employer'],
                    'calculation' => array_diff_key($computed, ['employee' => true, 'employer' => true]),
                ];
                continue;
            }
            foreach (['employee', 'employer'] as $side) {
                $raw = $input[$key][$side] ?? null;
                $suggestion = $scheme[$side === 'employee' ? 'suggested' : 'employerSuggested'] ?? null;
                if ($raw === null && $suggestion !== null) {
                    $raw = EmployeePayrollProfilePresenter::decimal($suggestion);
                }
                $amount = $scheme[$side] || $raw !== null ? $this->minor($raw) : 0;
                if (! $scheme[$side] && $amount !== 0) {
                    throw new DomainException('Enter zero for a contribution that is outside the captured applicability.');
                }
                $line[$side] = $amount;
            }
            $lines[$key] = $line;
        }
        if (array_sum(array_column($lines, 'employee')) > $balance) {
            throw new DomainException('Employee deductions would make the draft balance negative.');
        }
        return $lines;
    }

    public function lines(array $entry): array
    {
        return json_decode($entry['amounts'], true, flags: JSON_THROW_ON_ERROR);
    }

    public function totals(array $entry, int $before): array
    {
        $lines = $this->lines($entry);
        $employee = array_sum(array_column($lines, 'employee'));
        return ['employee' => $employee, 'employer' => array_sum(array_column($lines, 'employer')), 'balance' => $before - $employee];
    }

    private function minor(mixed $raw): int
    {
        if (! is_string($raw) || ! preg_match('/\A(\d{1,9})(?:\.(\d{1,2}))?\z/', trim($raw), $parts)) {
            throw new DomainException('Enter each applicable amount as zero or a positive amount with up to two decimal places.');
        }
        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }
}
