<?php

namespace App\Modules\Payroll\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;
use DateTimeZone;

final class PayrollStatutoryReconciliationPresenter
{
    private PayrollStatutoryAmounts $amounts;

    public function __construct(private string $calculationPath)
    {
        $this->amounts = new PayrollStatutoryAmounts();
    }

    public function workspace(array $context, array $entries, array $query, ?string $block): array
    {
        $states = PayrollStatutoryReconciliation::STATES;
        $filter = RecordQuery::filters($query['q'] ?? null, $query['status'] ?? null, array_keys($states));
        $page = min(100000, RecordQuery::positiveId($query['page'] ?? null) ?? 1);
        $rows = [];
        $counts = ['approved' => 0, 'employees' => 0];
        $byState = array_fill_keys(array_keys($states), 0);
        $totals = ['employee' => 0, 'employer' => 0, 'balance' => 0];
        $path = $this->calculationPath . '/statutory';
        foreach ($context['calculation']['rows'] as $key => $row) {
            if ($row['state'] !== 'calculated' || ! str_starts_with($key, 'employee:')) {
                continue;
            }
            $id = (int) substr($key, strlen('employee:'));
            $entry = $entries[$id] ?? null;
            $requirements = $this->amounts->requirements($context['source'], $context['calculation'], $id);
            $state = $entry['state'] ?? ($this->amounts->ready($requirements) ? 'missing' : 'blocked');
            $saved = $entry === null ? [] : $this->amounts->lines($entry);
            $pt = $saved['pt']['employee'] ?? $requirements['pt']['computed']['employee'] ?? null;
            $ptLabel = $this->money($pt);
            if ($pt === null && isset($requirements['pt']['suggested'])) {
                $ptLabel = $this->money($requirements['pt']['suggested']) . ' (suggested)';
            }
            $counts['employees']++;
            $byState[$state]++;
            $before = $row['totals']['beforeStatutory'];
            $reviewed = $state === 'approved' ? $this->amounts->totals($entry, $before) : [];
            if ($reviewed !== []) {
                $counts['approved']++;
                foreach ($reviewed as $kind => $value) {
                    $totals[$kind] += $value;
                }
            }
            $name = $this->name($row);
            if (! RecordQuery::applies($filter, "$name {$row['branch']}", $state)) {
                continue;
            }
            $deduction = $this->money($reviewed['employee'] ?? null);
            if ($state === 'missing') {
                $deduction = $this->projectedDeductions($requirements, $before);
            } elseif ($state === 'pending') {
                $deduction = $this->money(array_sum(array_column($saved, 'employee'))) . ' (pending)';
            }
            $rows[] = [
                'name' => $name,
                'cells' => [
                    ['badge' => $row['branch'], 'tone' => 'info'], $this->money($before), $ptLabel, $deduction,
                    $this->money($reviewed['employer'] ?? null), $this->money($reviewed['balance'] ?? null),
                    $this->status($state),
                ],
                'actions' => [['label' => 'Open reconciliation', 'href' => site_url("$path/$id"), 'icon' => 'file', 'quiet' => true]],
            ];
        }
        $showTotals = $block === null && $counts['approved'] > 0 && $counts['approved'] === $counts['employees'];
        // Readiness covers the entire run, even when the visible list is filtered or paginated.
        $outstanding = [];
        foreach ($byState as $state => $count) {
            if ($count > 0 && $state !== 'approved') {
                $outstanding[] = $this->status($state) + [
                    'count' => $count, 'current' => $filter['status'] === $state && $filter['q'] === '',
                    'href' => site_url($path) . '?' . http_build_query(['status' => $state]),
                ];
            }
        }
        $offset = ($page - 1) * 25;
        $visible = array_slice($rows, $offset, 25);
        return [
            'path' => $path, 'back' => site_url($this->calculationPath), 'block' => $block,
            'month' => (new DateTimeImmutable($context['calculation']['month']))->format('F Y'),
            'counts' => $counts, 'filter' => $filter, 'states' => $states,
            'outstanding' => $outstanding, 'readyForFinal' => $showTotals,
            'activeCount' => (int) ($filter['q'] !== '') + (int) ($filter['status'] !== ''),
            'totals' => $showTotals ? [
                'Employee statutory deductions' => $this->money($totals['employee']),
                'Employer contributions' => $this->money($totals['employer']),
                'Draft balance after statutory deductions' => $this->money($totals['balance']),
            ] : [],
            'pager' => ['page' => $page, 'more' => count($rows) > $offset + 25, 'filters' => $filter],
            'collection' => [
                'key' => 'statutory-reconciliation', 'heading' => 'Employee reconciliation', 'nameColumn' => 'Employee',
                'columns' => ['Home branch', 'Before statutory', 'Professional tax', 'Employee deductions', 'Employer contributions', 'Draft balance', 'Status'],
                'empty' => 'No calculated employees match these filters.', 'meta' => count($visible) . ' on this page', 'rows' => $visible,
            ],
        ];
    }

    private function status(string $state): array
    {
        return ['badge' => PayrollStatutoryReconciliation::STATES[$state], 'tone' => match ($state) {
            'approved' => 'success',
            'blocked', 'returned', 'voided' => 'danger',
            'missing', 'pending' => 'warning',
            default => 'neutral',
        }];
    }

    private function projectedDeductions(array $schemes, int $before): string
    {
        $total = 0;
        foreach ($schemes as $scheme) {
            if (! $scheme['employee']) {
                continue;
            }
            $amount = $scheme['computed']['employee'] ?? $scheme['suggested'] ?? null;
            if ($amount === null) {
                return 'Needs input';
            }
            $total += $amount;
        }
        return $this->money($total) . ($total > $before ? ' (exceeds balance)' : ' (estimated)');
    }

    public function employee(int $employee, array $row, array $schemes, array $history, array $actions, DateTimeZone $zone, ?string $block): array
    {
        $latest = $history[0] ?? null;
        $savedLines = $latest === null ? [] : $this->amounts->lines($latest);
        $canSubmit = in_array('submit', $actions, true);
        $editors = [];
        foreach ($actions as $action) {
            $title = PayrollStatutoryReconciliation::DECISIONS[$action] ?? 'Record statutory amounts';
            $editors[] = [
                'key' => $action, 'label' => $title, 'editor' => true, 'icon' => $action === 'approved' ? 'audit' : 'edit',
                'href' => '#statutory-' . $action, 'id' => 'statutory-' . $action,
            ];
        }
        foreach ($schemes as $key => &$scheme) {
            $line = $savedLines[$key] ?? $scheme['computed'] ?? null;
            $scheme['employeeAmount'] = $this->money($line['employee'] ?? null);
            $scheme['employerAmount'] = $this->money($line['employer'] ?? null);
            $scheme['employeeInput'] = $line === null ? '' : EmployeePayrollProfilePresenter::decimal($line['employee']);
            $scheme['employerInput'] = $line === null ? '' : EmployeePayrollProfilePresenter::decimal($line['employer']);
            $scheme['calculation'] = $this->calculationDetails($line['calculation'] ?? []);
            $scheme['policyLabel'] = $scheme['policy'] === null ? '' : 'Version #' . $scheme['policy']['id'];
            $scheme['applicability'] = $scheme['problem'] ?? ($scheme['employee'] ? 'Record verified amount' : 'No amount in scope');
            if ($line === null && isset($scheme['suggested'])) {
                $scheme['employeeInput'] = EmployeePayrollProfilePresenter::decimal($scheme['suggested']);
                $scheme['employeeAmount'] = $this->money($scheme['suggested']);
                $scheme['applicability'] = 'Salary deduction · Verify before submitting';
            }
            if ($line === null && isset($scheme['employerSuggested'])) {
                $scheme['employerInput'] = EmployeePayrollProfilePresenter::decimal($scheme['employerSuggested']);
                $scheme['employerAmount'] = $this->money($scheme['employerSuggested']);
            }
            if (isset($scheme['computed'])) {
                $scheme['applicability'] = 'Automatic · ' . $scheme['policy']['jurisdiction']
                    . ' · Gross ' . $this->money($scheme['computed']['wage']);
            }
        }
        unset($scheme);
        $before = $row['totals']['beforeStatutory'];
        $submitted = $latest === null ? [] : $this->amounts->totals($latest, $before);
        $reviewed = ($latest['state'] ?? null) === 'approved' ? $submitted : [];
        $state = $latest['state'] ?? ($this->amounts->ready($schemes) ? 'missing' : 'blocked');
        $path = $this->calculationPath . '/statutory';
        return [
            'name' => $this->name($row), 'branch' => $row['branch'], 'path' => "$path/$employee", 'back' => site_url($path),
            'status' => $this->status($state),
            'block' => $block, 'schemes' => $schemes, 'actions' => $editors, 'primary' => $editors[0] ?? null,
            'reference' => $latest['source_reference'] ?? null, 'before' => $this->money($before),
            'employeeDeduction' => $this->money($reviewed['employee'] ?? null), 'employerContribution' => $this->money($reviewed['employer'] ?? null),
            'balance' => $this->money($reviewed['balance'] ?? null),
            'submitted' => $submitted === [] ? [] : [
                'Employee deductions' => $this->money($submitted['employee']), 'Employer contributions' => $this->money($submitted['employer']),
                'Draft balance after statutory deductions' => $this->money($submitted['balance']),
            ],
            'form' => $canSubmit ? ['request_key' => bin2hex(random_bytes(16)), 'previous_id' => (string) ($latest['id'] ?? 0)] : [],
            'entryId' => (string) ($latest['id'] ?? 0),
            'history' => array_map(fn (array $entry): array => $this->history($entry, $zone), $history),
        ];
    }

    private function history(array $entry, DateTimeZone $zone): array
    {
        $lines = [];
        foreach ($this->amounts->lines($entry) as $scheme => $line) {
            $lines[] = [
                'name' => PayrollStatutoryPolicies::SCHEMES[$scheme], 'policy' => 'Version #' . $line['policyId'],
                'employee' => $this->money($line['employee']), 'employer' => $this->money($line['employer']),
            ];
        }
        return [
            'title' => 'Revision ' . $entry['revision'] . ' · ' . PayrollStatutoryReconciliation::STATES[$entry['state']],
            'reference' => $entry['source_reference'], 'lines' => $lines,
            'submitted' => $this->actor($entry['preparer_id'], $entry['prepared_at'], $zone),
            'decision' => $entry['decision_at'] === null ? null : [
                'actor' => $this->actor($entry['decision_by'], $entry['decision_at'], $zone), 'reason' => $entry['decision_reason'],
            ],
            'void' => $entry['voided_at'] === null ? null : [
                'actor' => $this->actor($entry['voided_by'], $entry['voided_at'], $zone), 'reason' => $entry['void_reason'],
            ],
        ];
    }

    private function actor(int|string $actor, string $time, DateTimeZone $zone): string
    {
        $date = (new DateTimeImmutable($time))->setTimezone($zone)->format('d-m-Y, g:i a T');
        return "Account #$actor · $date";
    }

    private function calculationDetails(array $input): array
    {
        $result = [];
        foreach ([
            'wage' => 'Wages', 'contributionBasis' => 'Contribution basis', 'dailyWage' => 'Average daily wage',
            'projectedTaxable' => 'Projected taxable income', 'priorWithholding' => 'Prior tax withheld', 'annualTax' => 'Projected annual tax',
        ] as $key => $label) {
            if (isset($input[$key])) {
                $result[$label] = $this->money($input[$key]);
            }
        }
        foreach (['regime' => 'Tax regime', 'paymentDate' => 'Payment date', 'remainingPayments' => 'Remaining payments'] as $key => $label) {
            if (isset($input[$key])) {
                $result[$label] = (string) $input[$key];
            }
        }
        return $result;
    }

    private function money(?int $amount): string
    {
        return $amount === null ? '' : EmployeePayrollProfilePresenter::money($amount, 'INR');
    }

    private function name(array $row): string
    {
        return $row['number'] ? "{$row['name']} · {$row['number']}" : $row['name'];
    }
}
