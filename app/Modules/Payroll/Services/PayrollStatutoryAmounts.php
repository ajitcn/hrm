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
        $flags = $draft['people'][$key]['salary']['profile']['applicability'] ?? [];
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
            $schemes[$scheme] = [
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
            if (($automatic[$key]['use'] ?? null) === '1') {
                $rule = $scheme['policy']['formula'] ?? null;
                if (! $scheme['employee'] || $rule === null) {
                    throw new DomainException('This employee and policy do not support automatic calculation for ' . $scheme['label'] . '.');
                }
                $computed = (new PayrollStatutoryFormula())->calculate($key, $rule, $automatic[$key], $gross, $month);
                $lines[$key] = $line + [
                    'employee' => $computed['employee'], 'employer' => $computed['employer'],
                    'calculation' => array_diff_key($computed, ['employee' => true, 'employer' => true]),
                ];
                continue;
            }
            foreach (['employee', 'employer'] as $side) {
                $raw = $input[$key][$side] ?? null;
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
