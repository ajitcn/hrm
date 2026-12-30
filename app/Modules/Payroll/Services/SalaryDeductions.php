<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use DomainException;

/** Rules live in the effective-dated applicability record and are frozen with each salary snapshot. */
final class SalaryDeductions
{
    public const LABELS = [
        'pf' => 'EPF', 'esi' => 'ESI', 'pt' => 'Professional tax', 'tds' => 'TDS',
        'other' => 'Other deduction', 'pf_employer' => 'Employer PF', 'esi_employer' => 'Employer ESI',
    ];

    public const BASES = ['fixed' => 'Fixed INR', 'basic' => '% of earned basic', 'gross' => '% of gross'];

    public static function parse(array $input, array $before, array $flags, ?array $employee): array
    {
        $rules = $before['deductions'] ?? [];
        $posted = $input['deductions'] ?? [];
        if (! is_array($posted) || array_diff_key($posted, self::LABELS) || isset($posted['pt'])) {
            throw new DomainException('Check the salary deduction types.');
        }
        foreach (self::LABELS as $code => $label) {
            $coverage = explode('_', $code)[0];
            if ($employee && isset($flags[$coverage]) && $flags[$coverage] !== 'yes') {
                unset($rules[$code]);
                continue;
            }
            if (! array_key_exists($code, $posted)) {
                continue;
            }
            $item = $posted[$code];
            if (! is_array($item) || ! is_string($item['value'] ?? null)) {
                throw new DomainException("Check the value for $label.");
            }
            unset($rules[$code]);
            if (trim($item['value']) === '') {
                continue;
            }
            $rules[$code] = self::rule($item['basis'] ?? null, $item['value'], $label);
            if ($code === 'other' && $rules[$code]['value'] > 0) {
                $name = is_string($item['name'] ?? null) ? trim($item['name']) : '';
                if ($name === '' || mb_strlen($name) > 60 || preg_match('/[\x00-\x1f]/', $name)) {
                    throw new DomainException('Name the other deduction using up to 60 characters.');
                }
                $rules[$code]['name'] = $name;
            }
        }
        return $rules;
    }

    public static function rule(mixed $basis, string $raw, string $label): array
    {
        $raw = trim($raw);
        if (! is_string($basis) || ! isset(self::BASES[$basis]) || ! preg_match('/\A\d{1,9}(?:\.\d{1,2})?\z/', $raw)) {
            throw new DomainException("Choose a calculation and enter a non-negative $label value with up to two decimals.");
        }
        $value = EmployeePayrollProfiles::minor($raw);
        if ($basis !== 'fixed' && $value > 10000) {
            throw new DomainException("$label cannot exceed 100%.");
        }
        return compact('basis', 'value');
    }

    public static function resolve(array $settings, array $defaults, int $branch): array
    {
        $rules = ($settings['deductions'] ?? []) + ($defaults['deductions'] ?? []);
        foreach (['pf', 'esi', 'pt'] as $scheme) {
            if (($settings[$scheme] ?? '') !== 'yes') {
                unset($rules[$scheme], $rules[$scheme . '_employer']);
            }
        }
        // PT is branch-specific. A fixed individual amount must also override a percentage default.
        unset($rules['pt']);
        if (($settings['pt'] ?? '') === 'yes') {
            $pt = ($settings['pt_branch'] ?? null) === $branch ? $settings : $defaults;
            if (isset($pt['pt_minor'])) {
                $rules['pt'] = ['basis' => 'fixed', 'value' => $pt['pt_minor']];
            } elseif (isset($pt['deductions']['pt'])) {
                $rules['pt'] = $pt['deductions']['pt'];
            }
        }
        ksort($rules);
        return $rules;
    }

    public static function amount(array $rule, int $gross, int $basic): int
    {
        if ($rule['basis'] === 'fixed') {
            return $rule['value'];
        }
        $base = $rule['basis'] === 'basic' ? $basic : $gross;
        // Percentages are stored as basis points. Round once, half up, to the nearest paise.
        return intdiv($base, 10000) * $rule['value'] + intdiv(($base % 10000) * $rule['value'] + 5000, 10000);
    }

    public static function describe(array $rule): string
    {
        $decimal = EmployeePayrollProfilePresenter::decimal($rule['value']);
        return $rule['basis'] === 'fixed' ? 'INR ' . $decimal : $decimal . self::BASES[$rule['basis']];
    }
}
