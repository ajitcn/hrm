<?php

namespace App\Modules\Employees\Services;

use App\Libraries\RecordQuery;
use App\Modules\Payroll\Services\PayrollInputs;
use DateTimeImmutable;
use DateTimeZone;

final class EmployeeDeductionPresenter
{
    public const HISTORY_STATUSES = ['Planning draft', 'Ready to close', 'Closed', 'Cancelled', ...PayrollInputs::STATES];

    private string $currentMonth;

    public function __construct(private string $currency, string $timezone)
    {
        $this->currentMonth = (new DateTimeImmutable('now', new DateTimeZone($timezone)))->format('Y-m');
    }

    public function prepare(array $employee, array $salaries, array $plans, string $action): array
    {
        $earliestSalary = $salaries === [] ? null : substr($salaries[array_key_last($salaries)]['effective_month'], 0, 7);
        return [
            'action' => $action,
            'employeeId' => (string) $employee['id'],
            'canCreate' => (bool) $employee['active'],
            'currency' => $this->currency,
            'currentMonth' => $this->currentMonth,
            'firstPayrollMonth' => max($this->currentMonth, $earliestSalary ?? $this->currentMonth),
            'salaries' => array_map(fn (array $salary): array => [
                'id' => (string) $salary['id'],
                'month' => substr($salary['effective_month'], 0, 7),
                'minor' => (int) $salary['monthly_minor'],
                'label' => (new DateTimeImmutable($salary['effective_month']))->format('M Y'),
                'amount' => $this->money((int) $salary['monthly_minor'], $salary['currency']),
            ], $salaries),
            'plans' => array_map($this->plan(...), $plans),
        ];
    }

    public function history(array $plans, array $inputs, array $links, string $path, string $payrollPath, array $filters, bool $canManageStatus): array
    {
        $entries = [];
        $statuses = array_count_values(array_column($plans, 'status'));
        $linksByInput = array_column($links, null, 'input_id');
        $linkedCounts = array_count_values(array_column($links, 'plan_id'));

        foreach ($plans as $plan) {
            $status = $plan['status'] === 'Draft' ? 'Planning draft' : $plan['status'];
            $plan['submittedCount'] = $linkedCounts[$plan['id']] ?? 0;
            $canApprove = $canManageStatus && $plan['status'] === 'Draft' && $plan['amountMinor'] > 0;
            $canClose = $canManageStatus && $plan['status'] === 'Ready to close';
            $actions = [];
            if ($canApprove) {
                $actions[] = ['label' => 'Mark approved', 'href' => '#approve-plan-' . $plan['id'], 'editor' => true, 'icon' => 'audit'];
            }
            if ($canClose) {
                $actions[] = ['label' => 'Review and close', 'href' => '#close-plan-' . $plan['id'], 'editor' => true, 'icon' => 'audit'];
            }
            if ($plan['canCancel'] && ! $canClose) {
                $actions[] = ['label' => 'Cancel plan', 'href' => '#cancel-draft-' . $plan['id'], 'editor' => true, 'icon' => 'archive'];
            }
            $description = 'Deduction plan · ' . $plan['description'];
            $entries[] = [
                'name' => $plan['label'], 'subtitle' => $description, 'month' => $plan['firstMonth'], 'status' => $status,
                'cells' => [$plan['salary'] ?? '', $plan['monthly'], $plan['total'], $this->badge($status)], 'actions' => $actions,
                'cancelEditor' => $plan['canCancel'] && ! $canClose ? $plan : null,
                'approveEditor' => $canApprove ? $plan : null,
                'closeEditor' => $canClose ? $plan : null,
            ];
        }
        foreach ($inputs as $input) {
            $status = PayrollInputs::STATES[$input['state']];
            $description = PayrollInputs::CATEGORIES[$input['category']] . ' · ' . (new DateTimeImmutable($input['month_start']))->format('M Y');
            $source = $linksByInput[$input['id']] ?? null;
            if ($source !== null) {
                $description = 'Plan installment · ' . (new DateTimeImmutable($input['month_start']))->format('M Y') . ' · ' . $input['reference'];
            }
            $entries[] = [
                'name' => $source['plan_label'] ?? $input['reference'], 'subtitle' => $description, 'month' => $input['month_start'], 'status' => $status,
                'cells' => ['', '', $this->money((int) $input['amount_minor'], $input['currency']), $this->badge($status)],
                'actions' => [['label' => 'Open payroll input', 'href' => site_url("$payrollPath/{$input['id']}"), 'icon' => 'file', 'quiet' => true]],
            ];
        }

        $rows = array_values(array_filter($entries, static fn (array $entry): bool =>
            RecordQuery::applies($filters, $entry['name'] . ' ' . $entry['subtitle'], $entry['status'])));
        usort($rows, static fn (array $left, array $right): int => strcmp($right['month'], $left['month']));

        return [
            'cancelEditors' => array_filter(array_column($rows, 'cancelEditor')),
            'approveEditors' => array_filter(array_column($rows, 'approveEditor')),
            'closeEditors' => array_filter(array_column($rows, 'closeEditor')),
            'metrics' => ['Planning drafts' => $statuses['Draft'] ?? 0, 'Approved plans' => $statuses['Approved'] ?? 0,
                'Ready to close' => $statuses['Ready to close'] ?? 0],
            'collection' => [
                'key' => 'employee-deduction-drafts', 'heading' => 'Deduction history', 'nameColumn' => 'Deduction',
                'columns' => ['Salary basis', 'Monthly estimate', 'Total amount', 'Status'],
                'rows' => $rows, 'responsiveRows' => true, 'readOnly' => array_filter(array_column($rows, 'actions')) === [],
                'meta' => RecordQuery::countLabel(count($rows), count($entries), 'record', 'records'),
                'empty' => $entries === [] ? 'No deductions recorded yet.' : 'No deductions match these filters.',
            ],
            'searchForm' => $filters + [
                'path' => $path, 'resetUrl' => site_url($path), 'label' => 'Search deductions', 'statuses' => self::HISTORY_STATUSES,
                'activeCount' => (int) ($filters['q'] !== '') + (int) ($filters['status'] !== ''),
            ],
        ];
    }

    private function badge(string $status): array
    {
        return ['badge' => $status, 'tone' => match ($status) {
            'Approved' => 'success',
            'Awaiting review', 'Returned', 'Ready to close' => 'warning',
            'Planning draft', 'Draft' => 'info',
            'Voided' => 'danger',
            default => 'neutral',
        }];
    }

    public function plan(array $plan): array
    {
        $first = new DateTimeImmutable($plan['first_month']);
        $last = $first->modify('+' . ((int) $plan['months'] - 1) . ' months');
        $monthly = $this->money((int) $plan['amount_minor'], $plan['currency']);
        $terms = $plan['percentage_basis_points'] === null
            ? $monthly . ' per month (fixed amount)'
            : $this->decimal((int) $plan['percentage_basis_points']) . '% of salary per month';

        return [
            'id' => (string) $plan['id'],
            'label' => $plan['label'],
            'description' => $terms . ' · ' . $first->format('M Y') . ' to ' . $last->format('M Y'),
            'firstMonth' => $plan['first_month'],
            'amountMinor' => (int) $plan['amount_minor'],
            'canCancel' => $plan['cancelled_at'] === null && empty($plan['closed_at']),
            'status' => match (true) {
                $plan['cancelled_at'] !== null => 'Cancelled',
                ! empty($plan['closed_at']) => 'Closed',
                empty($plan['approved_at']) => 'Draft',
                ($plan['final_month'] ?? $last->format('Y-m-01')) < $this->currentMonth . '-01' => 'Ready to close',
                default => 'Approved',
            },
            'salary' => $plan['salary_basis_minor'] === null ? null : $this->money((int) $plan['salary_basis_minor'], $plan['currency']),
            'monthly' => $monthly,
            'total' => $this->money((int) $plan['amount_minor'] * (int) $plan['months'], $plan['currency']),
        ];
    }

    private function money(int $minor, string $currency): string
    {
        return $currency . ' ' . $this->decimal($minor);
    }

    private function decimal(int $minor): string
    {
        return intdiv($minor, 100) . '.' . str_pad((string) ($minor % 100), 2, '0', STR_PAD_LEFT);
    }
}
