<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\PayrollApplicabilityModel;

final class PayrollDefaultsPresenter
{
    public function __construct(private PayrollApplicabilityModel $model)
    {
    }

    public function present(array $scope, string $month, bool $fromSettings): array
    {
        // Show historical rates for the selected month, but never edit against a stale revision.
        $latest = $this->model->latest($scope);
        $minimum = substr($latest['effective_month'] ?? '2000-01', 0, 7);
        $effective = $minimum > $month ? $this->model->defaultsForMonth($scope, $month . '-01') : $latest;
        $values = PayrollApplicability::values($effective);
        $pt = SalaryDeductionPresenter::pt($values);
        $rules = [];
        foreach (SalaryDeductions::LABELS as $key => $label) {
            $rule = $key === 'pt' ? $pt : ($values['deductions'][$key] ?? null);
            $coverage = match ($values[$key] ?? null) {
                'yes' => ['badge' => 'Applies', 'tone' => 'success'],
                'no' => ['badge' => 'Does not apply', 'tone' => 'neutral'],
                '' => ['badge' => 'Requires review', 'tone' => 'warning'],
                default => null,
            };
            $rules[] = [
                'label' => $rule['name'] ?? ($key === 'pt' ? 'Professional tax (PT)' : $label),
                'coverage' => $coverage,
                'value' => $rule ? SalaryDeductions::describe($rule) : 'Not set',
                'employer' => str_ends_with($key, '_employer'),
            ];
        }

        $hidden = ['revision' => (string) ($latest['revision'] ?? 0)];
        if ($fromSettings) {
            $hidden['return_to'] = 'settings';
        }
        $editValues = PayrollApplicability::values($latest);
        return [
            'id' => 'statutory-defaults', 'title' => 'Salary Deductions · Organization defaults',
            'path' => 'organization/' . (int) $scope['company_id'] . '/payroll/statutory/defaults',
            'hidden' => $hidden, 'values' => $editValues, 'labels' => EmployeePayrollProfiles::APPLICABILITY,
            'deductionEditor' => SalaryDeductionPresenter::editor($editValues),
            'rules' => $rules,
            'period' => display_month($month),
            'summary' => $pt ? 'Monthly PT · ' . SalaryDeductions::describe($pt)
                . ' from ' . display_month(substr($effective['effective_month'], 0, 7)) : 'Monthly PT amount not set',
            'scheduled' => $minimum > $month ? display_month($minimum) : null,
            'month' => max($minimum, $month), 'min' => $minimum, 'max' => '9999-11',
            'hint' => 'Coverage prefills new salary structures. Rates apply to eligible employees unless an employee override takes priority.',
            'button' => 'Save defaults',
        ];
    }
}
