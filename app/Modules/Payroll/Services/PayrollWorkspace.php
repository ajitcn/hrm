<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\PayrollBankLayoutModel;
use App\Modules\Payroll\Models\PayrollFilingEventModel;

final class PayrollWorkspace
{
    private string $base;

    public function __construct(int $company, private string $month)
    {
        $this->base = "organization/$company";
    }

    public function dashboard(array $employees, array $guide, array $progress): array
    {
        $metrics = ['Employee records' => count($employees), 'Salary missing' => 0, 'Needs review' => 0, 'With approved plans' => 0];
        foreach ($employees as $person) {
            $metrics['Salary missing'] += (int) (! $person['isDraft'] && in_array('Salary missing', $person['flags'], true));
            $metrics['Needs review'] += (int) (! $person['isDraft'] && $person['flags'] !== []);
            $metrics['With approved plans'] += (int) ($person['approvedPlans'] !== []);
        }
        $links = [];
        foreach (array_combine(array_keys($metrics), ['', 'missing', 'attention', 'approved-plans']) as $label => $status) {
            $links[$label] = $this->url('payroll/salaries', ['status' => $status]);
        }
        $employeeTools = [
            $this->card('Employee Salaries', 'Fixed pay and recurring deductions', 'people', 'payroll/salaries'),
            $this->card('Loans & Deductions', 'Loans and scheduled recoveries', 'deduction', 'payroll/loans'),
            $this->card('One-time payroll inputs', 'Bonuses, expenses and adjustments', 'list', 'payroll/inputs'),
        ];
        $cards = [];
        if ($guide['summary']) {
            $cards[] = $this->card('Employee pay summary', 'Compare payable days, gross and deductions.', 'people', 'payroll/preparation', ['view' => 'summary']);
        }
        if ($progress['full']) {
            $cards[] = $this->card('Payslips & Payments', 'Open payroll history, review payments and publish slips.', 'file', 'payroll/final');
        }
        $cards[] = $this->card('Payroll Settings', 'Manage salary defaults and statutory policies.', 'settings', 'payroll/settings');
        $next = $guide['resume'] ?? $guide['steps']['attendance'] ?? $guide['steps']['salaries'];
        $phases = [];
        foreach ($guide['phases'] as $phase) {
            // Highlight the recommended action without inferring completion or granting access.
            $phases[] = [
                'number' => $phase['number'],
                'title' => $phase['title'],
                'current' => in_array($next, $phase['items'], true),
            ];
        }
        $groups = [
            'Employee pay' => $employeeTools,
            'Reports & settings' => $cards,
        ];
        $checklist = [];
        foreach ($guide['steps'] as $key => $step) {
            $status = match ($key) {
                'salaries' => $metrics['Needs review'] . ' linked employees flagged',
                'attendance', 'reconcile' => $progress['lock'] ? 'Attendance locked' : 'Check exceptions',
                'draft' => $progress['draft'] ? 'Draft captured' : 'Prepare draft',
                'calculate' => $progress['calculation'] ? 'Calculation saved' : 'Calculate',
                'approval' => $guide['locked'] ? 'Locked' : ($progress['final'] ? 'Awaiting decision' : 'Review proposal'),
                'payment' => (! empty($progress['final']['settled_at']) ? 'Payment recorded' : 'Check payment')
                    . (! empty($progress['final']['published_at']) ? ' · Published' : ' · Unpublished'),
                default => 'Review',
            };
            $checklist[] = $step + ['status' => $step['href'] ? $status : 'Complete earlier steps', 'suggested' => $step === $next];
        }
        return compact('metrics', 'links', 'groups', 'phases', 'checklist') + [
            'month' => $this->month,
            'heading' => (new \DateTimeImmutable($this->month . '-01'))->format('F Y'),
            'status' => $guide['status'], 'detail' => $next['detail'],
            'primary' => [
                'label' => ($guide['resume'] ? 'Continue · ' : 'Start · ') . $next['label'], 'icon' => 'calendar',
                'href' => $next['href'],
            ],
        ];
    }

    public function settings(array $permissions, array $org): array
    {
        $salary = [
            $this->card('Salary structures', 'Edit individual pay, deductions and coverage.', 'people', 'payroll/salaries'),
            $this->card('Statutory policies', 'Review policy versions and branch tax rules.', 'audit', 'payroll/statutory'),
        ];
        $cards = [];
        if (in_array('settings', $permissions, true)) {
            $cards[] = $this->card('Work defaults', 'Review contracted hours and attendance thresholds.', 'clock', 'settings/defaults/work');
        }
        if (in_array('masters', $permissions, true)) {
            $cards[] = $this->card('Attendance policies', 'Check policies used for employee attendance.', 'calendar', 'masters/attendance-policies');
        }
        $attendance = $cards;
        $cards = [];
        if (array_diff(['attendance', 'leave'], $permissions) === []) {
            if (array_intersect([PayrollFinalRuns::PREPARE, PayrollFinalRuns::APPROVE, PayrollBankFiles::EXPORT], $permissions)
                && (new PayrollBankLayoutModel())->ready()) {
                $cards[] = $this->card('Bank layouts', 'Configure and review payment file formats.', 'file', 'payroll/bank-layouts');
            }
            if (in_array(PayrollFilingReports::PERMISSION, $permissions, true) && (new PayrollFilingEventModel())->ready()) {
                $cards[] = $this->card('Statutory filings', 'Open workpapers and filing history.', 'audit', 'payroll/filings');
            }
        }
        return [
            'groups' => array_filter(['Salary & tax' => $salary, 'Working time' => $attendance, 'Payments & filing' => $cards]),
            'heading' => 'Payroll settings by month', 'metrics' => [], 'month' => $this->month,
            'primary' => null,
        ];
    }

    private function card(string $label, string $detail, string $icon, string $path, array $filters = [], string $anchor = ''): array
    {
        return compact('label', 'detail', 'icon') + ['href' => $this->url($path, $filters) . $anchor];
    }

    public function inputReview(array $entries): array
    {
        $seen = $duplicates = [];
        $open = 0;
        foreach ($entries as $entry) {
            $open += (int) ($entry['state'] !== 'approved');
            $key = implode(':', [$entry['employee_id'], $entry['category'], $entry['currency'], $entry['amount_minor']]);
            $item = ['label' => $entry['reference'], 'url' => site_url($this->base . '/payroll/inputs/' . (int) $entry['id'])];
            if (isset($seen[$key])) {
                $duplicates[$key] ??= [$seen[$key]];
                $duplicates[$key][] = $item;
            }
            $seen[$key] = $item;
        }
        return ['open' => $open, 'duplicates' => $duplicates, 'href' => $this->url('payroll/inputs')];
    }

    private function url(string $path, array $filters = []): string
    {
        $url = site_url($this->base . '/' . $path);
        return str_starts_with($path, 'payroll/') ? $url . '?' . http_build_query(['month' => $this->month] + $filters) : $url;
    }
}
