<?php

namespace App\Modules\Payroll\Services;

final class EmployeePayrollProfilePresenter
{
    public function correction(array $profile, int $revision, string $month): array
    {
        $components = json_decode($profile['components'], true, flags: JSON_THROW_ON_ERROR);
        return [
            'hidden' => [
                'correction_profile' => (string) $profile['id'], 'salary_revision' => (string) $revision,
                'salary_month' => $profile['month'], 'display_month' => $month,
            ],
            'from' => display_month($profile['month']),
            'values' => [
                'monthly_salary' => self::decimal((int) $profile['monthly_minor']),
                'annual_ctc' => isset($profile['annual_ctc_minor']) ? self::decimal((int) $profile['annual_ctc_minor']) : '',
            ] + array_map(self::decimal(...), $components),
        ];
    }

    public function overview(array $salaries, array $profiles, array $editors, string $month): array
    {
        $result = ['period' => display_month($month), 'fields' => [], 'actions' => [], 'salaryId' => null];
        // History is newest first. A future revision must never become the current salary early.
        foreach ($salaries as $salary) {
            if (substr($salary['effective_month'], 0, 7) > $month) {
                continue;
            }
            $profile = $profiles[$salary['id']] ?? null;
            $result['salaryId'] = (int) $salary['id'];
            $result['fields'] = [
                'Monthly fixed pay' => self::money((int) $salary['monthly_minor'], $salary['currency']),
                'Effective from' => display_month(substr($salary['effective_month'], 0, 7)),
            ] + ($profile['fields'] ?? []);
            if ($profile) {
                $result['actions'][] = [
                    'label' => 'Salary breakdown', 'icon' => 'file', 'editor' => true,
                    'href' => '#salary-version-' . $profile['id'],
                ];
                if (isset($editors[$profile['id']]['path'])) {
                    $result['actions'][] = [
                        'label' => 'Edit statutory settings', 'icon' => 'edit', 'editor' => true,
                        'href' => '#statutory-' . $profile['id'],
                    ];
                }
            }
            break;
        }
        $result['facts'] = $this->facts($result['fields']);
        return $result;
    }

    public function professionalTax(
        array $profile,
        array $employee,
        ?array $policy,
        string $month,
        ?array $editor,
        ?array $defaultPt = null,
    ): ?array
    {
        $settings = PayrollApplicability::values($profile);
        if ($settings['pt'] !== 'yes') {
            return null;
        }
        $amount = SalaryDeductionPresenter::pt($settings, (int) $employee['branch_id']);
        $action = isset($editor['path']) ? [
            'label' => $amount === null ? 'Set PT amount' : 'Edit PT amount',
            'icon' => 'edit', 'href' => '#' . $editor['id'], 'editor' => true, 'quiet' => true,
        ] : null;
        if (($policy['coverage'] ?? '') === 'not_applicable') {
            return ['value' => 'Coverage conflict', 'hint' => 'The branch policy excludes professional tax.', 'action' => null];
        }
        if (! empty($policy['formula']['automatic'])) {
            $personal = json_decode($employee['onboarding_profile'] ?? '', true);
            $group = $employee['ptGroup'] ?? match ($personal['gender'] ?? '') {
                'Male' => 'men', 'Female' => 'women', default => null,
            };
            try {
                $estimate = (new PayrollStatutoryFormula())->calculate(
                    'pt', $policy['formula'], ['pt_group' => $group], (int) $profile['monthly_minor'], $month . '-01',
                );
                $value = self::money($estimate['employee'], 'INR') . ' estimated';
            } catch (\DomainException $error) {
                $value = $error->getMessage();
            }
            return [
                'value' => $value, 'action' => null, 'minor' => $estimate['employee'] ?? null,
                'hint' => $policy['jurisdiction'] . ' · Automatic slab based on fixed pay here. Payroll uses actual gross.',
            ];
        }
        $source = $amount !== null ? 'Employee override' : ($defaultPt !== null ? 'Organization default' : 'No default');
        $amount ??= $defaultPt;
        $basic = json_decode($profile['components'], true, flags: JSON_THROW_ON_ERROR)['basic'];
        $minor = $amount ? SalaryDeductions::amount($amount, (int) $profile['monthly_minor'], $basic) : null;
        return [
            'minor' => $minor,
            'value' => $amount === null ? 'Amount not set' : self::money($minor, 'INR')
                . ($amount['basis'] === 'fixed' ? '' : ' · ' . SalaryDeductions::describe($amount)),
            'hint' => $source . ' · ' . ($policy === null ? 'Branch policy approval is required before payroll can use this amount.'
                : 'Verify the amount during statutory reconciliation.'),
            'action' => $action,
        ];
    }

    public function facts(array $fields): array
    {
        $facts = [];
        foreach ($fields as $label => $value) {
            $tone = match ($label) {
                'Monthly fixed pay' => 'pay',
                'Effective from', 'Statutory settings from' => 'date',
                'Annual CTC' => $value === 'Unspecified' ? 'neutral' : 'ctc',
                default => match ($value) {
                    'Applies' => 'applies',
                    'Does not apply' => 'neutral',
                    'Requires review' => 'review',
                    default => 'component',
                },
            };
            $facts[] = compact('label', 'value', 'tone');
        }
        return $facts;
    }

    public function versionStatus(array $salary, ?int $effectiveId, string $month): array
    {
        return match (true) {
            (int) $salary['id'] === $effectiveId => ['badge' => 'In effect', 'tone' => 'success'],
            substr($salary['effective_month'], 0, 7) > $month => ['badge' => 'Scheduled', 'tone' => 'info'],
            default => ['badge' => 'Previous', 'tone' => 'neutral'],
        };
    }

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
