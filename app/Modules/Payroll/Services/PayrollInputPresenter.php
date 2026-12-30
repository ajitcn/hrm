<?php

namespace App\Modules\Payroll\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;
use DateTimeZone;

final class PayrollInputPresenter
{
    private const TONES = [
        'draft' => 'info', 'pending' => 'warning', 'approved' => 'success',
        'returned' => 'danger', 'withdrawn' => 'neutral', 'voided' => 'danger',
    ];

    private const ACTIONS = [
        'submit' => ['Submit for review', 'mail'],
        'approve' => ['Approve input', 'audit'],
        'edit' => ['Edit draft', 'edit'],
        'return' => ['Return for changes', 'edit'],
        'withdraw' => ['Withdraw input', 'exit'],
        'void' => ['Void approval', 'exit'],
    ];

    private const HISTORY = [
        'create' => 'Draft created', 'edit' => 'Draft edited', 'submit' => 'Submitted for review', 'approve' => 'Approved',
        'return' => 'Returned for changes', 'withdraw' => 'Withdrawn', 'void' => 'Approval voided',
    ];

    public function __construct(private string $path, private DateTimeZone $zone)
    {
    }

    public function filters(array $input): array
    {
        $filter = RecordQuery::filters($input['q'] ?? null, $input['state'] ?? null, array_keys(PayrollInputs::STATES));
        $category = $input['category'] ?? '';
        return [
            'q' => $filter['q'], 'state' => $filter['status'], 'branch_id' => RecordQuery::positiveId($input['branch_id'] ?? null) ?? '',
            'category' => is_string($category) && isset(PayrollInputs::CATEGORIES[$category]) ? $category : '',
            'page' => min(100000, RecordQuery::positiveId($input['page'] ?? null) ?? 1),
        ];
    }

    public function queue(
        array $records, array $branches, array $filters, DateTimeImmutable $month, DateTimeImmutable $default,
        array $employees, string $currency, bool $canCreate, ?array $recovery = null,
        bool $locked = false, ?int $employeeId = null,
    ): array {
        $key = $month->format('Y-m');
        $bookmarks = ['month' => $key] + array_diff_key($filters, ['page' => true]);
        $rows = array_map($this->row(...), array_slice($records, 0, 25));
        $filtered = $filters['q'] !== '' || $filters['state'] !== '' || $filters['category'] !== ''
            || $filters['branch_id'] !== '' || $filters['page'] > 1;
        $empty = $filtered
            ? 'No adjustments match this view. Clear filters to see all inputs for ' . $month->format('F Y') . '.'
            : 'No one-time adjustments for ' . $month->format('F Y') . '. Regular salaries and scheduled deduction plans are handled separately.';
        if (! $filtered && $canCreate && $recovery === null) {
            $empty .= ' Choose Add payroll input for a bonus, incentive or reimbursement. Skip this step if none are needed.';
        } elseif (! $canCreate && ! $locked) {
            $empty .= $employees === [] ? ' There are no other eligible employee records for this account.'
                : ' Adding adjustments requires INR or BDT payroll.';
        }
        $emptyAction = $filtered
            ? ['label' => 'Clear filters', 'href' => site_url($this->path) . '?month=' . $key]
            : ['label' => 'View employee salaries', 'href' => site_url(dirname($this->path) . '/salaries') . '?month=' . $key, 'icon' => 'people'];
        $form = $this->form($key, $currency, '', '', '');
        $hidden = ['request_key' => bin2hex(random_bytes(16))];
        $source = null;
        if ($recovery !== null) {
            $advance = $recovery['advance'];
            $employee = $this->employeeOption($recovery['employee']);
            $paymentMonth = substr($advance['paid_on'], 0, 7);
            $firstMonth = $locked ? $month->modify('first day of next month')->format('Y-m') : $key;
            $form = $this->form(max($firstMonth, $paymentMonth), $currency, 'advance_recovery', '', '') + ['minimumMonth' => $paymentMonth];
            $hidden += ['employee_id' => (string) $employee['id'], 'advance_id' => (string) $advance['id']];
            $source = [
                'employee' => $employee['label'], 'reference' => $advance['reference'], 'paidOn' => $advance['paid_on'],
                'available' => EmployeePayrollProfilePresenter::money($advance['available_minor'], $currency),
            ];
        }
        return [
            'path' => $this->path, 'month' => $key, 'currency' => $currency, 'canCreate' => $canCreate,
            'locked' => $locked,
            'employees' => array_map(fn (array $row): array => $this->employeeOption($row) + [
                'selected' => (int) $row['id'] === $employeeId,
            ], $employees),
            'editorTitle' => $source === null ? 'Add payroll input' : 'Schedule advance recovery',
            'emptyAction' => $rows === [] ? $emptyAction + ['quiet' => true] : null,
            'form' => $form, 'hidden' => $hidden, 'source' => $source,
            'categories' => PayrollInputs::CATEGORIES, 'states' => PayrollInputs::STATES,
            'statusTabs' => PayrollQueueTabs::forStates($this->path, PayrollInputs::STATES, $filters['state'], $bookmarks),
            'branches' => $branches, 'filters' => $filters,
            'activeCount' => (int) ($key !== $default->format('Y-m'))
                + count(array_filter($filters, static fn ($value, string $field): bool => $field !== 'page' && $value !== '', ARRAY_FILTER_USE_BOTH)),
            'pager' => ['page' => $filters['page'], 'more' => count($records) > 25, 'filters' => $bookmarks],
            'collection' => [
                'key' => 'payroll-inputs', 'heading' => $month->format('F Y'), 'nameColumn' => 'Employee',
                'columns' => ['Recorded branch', 'Input type', 'Amount', 'Source reference', 'Status'],
                'rows' => $rows, 'meta' => count($rows) . ' on this page', 'empty' => $empty,
            ],
        ];
    }

    public function detail(array $row, array $history, array $available, int $actor, bool $locked, bool $currencyMatches): array
    {
        $actions = [];
        foreach (self::ACTIONS as $key => [$label, $icon]) {
            if (in_array($key, $available, true)) {
                $actions[] = [
                    'key' => $key, 'label' => $label, 'href' => "#input-$key", 'icon' => $icon, 'editor' => true,
                    'quiet' => in_array($key, ['edit', 'return', 'withdraw', 'void'], true),
                ];
            }
        }
        $month = substr($row['month_start'], 0, 7);
        $state = PayrollInputs::STATES[$row['state']];
        $amount = EmployeePayrollProfilePresenter::money((int) $row['amount_minor'], $row['currency']);
        $period = display_month($month);
        $deduct = in_array($row['category'], PayrollInputs::DEDUCTION_CATEGORIES, true);
        $summary = match ($row['state']) {
            'draft' => 'This draft does not affect payroll until approved.',
            'pending' => in_array('approve', $available, true)
                ? 'Check the amount and reason before approving or returning this input.'
                : 'Waiting for a payroll reviewer. This amount is not yet approved.',
            'returned' => 'The preparer needs to revise this input and resubmit it.',
            'approved' => 'Approved for this payroll month. Approval does not confirm payment.',
            'withdrawn' => 'The preparer withdrew this input. It no longer applies to payroll.',
            'voided' => 'Approval was voided. This input no longer applies to payroll.',
        };
        $events = array_map(fn (array $event): array => $this->historyRow($event, $actor), $history);
        return [
            'title' => PayrollInputs::CATEGORIES[$row['category']] . ' · ' . $row['reference'],
            'category' => PayrollInputs::CATEGORIES[$row['category']],
            'reference' => $row['reference'], 'tone' => self::TONES[$row['state']],
            'direction' => $deduct ? 'deduction' : 'addition',
            'amountLabel' => $deduct ? 'One-time deduction' : 'One-time addition',
            'summary' => $summary, 'latestNote' => $events[0]['note'] ?? null,
            'historyLabel' => count($events) === 1 ? '1 revision' : count($events) . ' revisions',
            'employee' => $this->employeeName($row['employee_name'], $row['number']),
            'state' => $state, 'approved' => $row['state'] === 'approved',
            'primary' => $actions[0] ?? null, 'secondary' => array_slice($actions, 1), 'actions' => $actions,
            'url' => $this->path . '/' . $row['id'], 'back' => site_url($this->path) . '?month=' . $month,
            'reviewTerms' => "$amount · $period" . (isset($row['advance_reference']) ? ' · Payment ' . $row['advance_reference'] : ''),
            'fields' => [
                'Payroll month' => $period, 'Recorded branch' => $row['branch_name'],
                'Amount' => $amount,
                'Prepared by' => $this->actor($row['preparer_id'], $actor), 'Reason' => $row['input_reason'],
            ] + (isset($row['advance_reference']) ? ['Advance payment reference' => $row['advance_reference']] : [])
                + ($row['adjusted_run_id'] === null ? [] : ['Adjusted payroll run' => '#' . $row['adjusted_run_id']]),
            'form' => $this->form($month, $row['currency'], $row['category'],
                EmployeePayrollProfilePresenter::decimal((int) $row['amount_minor']), $row['input_reason']),
            'revision' => (string) $row['revision'], 'locked' => $locked, 'currencyMatches' => $currencyMatches,
            'history' => $events,
        ];
    }

    private function form(string $month, string $currency, string $category, string $amount, string $inputReason): array
    {
        return compact('month', 'currency', 'category', 'amount', 'inputReason') + [
            'lockedCategory' => in_array($category, ['advance_recovery', 'overtime', 'loan_recovery'], true) ? PayrollInputs::CATEGORIES[$category] : null,
            'categories' => array_diff_key(PayrollInputs::CATEGORIES, array_flip(['advance_recovery', 'overtime', 'loan_recovery'])),
        ];
    }

    public function arrears(?array $row): ?array
    {
        if ($row === null) {
            return null;
        }
        $payload = json_decode($row['payload'], true, flags: JSON_THROW_ON_ERROR);
        $money = static fn (int $minor): string => EmployeePayrollProfilePresenter::money($minor, $row['currency']);
        return [
            'reason' => $row['approved_reference'], 'units' => $payload['units'], 'denominator' => $payload['denominator'],
            'rows' => array_map(static fn (array $line): array => [$line['label'], $money($line['oldBase']), $money($line['newBase']),
                $money($line['paid']), $money($line['recalculated'])], $payload['items']),
        ];
    }

    private function row(array $row): array
    {
        return [
            'name' => $this->employeeName($row['employee_name'], $row['number']),
            'cells' => [
                ['badge' => $row['branch_name']], PayrollInputs::CATEGORIES[$row['category']],
                EmployeePayrollProfilePresenter::money((int) $row['amount_minor'], $row['currency']),
                $row['reference'], ['badge' => PayrollInputs::STATES[$row['state']], 'tone' => match ($row['state']) {
                    'approved' => 'success', 'pending', 'returned' => 'warning', 'voided' => 'danger', default => 'neutral',
                }],
            ],
            'actions' => [[
                'label' => 'Open input', 'icon' => 'file', 'href' => site_url($this->path . '/' . $row['id']),
                'ariaLabel' => 'Open payroll input ' . $row['reference'], 'quiet' => true, 'compact' => true,
            ]],
        ];
    }

    private function employeeOption(array $row): array
    {
        $label = $this->employeeName($row['name'], $row['number']) . ' · ' . $row['branch_name'];
        return ['id' => (int) $row['id'], 'label' => $row['active'] ? $label : $label . ' · Inactive'];
    }

    private function historyRow(array $event, int $actor): array
    {
        $date = (new DateTimeImmutable($event['recorded_at']))->setTimezone($this->zone);
        return [
            'title' => "Revision {$event['revision']} · " . self::HISTORY[$event['action']],
            'actor' => $this->actor($event['actor_id'], $actor), 'date' => $date->format('d-m-Y, g:i a T'),
            'tone' => self::TONES[$event['state']],
            'type' => PayrollInputs::CATEGORIES[$event['category']], 'month' => display_month(substr($event['month_start'], 0, 7)),
            'amount' => EmployeePayrollProfilePresenter::money((int) $event['amount_minor'], $event['currency']),
            'reason' => $event['input_reason'], 'note' => $event['action_reason'],
        ];
    }

    private function employeeName(string $name, ?string $number): string
    {
        return $number === null || $number === '' ? $name : "$name · $number";
    }

    private function actor(int|string $id, int $actor): string
    {
        return (int) $id === $actor ? 'You' : 'Account #' . $id;
    }
}
