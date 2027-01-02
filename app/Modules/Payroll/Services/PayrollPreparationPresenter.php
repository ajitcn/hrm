<?php

namespace App\Modules\Payroll\Services;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Services\AttendanceMonthReview;
use DateTimeImmutable;
use DateTimeZone;

final class PayrollPreparationPresenter
{
    private array $defaults = [];
    private array $policies = [];

    public function setPayRules(array $defaults, array $policies): void
    {
        $this->defaults = $defaults;
        $this->policies = $policies;
    }

    private const STATUSES = [
        'attention' => 'Needs review', 'missing' => 'Salary missing', 'drafts' => 'Employee login not linked',
        'recorded' => 'Inputs recorded', 'deductions' => 'Has deduction drafts', 'advances' => 'Has recorded advances',
        'approved-plans' => 'Has approved plan deductions', 'employees' => 'Employees',
        'other-review' => 'Other records to review',
    ];

    public function __construct(
        private string $path,
        private int $companyId,
        private bool $salaryDirectory = false,
        private bool $canEditSettings = false,
    ) {
    }

    public function filters(array $input): array
    {
        $view = ($input['view'] ?? null) === 'attendance' ? 'attendance' : 'inputs';
        $filters = RecordQuery::filters($input['q'] ?? null, $input['status'] ?? null, array_keys(self::STATUSES));
        return [
            'view' => $view, 'page' => min(100000, RecordQuery::positiveId($input['page'] ?? null) ?? 1),
            'q' => $view === 'inputs' ? $filters['q'] : '', 'status' => $view === 'inputs' ? $filters['status'] : '',
        ];
    }

    public function employees(array $employees, array $filters, DateTimeImmutable $month, array $summary = []): array
    {
        $rows = [];
        $counts = ['employees' => 0, 'missing' => 0, 'drafts' => 0, 'other-review' => 0];
        foreach ($employees as $person) {
            $name = $person['name'] . ($person['number'] === null ? '' : ' · ' . $person['number']);
            $matchesName = mb_stripos($name, $filters['q']) !== false;
            if (! $matchesName) {
                continue;
            }
            if ($person['isDraft']) {
                $counts['drafts']++;
            } else {
                $counts['employees']++;
                if (in_array('Salary missing', $person['flags'], true)) {
                    $counts['missing']++;
                } elseif ($person['flags'] !== []) {
                    $counts['other-review']++;
                }
            }
            if (! $this->matches($person, $filters['status'])) {
                continue;
            }
            $person['adjustments'] = $person['isDraft'] ? [] : ($summary['adjustments'][$person['branch_id']][$person['id']] ?? []);
            $person['canAdjust'] = isset($summary['eligible'][$person['id']]);
            $person['savedLabel'] = $summary['balanceLabel'] ?? '';
            $person['runStatus'] = $summary['runStatus'] ?? '';
            $balance = $person['isDraft'] ? null : ($summary['balances']['employee:' . $person['id']] ?? null);
            $rows[] = $this->employeeRow($person, $month, ($balance['branch'] ?? null) === (int) $person['branch_id'] ? $balance : null);
        }
        return [
            'amountBasis' => isset($summary['balanceLabel']) ? 'Saved payroll' : 'Full-month estimate',
            'amountHint' => isset($summary['balanceLabel'])
                ? 'Monthly salary shows fixed pay. Deductions and the balance come from the saved run. A dash means no matching amount.'
                : 'Estimated net uses fixed pay and configured deductions. Attendance, loans and one-time entries can change actual pay.',
            'counts' => [
                'All records' => $counts['employees'] + $counts['drafts'],
                'Linked employees' => $counts['employees'], 'Login not linked' => $counts['drafts'],
                'Salary missing' => $counts['missing'], 'Other checks' => $counts['other-review'],
            ],
            'collection' => [
                'key' => $this->salaryDirectory ? 'salary-directory' : 'payroll-preparation-inputs',
                'heading' => $summary['runStatus'] ?? ($this->salaryDirectory ? 'Salary structures and history' : 'Employee payroll inputs'),
                'nameColumn' => 'Employee',
                'columns' => [
                    'Monthly salary', $this->salaryDirectory ? 'Deductions' : 'Deductions & adjustments',
                    $summary['balanceLabel'] ?? ($this->salaryDirectory ? 'Estimated net' : 'Est. net'),
                    $this->salaryDirectory ? 'Setup status' : 'Input checks',
                ],
                'cellViews' => [
                    0 => 'App\Modules\Payroll\Views\preparation_salary_cell',
                    1 => 'App\Modules\Payroll\Views\salary_directory_deductions',
                    3 => 'App\Modules\Payroll\Views\preparation_checks_cell',
                ],
                'rows' => $rows, 'empty' => 'No employees match this month and filter.',
            ],
        ];
    }

    public function attendance(array $branches, array $reviews, array $states, DateTimeImmutable $month, bool $available): array
    {
        $rows = [];
        foreach ($branches as $branch) {
            $id = (int) $branch['id'];
            $receipt = $reviews[$id] ?? null;
            $state = $states[$id]['state'] ?? 'Leave access required';
            $issues = $states[$id]['issues'] ?? null;
            $ready = $state === AttendanceMonthReview::READY;
            $path = "organization/{$this->companyId}/attendance/month-end";
            $date = $receipt === null ? '' : (new DateTimeImmutable($receipt['recorded_at']))
                ->setTimezone(new DateTimeZone($receipt['timezone']))->format('d-m-Y, g:i a T');
            $rows[] = [
                'name' => $branch['name'],
                'subtitle' => ($states[$id]['empty'] ?? false) ? 'No recorded activity' : '',
                'cells' => [
                    ['badge' => $state, 'tone' => match ($state) {
                        AttendanceMonthReview::READY => 'success',
                        AttendanceMonthReview::OPEN => 'info',
                        default => 'warning',
                    }], $issues === null ? '—' : (string) $issues, $date,
                ],
                'actions' => [[
                    'label' => $issues > 0 ? 'Resolve exceptions' : ($ready ? 'View month' : 'Open month-end'),
                    'icon' => 'calendar', 'quiet' => true, 'compact' => true,
                    'href' => site_url($path) . '?' . http_build_query(['branch' => $id, 'month' => $month->format('Y-m')]),
                ]],
            ];
        }
        usort($rows, static fn (array $a, array $b): int => (int) $b['cells'][1] <=> (int) $a['cells'][1]);
        return [
            'counts' => [], 'attendanceAvailable' => $available,
            'collection' => [
                'key' => 'payroll-preparation-attendance', 'heading' => 'Branch attendance reviews', 'nameColumn' => 'Branch',
                'columns' => ['Payroll readiness', 'Exceptions', 'Last manual action'], 'rows' => $available ? $rows : [],
                'empty' => $available ? 'No branches are available in this attendance scope.' : 'Apply the attendance month-end migration to load review records.',
            ],
        ];
    }

    public function pageData(
        array $content, array $branches, array $filters, DateTimeImmutable $month,
        ?int $branch, ?array $attendanceBranches,
    ): array {
        $query = ['month' => $month->format('Y-m'), 'branch' => $branch ?? '', 'view' => $filters['view']];
        $tabs = [];
        foreach (['inputs' => 'Employee inputs', 'attendance' => 'Branch attendance'] as $key => $label) {
            if ($key === 'attendance' && $attendanceBranches === null) {
                continue;
            }
            $target = ['month' => $query['month'], 'view' => $key];
            if ($branch !== null && ($key === 'inputs' || isset($attendanceBranches[$branch]))) {
                $target['branch'] = $branch;
            }
            $tabs[] = [
                'label' => $label, 'current' => $filters['view'] === $key,
                'href' => site_url($this->path) . '?' . http_build_query($target),
                'key' => $key,
            ];
        }
        $rows = $content['collection']['rows'];
        $offset = ($filters['page'] - 1) * 25;
        $content['collection']['rows'] = array_slice($rows, $offset, 25);
        $content['collection']['meta'] = RecordQuery::countLabel(count($content['collection']['rows']), count($rows), 'record', 'records');
        $metricLinks = [];
        $selectedMetric = null;
        $statuses = self::STATUSES;
        $chips = [];
        if ($filters['view'] === 'inputs') {
            $statuses['employees'] = 'Linked employees';
            $statuses['drafts'] = 'Login not linked';
            $statuses['other-review'] = 'Other checks';
        }
        $selection = $query + ['q' => $filters['q'], 'status' => $filters['status']];
        $periodLinks = [];
        foreach (['Previous' => '-1 month', 'Next' => '+1 month'] as $direction => $interval) {
            $target = $month->modify($interval)->format('Y-m');
            if ($filters['view'] !== 'summary' && PayrollPreparation::month($target, $month->getTimezone())) {
                $periodLinks[] = [
                    'label' => $direction . ' month', 'month' => display_month($target), 'previous' => $direction === 'Previous',
                    'href' => site_url($this->path) . '?' . http_build_query(['month' => $target] + $selection),
                ];
            }
        }
        $review = null;
        if ($filters['view'] === 'inputs') {
            $issues = $content['counts']['Salary missing'] + $content['counts']['Other checks'];
            if ($issues > 0 && $filters['status'] !== 'attention') {
                $review = ['count' => $issues, 'href' => site_url($this->path) . '?'
                    . http_build_query(['status' => 'attention'] + $selection) . '#payroll-preparation-records'];
            }
        }
        $labels = [
            'branch' => $branches[$branch]['name'] ?? '',
            'q' => $filters['q'],
            'status' => $statuses[$filters['status']] ?? '',
        ];
        foreach ($labels as $key => $text) {
            if ($text !== '') {
                $chips[] = [
                    'text' => $text,
                    'href' => site_url($this->path) . '?' . http_build_query(array_diff_key($selection, [$key => true])),
                ];
            }
        }
        $metricTones = [];
        foreach ($content['counts'] as $label => $count) {
            $metricTones[$label] ??= $count === 0 ? 'neutral' : ($label === 'Salary missing' ? 'danger' : 'warning');
        }
        if ($filters['view'] === 'inputs') {
            $targets = [$statuses['employees'] => 'employees', 'Salary missing' => 'missing',
                $statuses['drafts'] => 'drafts', $statuses['other-review'] => 'other-review'];
            $targets['All records'] = '';
            $metricTones['All records'] = 'info';
            $metricTones['Linked employees'] = 'success';
            foreach ($targets as $label => $status) {
                if ($filters['status'] === $status) {
                    $selectedMetric = $label;
                }
                $metricLinks[$label] = site_url($this->path) . '?' . http_build_query(
                    array_filter($query + ['status' => $status, 'q' => $filters['q']],
                        static fn ($value) => $value !== '')
                ) . '#payroll-preparation-records';
            }
        }
        return $content + [
            'periodLinks' => $periodLinks, 'review' => $review,
            'searchFields' => array_map('strval', array_diff_key($selection, ['q' => true])),
            'employeeInputs' => $filters['view'] === 'inputs', 'chips' => $chips, 'selectedMetric' => $selectedMetric,
            'path' => $this->path, 'period' => $query, 'label' => $month->format('F Y'), 'tabs' => $tabs,
            'metricLinks' => $metricLinks, 'metricTones' => $metricTones,
            'branchLabel' => $branches[$branch]['name'] ?? 'All authorized branches',
            'monthFields' => array_map('strval', array_filter($query + ['q' => $filters['q'], 'status' => $filters['status']],
                static fn (int|string $value, string $key): bool => $key !== 'month' && $value !== '', ARRAY_FILTER_USE_BOTH)),
            'filters' => [
                'branches' => $branches, 'statuses' => $statuses, 'q' => $filters['q'], 'status' => $filters['status'],
                'active' => (int) ($branch !== null)
                    + (int) ($filters['q'] !== '') + (int) ($filters['status'] !== ''),
                'reset' => site_url($this->path) . '?' . http_build_query(['month' => $query['month'], 'view' => $filters['view']]),
            ],
            'pager' => [
                'page' => $filters['page'], 'more' => count($rows) > $offset + 25,
                'filters' => $query + ['q' => $filters['q'], 'status' => $filters['status']],
            ],
        ];
    }

    private function matches(array $person, string $status): bool
    {
        return match ($status) {
            'employees' => ! $person['isDraft'],
            'other-review' => ! $person['isDraft'] && $person['flags'] !== [] && ! in_array('Salary missing', $person['flags'], true),
            'attention' => ! $person['isDraft'] && $person['flags'] !== [],
            'missing' => ! $person['isDraft'] && in_array('Salary missing', $person['flags'], true),
            'drafts' => $person['isDraft'],
            'recorded' => $person['flags'] === [],
            'deductions' => $person['deductions'] !== [],
            'approved-plans' => $person['approvedPlans'] !== [],
            'advances' => $person['advances'] !== [],
            default => true,
        };
    }

    private function employeeRow(array $person, DateTimeImmutable $month, ?array $balance): array
    {
        $id = (int) $person['id'];
        $salary = $person['salary'];
        if (isset($salary['starting_profile'])) {
            $staged = StartingPayroll::validateTotal($salary);
            $salary['components'] = json_encode($staged['components'], JSON_THROW_ON_ERROR);
            $salary['applicability'] = json_encode($staged['applicability'], JSON_THROW_ON_ERROR);
            $person['salary'] = $salary;
        }
        $money = $salary === null ? '' : EmployeePayrollProfilePresenter::money((int) $salary['monthly_minor'], $salary['currency']);
        $base = "organization/{$this->companyId}/employees";
        $actions = [];
        if ($person['isDraft']) {
            $actions[] = $this->link('Starting salary', site_url("$base/onboarding/$id") . '#starting-salary');
            $actions[] = $this->link('View onboarding', site_url("$base/onboarding/$id"));
        } else {
            $profile = site_url("$base/$id/payroll") . '?month=' . $month->format('Y-m');
            if ($person['active'] && isset($salary['profile_id'])) {
                $actions[] = $this->link('Edit salary structure', $profile . '&profile=' . (int) $salary['profile_id'] . '#edit-salary-structure');
            }
            if ($this->canEditSettings && $person['active'] && isset($salary['profile_id'])) {
                $actions[] = $this->link('Edit statutory settings', $profile . '#statutory-' . (int) $salary['profile_id']);
            }
            if ($person['active']) {
                $actions[] = $this->link(isset($salary['profile_id']) ? 'Revise salary' : 'Add salary structure', $profile . '#salary-structure');
            }
            if ($person['canAdjust']) {
                $actions[] = $this->link('Add one-time adjustment', site_url("organization/{$this->companyId}/payroll/inputs")
                    . '?month=' . $month->format('Y-m') . "&employee_id=$id#new-payroll-input");
            }
            $actions[] = $this->link($this->salaryDirectory ? 'Salary history' : 'Payroll profile', $profile);
            if ($this->salaryDirectory || $person['deductions'] !== [] || $person['approvedPlans'] !== []) {
                $actions[] = $this->link('Deduction history', site_url("$base/$id/deductions"));
            }
            if ($this->salaryDirectory || $person['advances'] !== []) {
                $actions[] = $this->link('Advance history', site_url("$base/$id/employment"));
            }
        }
        $pay = ['amount' => $money, 'from' => $salary === null ? '' : display_month(substr($salary['effective_month'], 0, 7))];
        $pay['directory'] = $this->salaryDirectory;
        $pay['preview'] = $this->preview($person, $month);
        if ($balance !== null) {
            $pay['saved'] = $balance + ['label' => $person['savedLabel'], 'state' => $person['runStatus']];
        }
        if ($salary !== null) {
            $parts = json_decode($salary['components'] ?? '{}', true);
            foreach (EmployeePayrollProfiles::COMPONENTS as $key => $label) {
                if (is_int($parts[$key] ?? null)) {
                    $pay['parts'][$label] = EmployeePayrollProfilePresenter::decimal($parts[$key]);
                }
            }
        }
        // Saved amounts never fall back to a live estimate for an employee missing from that run.
        $deductions = [
            'amount' => $balance['deductions'] ?? ($person['savedLabel'] ? null : ($pay['preview']['total'] ?? null)),
            'estimate' => $pay['preview'],
            'savedRun' => $person['savedLabel'] !== '',
        ];
        if (! $this->salaryDirectory) {
            $adjustments = [];
            foreach ($person['adjustments'] as $entry) {
                $adjustments[] = [
                    'label' => PayrollInputs::CATEGORIES[$entry['category']] . ' · ' . PayrollInputs::STATES[$entry['state']],
                    'amount' => EmployeePayrollProfilePresenter::money((int) $entry['amount_minor'], $entry['currency']),
                ];
            }
            $deductions['entries'] = array_filter([
                'adjustments' => $adjustments ?: null,
                'Approved plans' => EmployeePayrollProfilePresenter::planAmounts($person['approvedPlans']),
                'Drafts' => $this->amounts($person['deductions']),
                'Advances paid' => $this->amounts($person['advances']),
            ], static fn ($value): bool => $value !== null && $value !== '');
        }
        $cells = [
            $pay, $deductions,
            $balance['balance'] ?? ($person['savedLabel'] ? null : ($pay['preview']['net'] ?? null)),
            $this->inputChecks($person['flags']),
        ];
        return [
            'name' => $person['name'],
            'nameHref' => $person['isDraft'] ? site_url("$base/onboarding/$id") : $profile,
            'subtitle' => implode(' · ', array_filter([$person['number'], $person['branch_name']], static fn ($value): bool => $value !== null && $value !== '')),
            'cells' => $cells,
            'actions' => $actions,
        ];
    }

    private function preview(array $person, DateTimeImmutable $month): ?array
    {
        $salary = $person['salary'];
        if (! $this->defaults || ! isset($salary['components']) || $salary['currency'] !== 'INR') {
            return null;
        }
        $branch = (int) $person['branch_id'];
        $pt = (new EmployeePayrollProfilePresenter())->professionalTax(
            $salary, $person, $this->policies["pt:$branch"] ?? null, $month->format('Y-m'), null,
            SalaryDeductionPresenter::pt($this->defaults),
        );
        $plans = array_map(static fn (array $row) => $row + ['amount_minor' => $row['amount']], $person['approvedPlans']);
        return SalaryDeductionPresenter::summary($salary, $this->defaults, $branch, null, $pt, $plans, $this->policies)
            + ['pt' => $pt['value'] ?? null];
    }

    private function inputChecks(array $flags): array
    {
        if ($flags === []) {
            return [['badge' => 'Inputs recorded', 'tone' => 'success']];
        }
        $loginStatus = $this->salaryDirectory ? 'Login not linked' : self::STATUSES['drafts'];
        return array_map(static fn (string $flag): array => [
            // Keep the original flag in payroll snapshots and clarify its meaning on this screen.
            'badge' => $flag === 'Account setup pending' ? $loginStatus : $flag,
            'tone' => match ($flag) {
                'Salary missing', 'Salary currency differs', 'Salary structure missing for this version' => 'danger',
                'Account setup pending', 'Joining date missing', 'Statutory settings need review' => 'warning',
                'Account inactive', 'Outside recorded employment' => 'neutral',
                default => 'info',
            },
        ], $flags);
    }

    private function amounts(array $totals): string
    {
        return implode(' · ', array_map(static fn (array $amount): string => EmployeePayrollProfilePresenter::money(
            (int) $amount['amount_minor'], $amount['currency'],
        ) . " ({$amount['record_count']})", $totals));
    }

    private function link(string $label, string $href): array
    {
        return ['label' => $label, 'href' => $href, 'quiet' => true, 'compact' => true];
    }
}
