<?php

namespace App\Modules\Payroll\Services;

final class PayrollRunNavigation
{
    public static function forDraft(int $company, int $draft, string $month, string $current, array $links = []): array
    {
        $period = substr($month, 0, 7);
        $base = "organization/$company/payroll";
        $links += [
            'preparation' => site_url("$base/preparation") . '?' . http_build_query(['month' => $period]),
            'draft' => site_url("$base/drafts/$draft"),
        ];
        $steps = [];
        foreach ([
            'preparation' => 'Preparation',
            'draft' => 'Saved draft',
            'attendance' => 'Attendance reconciliation',
            'calculation' => 'Calculation',
            'statutory' => 'Statutory review',
            'final' => 'Final review',
        ] as $key => $label) {
            if ($key === $current || isset($links[$key])) {
                $steps[] = ['label' => $label, 'current' => $key === $current, 'href' => $links[$key] ?? null];
            }
        }
        return ['period' => display_month($period), 'steps' => $steps];
    }
}
