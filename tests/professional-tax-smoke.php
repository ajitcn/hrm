<?php

use App\Modules\Payroll\Services\PayrollStatutoryAmounts;

(function () use ($indiaEditor, $engine, $expectInputFailure) {
    $presets = $indiaEditor->form([], null)['ptPresets'];
    $resolver = new PayrollStatutoryAmounts();
    foreach ($presets as $state => $preset) {
        $examples = [];
        foreach (isset($preset['women_bands']) ? ['men', 'women'] : ['all'] as $group) {
            $examples[] = ['month' => '2026-01', 'inputs' => ['gross' => '50000', 'pt_group' => $group],
                'employee' => $state === 'Assam' ? '208' : '200', 'employer' => '0'];
        }
        $config = $preset + ['automatic' => true, 'rounding' => 'paise', 'basis' => 'gross', 'examples' => $examples];
        $raw = $engine->validate('pt', json_encode($config), ['coverage' => 'configured']);
        $rule = json_decode($raw, true)['formula'];
        $policy = ['scheme' => 'pt', 'formula' => $raw, 'effective_month' => '2026-01-01'];
        $copy = $indiaEditor->form([], $policy)['formula'];
        check($engine->validate('pt', $copy, ['coverage' => 'configured']) === $raw, "$state PT copy preserves exact rates");
        $expected = match ($state) {
            'Karnataka', 'Maharashtra' => 30000,
            'Assam' => 20800,
            default => 20000,
        };
        check($engine->calculate('pt', $rule, ['pt_group' => 'women'], 5000000, '2026-02-01')['employee'] === $expected,
            "$state February override");
        if ($state !== 'Maharashtra') {
            continue;
        }
        $calculation = ['month' => '2026-02-01', 'rows' => ['employee:1' => ['branchId' => 8, 'totals' => ['gross' => 2500000]]],
            'statutory' => ['pt:8' => ['id' => 3, 'formula' => $rule, 'coverage' => 'configured']]];
        $pt = static function ($group, $flag = 'yes') use ($resolver, $calculation) {
            $draft = ['people' => ['employee:1' => ['ptGroup' => $group, 'salary' => ['profile' => ['ptMinor' => 12345, 'applicability' => ['pt' => $flag]]]]]];
            return ['pt' => $resolver->requirements($draft, $calculation, 1)['pt']];
        };
        check($resolver->amounts($pt('men'), ['pt' => ['employee' => '0']], 50000)['pt']['employee'] === 30000
            && $resolver->amounts($pt('women'), [], 50000)['pt']['employee'] === 0
            && $resolver->amounts($pt('men', 'no'), [], 50000)['pt']['employee'] === 0,
            'PT uses captured category, gross and eligibility regardless of posted values');
        $expectInputFailure(fn () => $resolver->amounts($pt(null), [], 50000), 'Missing category blocks split PT');
        $expectInputFailure(fn () => $resolver->amounts($pt('men'), [], 100), 'PT cannot overdraw net salary');
        unset($calculation['statutory']['pt:8']['formula']);
        $draft = ['people' => ['employee:1' => ['salary' => ['profile' => ['ptMinor' => 20000, 'applicability' => ['pt' => 'yes']]]]]];
        $manual = ['pt' => $resolver->requirements($draft, $calculation, 1)['pt']];
        check($resolver->amounts($manual, [], 50000)['pt']['employee'] === 20000
            && $resolver->amounts($manual, ['pt' => ['employee' => '0']], 50000)['pt']['employee'] === 0,
            'Manual reconciliation prefills the employee amount and permits explicit zero');
    }
})();
