<?php

namespace App\Modules\Payroll\Services;

final class EmployeePayrollProfilePresenter
{
    public function fields(array $profile): array
    {
        $components = json_decode($profile['components'], true, flags: JSON_THROW_ON_ERROR);
        $flags = json_decode($profile['applicability'], true, flags: JSON_THROW_ON_ERROR);
        $currency = $profile['currency'];
        $fields = ['Monthly fixed pay' => self::money((int) $profile['monthly_minor'], $currency)];
        foreach (EmployeePayrollProfiles::COMPONENTS as $key => $label) {
            $fields[$label] = self::money($components[$key], $currency);
        }
        $fields['Annual CTC'] = $profile['annual_ctc_minor'] === null ? 'Unspecified'
            : self::money((int) $profile['annual_ctc_minor'], $currency);
        foreach (EmployeePayrollProfiles::APPLICABILITY as $key => $label) {
            $fields[$label] = match ($flags[$key]) {
                'yes' => 'Applies',
                'no' => 'Does not apply',
                default => 'Requires review',
            };
        }
        return $fields;
    }

    public static function money(int $minor, string $currency): string
    {
        return $currency . ' ' . self::decimal($minor);
    }

    public static function planAmounts(array $plans): string
    {
        $totals = [];
        foreach ($plans as $plan) {
            $currency = $plan['currency'];
            $totals[$currency] = ($totals[$currency] ?? 0) + $plan['amount'];
        }
        ksort($totals);
        return implode(' · ', array_map(self::money(...), $totals, array_keys($totals)));
    }

    public static function decimal(int $minor): string
    {
        return ($minor < 0 ? '-' : '') . abs(intdiv($minor, 100)) . '.' . str_pad((string) abs($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
