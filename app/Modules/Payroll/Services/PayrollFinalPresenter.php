<?php

namespace App\Modules\Payroll\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;
use DateTimeZone;

final class PayrollFinalPresenter
{
    public const FILTERS = PayrollFinalRuns::STATES + [
        'unreconciled' => 'Payment not recorded',
        'reconciled' => 'Payment reconciled',
        'unpublished' => 'Payslips unpublished',
        'published' => 'Payslips published',
    ];

    private const AMOUNTS = [
        'gross' => 'Gross earnings', 'reimbursements' => 'Reimbursements', 'deductions' => 'Other deductions',
        'statutory' => 'Employee statutory deductions', 'employer' => 'Employer contributions', 'net' => 'Net pay',
    ];
    private const ACTIONS = [
        'locked' => 'Approve and lock run', 'returned' => 'Return run', 'withdrawn' => 'Withdraw run',
        'publish' => 'Publish payslips', 'settle' => 'Record reconciled payment',
    ];

    public function __construct(private int $company)
    {
    }

    public function register(array $records, array $filters, array $counts): array
    {
        $rows = [];
        foreach (array_slice($records, 0, 25) as $record) {
            $runPath = $this->path() . '/' . $record['id'];
            $actions = [['label' => 'Open run', 'href' => site_url($runPath), 'icon' => 'file', 'quiet' => true]];
            if (PayrollMonthlyComparison::available($record)) {
                $actions[] = $this->comparisonAction($runPath);
            }
            $rows[] = [
                'name' => $this->month($record['month_start']),
                'nameHref' => site_url($runPath),
                'subtitle' => 'Run #' . $record['id'] . ' · Prepared ' . display_date(substr($record['prepared_at'], 0, 10)),
                'cells' => [
                    $this->runStatus($record['state']),
                    $this->deliveryStatus($record, 'settle'),
                    $this->deliveryStatus($record, 'publish'),
                    $record['people'] ?? '—',
                    $record['net'] ?? '—',
                ],
                'actions' => $actions,
            ];
        }
        $period = $filters['month'] === '' ? [] : ['month' => $filters['month']];
        $shortcuts = [];
        foreach (['' => 'info', 'pending' => 'warning', 'locked' => 'success',
            'unreconciled' => 'danger', 'unpublished' => 'warning'] as $key => $tone) {
            $query = $period + ($key === '' ? [] : ['state' => $key]);
            $shortcuts[] = [
                'label' => self::FILTERS[$key] ?? 'All runs',
                'count' => $counts[$key], 'current' => $filters['state'] === $key,
                'tone' => ! $counts[$key] && $key !== '' ? 'neutral' : $tone,
                'href' => site_url($this->path()) . ($query ? '?' . http_build_query($query) : ''),
            ];
        }
        $chips = [];
        foreach (['month' => $filters['month'] ? display_month($filters['month']) : '',
            'state' => self::FILTERS[$filters['state']] ?? ''] as $key => $label) {
            if ($label !== '') {
                $query = array_filter(array_diff_key($filters, ['page' => true, $key => true]));
                $chips[] = ['label' => $label, 'href' => site_url($this->path()) . ($query ? '?' . http_build_query($query) : '')];
            }
        }
        return [
            'path' => $this->path(), 'filter' => $filters, 'states' => self::FILTERS,
            'shortcuts' => $shortcuts, 'chips' => $chips, 'activeCount' => count($chips),
            'pager' => ['page' => $filters['page'], 'more' => count($records) > 25, 'filters' => array_diff_key($filters, ['page' => true])],
            'collection' => [
                'key' => 'final-payroll-runs', 'heading' => $period ? 'Payroll runs · ' . display_month($filters['month']) : 'Payroll runs',
                'nameColumn' => 'Payroll month', 'columns' => ['Run status', 'Payment', 'Payslips', 'Employees', 'Run net pay'],
                'cellViews' => [
                    1 => 'App\Modules\Payroll\Views\final_delivery_status',
                    2 => 'App\Modules\Payroll\Views\final_delivery_status',
                ],
                'meta' => count($rows) . ' on this page',
                'empty' => $chips ? 'No matching runs. Clear a filter to see other months or statuses.'
                    : 'No payroll runs yet. Use Process Payroll to prepare and submit a run.',
                'rows' => $rows,
            ],
        ];
    }

    private function deliveryStatus(array $run, string $action): array
    {
        if ($run['state'] !== 'locked') {
            return ['badge' => $run['state'] === 'pending' ? 'Awaiting approval' : 'Not applicable', 'tone' => 'neutral'];
        }
        $payment = $action === 'settle';
        $done = $payment ? $run['settled_at'] !== null : $run['published_at'] !== null;
        $date = $payment ? $run['paid_on'] : $run['published_at'];
        return [
            'badge' => $payment ? ($done ? 'Reconciled' : 'Not recorded') : ($done ? 'Published' : 'Unpublished'),
            'tone' => $done ? 'success' : ($payment ? 'warning' : 'info'),
            'date' => $done && $date ? display_date(substr($date, 0, 10)) : '',
            'href' => site_url($this->path() . '/' . $run['id']) . '#delivery-' . $action,
        ];
    }

    public function proposal(string $path, ?array $snapshot, ?array $active, ?string $block, bool $canPrepare): array
    {
        $allowed = $snapshot !== null && $block === null && $active === null && $canPrepare;
        return [
            'path' => $path . '/final', 'back' => site_url($path), 'block' => $block,
            'existing' => $active === null ? null : site_url($this->path() . '/' . $active['id']),
            'total' => $snapshot === null ? [] : $this->totals($snapshot),
            'count' => $snapshot === null ? null : count($snapshot['people']),
            'primary' => $allowed ? ['label' => 'Submit final payroll', 'href' => '#submit-final-payroll', 'icon' => 'audit', 'editor' => true] : null,
            'form' => $allowed ? ['key' => bin2hex(random_bytes(16))] : [],
        ];
    }

    public function detail(array $run, array $snapshot, array $actions, array $query, bool $canExport, ?int $actorEmployee): array
    {
        $id = (int) $run['id'];
        $path = $this->path() . '/' . $id;
        $locked = $run['state'] === 'locked';
        $search = RecordQuery::search($query['q'] ?? null);
        $page = min(100000, RecordQuery::positiveId($query['page'] ?? null) ?? 1);
        $rows = [];
        foreach ($snapshot['people'] as $employee => $person) {
            $name = trim($person['name'] . ($person['number'] ? ' · ' . $person['number'] : ''));
            if ($search !== '' && mb_stripos("$name {$person['branch']}", $search) === false) {
                continue;
            }
            $links = [];
            if ($locked) {
                $links[] = ['label' => 'View payslip', 'href' => site_url("$path/payslip/$employee"), 'icon' => 'file', 'quiet' => true, 'newTab' => true];
                if ($actorEmployee !== (int) $employee) {
                    $links[] = ['label' => 'Record adjustment', 'href' => site_url("$path/adjustment/$employee"), 'icon' => 'edit', 'quiet' => true];
                }
            }
            $money = [];
            foreach (self::AMOUNTS as $field => $label) {
                $money[] = $this->money($person['money'][$field], $snapshot['currency']);
            }
            $rows[] = ['name' => $name, 'cells' => [['badge' => $person['branch']], ...$money], 'actions' => $links];
        }
        $editors = [];
        foreach ($actions as $action) {
            $editors[] = [
                'action' => $action, 'label' => self::ACTIONS[$action], 'href' => '#payroll-' . $action,
                'icon' => $action === 'publish' ? 'file' : 'audit', 'editor' => true, 'id' => 'payroll-' . $action,
            ];
        }
        $offset = ($page - 1) * 25;
        $visible = array_slice($rows, $offset, 25);
        $calculationPath = "organization/{$this->company}/payroll/drafts/{$run['draft_id']}/calculation/{$run['calculation_id']}";
        $secondary = [['label' => 'Saved calculation', 'href' => site_url($calculationPath), 'icon' => 'file']];
        if (PayrollMonthlyComparison::available($run)) {
            $secondary[] = $this->comparisonAction($path);
        }
        $delivery = [];
        if ($locked) {
            if ($canExport) {
                $secondary[] = ['label' => 'Export payroll register', 'href' => site_url("$path/register"), 'icon' => 'file'];
            }
            $permitted = array_column($editors, null, 'action');
            foreach (['settle' => 'Payment', 'publish' => 'Employee payslips'] as $key => $title) {
                $status = $this->deliveryStatus($run, $key);
                $note = match (true) {
                    $key === 'publish' && $run['published_at'] !== null => 'Employees can view their own payslips.',
                    $key === 'publish' && ! isset($permitted[$key]) => 'An authorized publisher must release these payslips.',
                    $key === 'publish' => 'Release payslips to every employee in this run.',
                    $run['settled_at'] !== null => 'Reference · ' . $run['payment_reference'],
                    $snapshot['totals']['net'] <= 0 => 'No positive net payment to record.',
                    ! isset($permitted[$key]) => 'An authorized payroll user must record the payment.',
                    default => 'Record the payment after confirming it with your bank.',
                };
                $delivery[] = [
                    'id' => 'delivery-' . $key, 'title' => $title, 'status' => $status, 'note' => $note,
                    'action' => $permitted[$key] ?? null, 'icon' => $key === 'publish' ? 'file' : 'audit',
                ];
            }
        }
        return [
            'path' => $path, 'back' => site_url($this->path()) . '?' . http_build_query(['month' => substr($run['month_start'], 0, 7)]),
            'title' => $this->month($run['month_start']) . ' · Run #' . $id,
            'state' => $this->runStatus($run['state']),
            'lockCount' => count($snapshot['people']), 'lockSelection' => $run['source_hash'] ?? '',
            'facts' => $this->facts($run, $snapshot), 'totals' => $this->totals($snapshot),
            'editors' => $editors, 'primary' => $locked ? null : ($editors[0] ?? null),
            'secondaryActions' => $locked ? $secondary : [...$secondary, ...array_slice($editors, 1)],
            'delivery' => $delivery,
            'today' => (new DateTimeImmutable('now', new DateTimeZone($snapshot['timezone'])))->format('Y-m-d'),
            'costs' => $locked ? $this->branchCosts($snapshot) : null,
            'search' => $search, 'pager' => ['page' => $page, 'more' => count($rows) > $offset + 25, 'filters' => ['q' => $search]],
            'collection' => [
                'key' => 'final-payroll-people', 'heading' => 'Payroll register', 'nameColumn' => 'Employee',
                'columns' => ['Home branch', ...array_values(self::AMOUNTS)], 'empty' => 'No employees match this search.',
                'meta' => count($visible) . ' on this page', 'rows' => $visible, 'readOnly' => ! $locked,
            ],
        ];
    }

    private function runStatus(string $state): array
    {
        return ['badge' => PayrollFinalRuns::STATES[$state], 'tone' => match ($state) {
            'locked' => 'success', 'pending', 'returned' => 'warning', default => 'neutral',
        }];
    }

    private function comparisonAction(string $path): array
    {
        return ['label' => 'Compare with previous month', 'href' => site_url("$path/compare"), 'icon' => 'audit', 'quiet' => true];
    }

    private function branchCosts(array $snapshot): array
    {
        $branches = [];
        foreach ($snapshot['people'] as $person) {
            $id = (int) $person['branchId'];
            $branches[$id] ??= [
                'name' => $person['branch'], 'people' => 0, 'gross' => 0, 'reimbursements' => 0, 'employer' => 0, 'net' => 0,
            ];
            $branches[$id]['people']++;
            foreach (['gross', 'reimbursements', 'employer', 'net'] as $field) {
                $branches[$id][$field] += $person['money'][$field];
            }
        }
        uasort($branches, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        $rows = [];
        foreach ($branches as $branch) {
            $cost = $branch['gross'] + $branch['reimbursements'] + $branch['employer'];
            $rows[] = ['name' => $branch['name'], 'cells' => [
                (string) $branch['people'], $this->money($branch['gross'], $snapshot['currency']),
                $this->money($branch['reimbursements'], $snapshot['currency']), $this->money($branch['employer'], $snapshot['currency']),
                $this->money($branch['net'], $snapshot['currency']), $this->money($cost, $snapshot['currency']),
            ]];
        }
        return [
            'key' => 'final-payroll-branch-costs', 'heading' => 'Payroll cost by home branch', 'nameColumn' => 'Recorded branch',
            'columns' => ['Employees', 'Gross earnings', 'Reimbursements', 'Employer contributions', 'Net pay', 'Employer payroll cost'],
            'rows' => $rows, 'readOnly' => true, 'empty' => 'This run has no branch costs.',
            'meta' => count($rows) === 1 ? '1 branch' : count($rows) . ' branches',
        ];
    }

    private function facts(array $run, array $snapshot): array
    {
        $facts = [
            'Calculation' => '#' . $run['calculation_id'], 'Attendance lock' => '#' . $snapshot['attendanceId'],
            'Prepared by' => $this->actor($run['prepared_by'], $run['prepared_at'], $snapshot['timezone']),
            'Submission reason' => $run['prepare_reason'],
        ];
        if ($run['decided_at'] !== null) {
            $facts['Decision by'] = $this->actor($run['decided_by'], $run['decided_at'], $snapshot['timezone']);
            $facts['Decision reason'] = $run['decision_reason'];
        }
        if ($run['published_at'] !== null) {
            $facts['Payslips released by'] = $this->actor($run['published_by'], $run['published_at'], $snapshot['timezone']);
        }
        if ($run['settled_at'] !== null) {
            $facts['Settlement recorded by'] = $this->actor($run['settled_by'], $run['settled_at'], $snapshot['timezone']);
            $facts['Payment date'] = display_date($run['paid_on']);
            $facts['Reconciliation reference'] = $run['payment_reference'];
            $facts['Settlement reason'] = $run['settle_reason'];
        } elseif ($run['state'] === 'locked') {
            $facts['Payment status'] = $snapshot['totals']['net'] === 0 ? 'No payout due' : 'Awaiting external reconciliation';
        }
        return $facts;
    }

    private function totals(array $snapshot): array
    {
        $result = [];
        foreach (self::AMOUNTS as $key => $label) {
            $result[$label] = $this->money($snapshot['totals'][$key], $snapshot['currency']);
        }
        return $result;
    }

    private function money(int $value, string $currency): string
    {
        return EmployeePayrollProfilePresenter::money($value, $currency);
    }

    private function month(string $day): string
    {
        return (new DateTimeImmutable($day))->format('F Y');
    }

    private function path(): string
    {
        return "organization/{$this->company}/payroll/final";
    }

    private function actor(int|string $id, string $time, string $zone): string
    {
        return 'Account #' . $id . ' · ' . (new DateTimeImmutable($time))->setTimezone(new DateTimeZone($zone))->format('d-m-Y, g:i a T');
    }
}
