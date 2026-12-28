<?php

namespace App\Modules\Payroll\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;
use DateTimeZone;

final class PayrollPreparationPresenter
{
    private const STATUSES = [
        'attention' => 'Needs review', 'missing' => 'Salary missing', 'drafts' => 'Account setup pending',
        'recorded' => 'Inputs recorded', 'deductions' => 'Has deduction drafts', 'advances' => 'Has recorded advances',
        'approved-plans' => 'Has approved plan deductions',
    ];

    public function __construct(private string $path, private int $companyId)
    {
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

    public function employees(array $employees, array $filters, DateTimeImmutable $month): array
    {
        $rows = [];
        $counts = ['Employees' => 0, 'Salary missing' => 0, 'Account setup pending' => 0, 'Other records to review' => 0];
        foreach ($employees as $person) {
            if ($person['isDraft']) {
                $counts['Account setup pending']++;
            } else {
                $counts['Employees']++;
                if (in_array('Salary missing', $person['flags'], true)) {
                    $counts['Salary missing']++;
                } elseif ($person['flags'] !== []) {
                    $counts['Other records to review']++;
                }
            }
            $name = $person['name'] . ($person['number'] === null ? '' : ' · ' . $person['number']);
            if (mb_stripos($name, $filters['q']) === false || ! $this->matches($person, $filters['status'])) {
                continue;
            }
            $rows[] = $this->employeeRow($person, $month);
        }
        return [
            'counts' => $counts,
            'collection' => [
                'key' => 'payroll-preparation-inputs', 'heading' => 'Employee payroll inputs', 'nameColumn' => 'Employee',
                'columns' => ['Monthly salary', 'Deductions', 'Advances paid', 'Input checks'],
                'cellViews' => [
                    0 => 'App\Modules\Payroll\Views\preparation_salary_cell',
                    1 => 'App\Modules\Payroll\Views\preparation_deductions_cell',
                    3 => 'App\Modules\Payroll\Views\preparation_checks_cell',
                ],
                'rows' => $rows, 'empty' => 'No employee records match this month and filter.',
            ],
        ];
    }

    public function attendance(array $branches, array $reviews, ?bool $changed, DateTimeImmutable $month, bool $available): array
    {
        $rows = [];
        foreach ($branches as $branch) {
            $id = (int) $branch['id'];
            $receipt = $reviews[$id] ?? null;
            $state = match ($receipt['state'] ?? null) {
                'reviewed' => match ($changed) {
                    true => 'Recheck required',
                    false => 'Reviewed',
                    null => 'Review recorded',
                },
                'reopened' => 'Reopened',
                default => 'Awaiting review',
            };
            $path = "organization/{$this->companyId}/attendance/month-end";
            $date = $receipt === null ? '' : (new DateTimeImmutable($receipt['recorded_at']))
                ->setTimezone(new DateTimeZone($receipt['timezone']))->format('d-m-Y, g:i a T');
            $rows[] = [
                'name' => $branch['name'],
                'cells' => [
                    ['badge' => $state, 'tone' => match ($state) {
                        'Reviewed' => 'success',
                        'Review recorded' => 'info',
                        default => 'warning',
                    }], (string) ($receipt['revision'] ?? ''), $date,
                ],
                'actions' => [[
                    'label' => 'Open month-end', 'icon' => 'calendar', 'quiet' => true, 'compact' => true,
                    'href' => site_url($path) . '?' . http_build_query(['branch' => $id, 'month' => $month->format('Y-m')]),
                ]],
            ];
        }
        return [
            'counts' => [], 'attendanceAvailable' => $available,
            'collection' => [
                'key' => 'payroll-preparation-attendance', 'heading' => 'Branch attendance reviews', 'nameColumn' => 'Branch',
                'columns' => ['Latest review', 'Revision', 'Recorded at'], 'rows' => $available ? $rows : [],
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
        $metricTones = ['Employees' => 'info'];
        foreach ($content['counts'] as $label => $count) {
            $metricTones[$label] ??= $count === 0 ? 'neutral' : ($label === 'Salary missing' ? 'danger' : 'warning');
        }
        if ($filters['view'] === 'inputs') {
            foreach (['Salary missing' => 'missing', 'Account setup pending' => 'drafts'] as $label => $status) {
                $metricLinks[$label] = site_url($this->path) . '?' . http_build_query(
                    array_filter($query + ['status' => $status])
                ) . '#payroll-preparation-records';
            }
        }
        return $content + [
            'path' => $this->path, 'period' => $query, 'label' => $month->format('F Y'), 'tabs' => $tabs,
            'metricLinks' => $metricLinks, 'metricTones' => $metricTones,
            'branchLabel' => $branches[$branch]['name'] ?? 'All authorized branches',
            'monthFields' => array_map('strval', array_filter($query + ['q' => $filters['q'], 'status' => $filters['status']],
                static fn (int|string $value, string $key): bool => $key !== 'month' && $value !== '', ARRAY_FILTER_USE_BOTH)),
            'filters' => [
                'branches' => $branches, 'statuses' => self::STATUSES, 'q' => $filters['q'], 'status' => $filters['status'],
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

    private function employeeRow(array $person, DateTimeImmutable $month): array
    {
        $id = (int) $person['id'];
        $salary = $person['salary'];
        $money = $salary === null ? '' : EmployeePayrollProfilePresenter::money((int) $salary['monthly_minor'], $salary['currency']);
        $base = "organization/{$this->companyId}/employees";
        $actions = [];
        if ($person['isDraft']) {
            $actions[] = $this->link('Open setup', site_url("$base/onboarding/$id"));
        } else {
            $actions[] = $this->link('Payroll profile', site_url("$base/$id/payroll") . '?month=' . $month->format('Y-m'));
            if ($person['deductions'] !== [] || $person['approvedPlans'] !== []) {
                $actions[] = $this->link('Deduction history', site_url("$base/$id/deductions"));
            }
            if ($person['advances'] !== []) {
                $actions[] = $this->link('Advance history', site_url("$base/$id/employment"));
            }
        }
        return [
            'name' => $person['name'],
            'subtitle' => implode(' · ', array_filter([$person['number'], $person['branch_name']], static fn ($value): bool => $value !== null && $value !== '')),
            'cells' => [
                ['amount' => $money, 'from' => $salary === null ? '' : display_month(substr($salary['effective_month'], 0, 7))],
                array_filter([
                    'Approved plans' => EmployeePayrollProfilePresenter::planAmounts($person['approvedPlans']),
                    'Drafts' => $this->amounts($person['deductions']),
                ], static fn (string $value): bool => $value !== ''),
                $this->amounts($person['advances']), $this->inputChecks($person['flags']),
            ],
            'actions' => $actions,
        ];
    }

    private function inputChecks(array $flags): array
    {
        if ($flags === []) {
            return [['badge' => 'Inputs recorded', 'tone' => 'success']];
        }
        return array_map(static fn (string $flag): array => [
            'badge' => $flag,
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
