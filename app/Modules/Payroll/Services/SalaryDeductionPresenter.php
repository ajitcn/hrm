<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

final class SalaryDeductionPresenter
{
    public static function editor(
        array $values,
        ?int $branch = null,
        array $defaults = [],
        string $referenceMonth = '',
    ): array {
        $rows = [];
        foreach (SalaryDeductions::LABELS as $key => $label) {
            $rule = $values['deductions'][$key] ?? null;
            if ($key === 'pt') {
                $rule = self::pt($values, $branch);
            }
            $scheme = explode('_', $key)[0];
            $default = $key === 'pt' ? self::pt($defaults) : ($defaults['deductions'][$key] ?? null);
            $rows[$key] = [
                'defaultLabel' => $default ? SalaryDeductions::describe($default) : 'Not set',
                'label' => $label, 'basis' => $rule['basis'] ?? 'fixed',
                'value' => $rule ? EmployeePayrollProfilePresenter::decimal($rule['value']) : '',
                'name' => $rule['name'] ?? '',
                'coverage' => $branch !== null && isset(EmployeePayrollProfiles::APPLICABILITY[$scheme]) ? $scheme : '',
                'methodName' => $key === 'pt' ? 'pt_basis' : "deductions[$key][basis]",
                'valueName' => $key === 'pt' ? 'pt_amount' : "deductions[$key][value]",
            ];
        }
        return [
            'rows' => $rows, 'bases' => SalaryDeductions::BASES,
            'organization' => $branch === null, 'referenceMonth' => $referenceMonth,
        ];
    }

    public static function pt(array $values, ?int $branch = null): ?array
    {
        if ($branch !== null && ($values['pt_branch'] ?? null) !== $branch) {
            return null;
        }
        return isset($values['pt_minor']) ? ['basis' => 'fixed', 'value' => $values['pt_minor']]
            : ($values['deductions']['pt'] ?? null);
    }

    public static function summary(
        array $profile,
        array $defaults,
        int $branch,
        ?array $editor,
        ?array $pt,
        array $plans,
        array $coverage,
    ): array
    {
        $settings = PayrollApplicability::values($profile);
        $rules = SalaryDeductions::resolve($settings, $defaults, $branch);
        $gross = (int) $profile['monthly_minor'];
        $basic = json_decode($profile['components'], true, flags: JSON_THROW_ON_ERROR)['basic'];
        $total = $pt['minor'] ?? 0;
        $missing = ($pt !== null && ! isset($pt['minor'])) || $settings['pt'] === '';
        $excluded = [];
        foreach (['pf', 'esi', 'tds'] as $scheme) {
            if (($coverage["$scheme:company"]['coverage'] ?? '') === 'not_applicable') {
                unset($rules[$scheme], $rules[$scheme . '_employer']);
                $excluded[$scheme] = true;
            }
        }
        $rows = [];
        foreach (SalaryDeductions::LABELS as $key => $label) {
            if ($key === 'pt' || (str_ends_with($key, '_employer') && ! isset($rules[$key]))) {
                continue;
            }
            $rule = $rules[$key] ?? null;
            $amount = $rule ? SalaryDeductions::amount($rule, $gross, $basic) : null;
            $employer = str_ends_with($key, '_employer');
            if (! $employer) {
                $total += $amount ?? 0;
                $missing = $missing || ($amount === null && $key !== 'other' && ($settings[$key] ?? '') !== 'no'
                    && ! ($key === 'tds' && isset($excluded[$key])));
            }
            $source = isset($settings['deductions'][$key]) ? 'Employee override' : 'Organization default';
            $status = isset($excluded[$key]) ? 'Excluded by policy' : match ($settings[$key] ?? 'yes') {
                'no' => 'Does not apply', '' => 'Review coverage',
                default => $key === 'other' ? 'Not set' : 'Enter during review',
            };
            $rows[] = [
                'amount' => $amount === null ? null : EmployeePayrollProfilePresenter::money($amount, 'INR'),
                'employer' => $employer,
                'label' => $rule['name'] ?? $label, 'value' => $rule ? SalaryDeductions::describe($rule) : $status,
                'source' => $rule ? $source : '', 'override' => $rule && isset($settings['deductions'][$key]),
            ];
        }
        foreach ($plans as $plan) {
            if ($plan['currency'] !== 'INR') {
                $missing = true;
                continue;
            }
            $total += (int) $plan['amount_minor'];
            $rows[] = [
                'amount' => EmployeePayrollProfilePresenter::money((int) $plan['amount_minor'], 'INR'),
                'label' => 'Deduction plan #' . $plan['id'], 'value' => 'Approved installment',
                'source' => '', 'override' => false, 'employer' => false,
            ];
        }
        return [
            'total' => EmployeePayrollProfilePresenter::money($total, 'INR'),
            'net' => $gross < $total ? 'Deductions exceed pay' : EmployeePayrollProfilePresenter::money($gross - $total, 'INR'),
            'missing' => $missing,
            'rows' => $rows,
            'action' => isset($editor['path']) ? [
                'label' => 'Edit deductions', 'icon' => 'edit', 'href' => '#' . $editor['id'], 'editor' => true,
            ] : null,
        ];
    }
}
