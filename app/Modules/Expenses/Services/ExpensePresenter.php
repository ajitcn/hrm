<?php

namespace App\Modules\Expenses\Services;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Expenses\Models\ExpenseClaimModel;
use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;
use DateTimeImmutable;
use DateTimeZone;

final class ExpensePresenter
{
    private const TONES = [
        'draft' => 'neutral', 'pending' => 'warning', 'returned' => 'warning', 'approved' => 'success',
        'declined' => 'danger', 'withdrawn' => 'neutral', 'paid' => 'success', 'payroll' => 'info',
    ];

    public function filters(array $query, bool $team): array
    {
        $filters = RecordQuery::filters($query['q'] ?? null, $query['status'] ?? null, ExpenseClaims::STATUSES);
        $filters['status'] = array_search($filters['status'], ExpenseClaims::STATUSES, true) ?: '';
        return $filters + [
            'branch' => $team ? (string) (RecordQuery::positiveId($query['branch'] ?? null) ?? '') : '',
            'spent_from' => $this->filterDate($query['spent_from'] ?? null),
            'spent_to' => $this->filterDate($query['spent_to'] ?? null),
        ];
    }

    private function filterDate(mixed $date): string
    {
        return is_string($date) && AttendanceDates::validDate($date) && $date >= '1000-01-01' ? $date : '';
    }

    private function parameters(array $filters): array
    {
        $filters['status'] = ExpenseClaims::STATUSES[$filters['status']] ?? '';
        return array_filter($filters, static fn (string $value): bool => $value !== '');
    }

    public function query(array $filters, int $page): string
    {
        $params = $this->parameters($filters) + ($page > 1 ? ['page' => $page] : []);
        return $params === [] ? '' : '?' . http_build_query($params);
    }

    public function directory(string $path, array $records, array $counts, array $filters, int $page, array $branches, bool $team): array
    {
        $suffix = $this->query($filters, $page);
        $rows = array_map(static function (array $claim) use ($path, $suffix): array {
            $amount = EmployeePayrollProfilePresenter::money((int) $claim['total_minor'], $claim['currency']);
            $badge = self::badge($claim['status']);
            $employee = $claim['employee_name'];
            $branch = $claim['branch_name'];
            return [
                'name' => $claim['title'], 'reference' => self::reference((int) $claim['id']),
                'href' => site_url("$path/{$claim['id']}") . $suffix,
                'cells' => [compact('employee', 'branch'), $amount, $badge],
            ] + compact('employee', 'branch', 'amount', 'badge');
        }, $records);
        $total = $filters['status'] === '' ? array_sum($counts) : (int) ($counts[$filters['status']] ?? 0);
        $collection = [
            'key' => 'expense-claims', 'heading' => 'Expense register', 'nameColumn' => 'Claim',
            'columns' => ['Employee and branch', 'Total', 'Status'], 'rows' => $rows,
            'identityView' => 'App\Modules\Expenses\Views\claim_identity',
            'cardView' => 'App\Modules\Expenses\Views\claim_card',
            'cellViews' => ['App\Modules\Expenses\Views\claim_employee'],
            'meta' => RecordQuery::countLabel(count($rows), $total, 'claim', 'claims'),
            'empty' => 'No claims match this view.', 'responsiveRows' => true, 'readOnly' => true,
        ];
        $status = ExpenseClaims::STATUSES[$filters['status']] ?? '';
        $params = $this->parameters($filters);
        $selects = [];
        if ($branches !== []) {
            $options = [];
            foreach ($branches as $branch) {
                $options[$branch['id']] = $branch['name'] . ($branch['archived_at'] === null ? '' : ' · Archived');
            }
            $selects['branch'] = ['label' => 'Branch', 'placeholder' => 'All branches', 'options' => $options, 'value' => $filters['branch']];
        }
        $statuses = $team ? array_diff_key(ExpenseClaims::STATUSES, ['draft' => true]) : ExpenseClaims::STATUSES;
        $search = [
            'path' => $path, 'label' => 'Claim title, employee, or claim ID', 'placeholder' => 'e.g. EXP-123', 'q' => $filters['q'], 'status' => $status,
            'statuses' => array_values($statuses), 'resetUrl' => site_url($path), 'selects' => $selects,
            'activeCount' => count($params), 'dates' => [
                'spent_from' => ['label' => 'Expense date from', 'value' => $filters['spent_from'], 'min' => '1000-01-01'],
                'spent_to' => ['label' => 'Expense date to', 'value' => $filters['spent_to'], 'min' => '1000-01-01'],
            ],
        ];
        $pager = ['page' => $page, 'more' => $page * ExpenseClaimModel::PAGE_SIZE < $total, 'filters' => $params];
        $statusTabs = [];
        foreach (['' => 'All claims'] + $statuses as $value => $label) {
            $statusTabs[] = ['label' => $label, 'current' => $value === $filters['status'],
                'href' => site_url($path) . $this->query(['status' => $value] + $filters, 1),
                'count' => $value === '' ? array_sum($counts) : (int) ($counts[$value] ?? 0)];
        }
        return compact('collection', 'search', 'pager', 'statusTabs');
    }

    private static function reference(int $id): string
    {
        return 'EXP-' . $id;
    }

    public function detail(array $claim, array $lines, array $events, string $path, array $actions, bool $canDownload = true): array
    {
        $money = static fn ($minor): string => EmployeePayrollProfilePresenter::money((int) $minor, $claim['currency']);
        $facts = [
            'Employee' => $claim['employee_name'], 'Branch' => $claim['branch_name'],
            'Field duty' => $claim['duty_title'], 'Paid on' => $claim['paid_on'] === null ? null : display_date($claim['paid_on']),
            'Payment reference' => $claim['payment_reference'],
            'Payroll input' => $claim['payroll_reference'],
            'Payroll review status' => $claim['payroll_state'] === null ? null : ucfirst($claim['payroll_state']),
        ];
        $rows = array_map(static fn (array $line): array => [
            'id' => (int) $line['id'], 'description' => $line['description'], 'spentOn' => display_date($line['spent_on']),
            'category' => ExpenseClaims::CATEGORIES[$line['category']], 'amount' => $money($line['amount_minor']),
            'receipt' => $canDownload && (bool) $line['has_receipt'] ? site_url("$path/items/{$line['id']}/receipt") : null,
        ], $lines);
        $zone = new DateTimeZone($claim['timezone']);
        $history = array_map(static fn (array $event): array => [
            'label' => ExpenseClaims::LABELS[$event['action']], 'reason' => $event['reason'],
            'date' => (new DateTimeImmutable($event['created_at'], new DateTimeZone('UTC')))->setTimezone($zone)->format('d-m-Y, H:i T'),
            'iso' => $event['created_at'],
        ], $events);
        $controls = [
            'canAdd' => in_array('add_item', $actions, true), 'canRemove' => in_array('remove_item', $actions, true),
            'canPay' => in_array('pay', $actions, true), 'canSendToPayroll' => in_array('payroll', $actions, true),
        ];
        $transitions = array_intersect_key([
            'submit' => 'Submit for review', 'withdraw' => 'Withdraw claim', 'approve' => 'Approve claim',
            'return' => 'Request changes', 'decline' => 'Decline claim',
        ], array_flip($actions));
        if ($rows === []) {
            unset($transitions['submit']);
        }
        $decision = match (true) {
            isset($transitions['submit']) => 'Submit claim',
            isset($transitions['withdraw']) => 'Withdraw claim',
            $transitions !== [] => 'Review claim',
            default => '',
        };
        $available = [];
        if ($decision !== '') {
            $available[] = ['label' => $decision, 'href' => '#expense-decision', 'icon' => 'audit'];
        }
        if ($controls['canAdd']) {
            $add = ['label' => 'Add expense item', 'href' => '#expense-item', 'icon' => 'plus'];
            if (isset($transitions['submit'])) {
                $available[] = $add;
            } else {
                array_unshift($available, $add);
            }
        }
        if ($controls['canPay']) {
            $available[] = ['label' => 'Record payment', 'href' => '#expense-payment', 'icon' => 'edit'];
        }
        if ($controls['canSendToPayroll']) {
            $available[] = ['label' => 'Send to payroll', 'href' => '#expense-payroll', 'icon' => 'file'];
        }
        $available = array_map(static fn (array $action): array => $action + ['editor' => true], $available);
        $primaryRecordAction = array_shift($available);
        $secondaryRecordActions = $available;
        $receiptCount = $canDownload ? count(array_filter(array_column($rows, 'receipt'))) : null;
        $itemRows = array_map(static function (array $row) use ($controls, $canDownload): array {
            $actions = [];
            if ($row['receipt'] !== null) {
                $actions[] = ['label' => 'Download receipt', 'href' => $row['receipt'], 'icon' => 'file', 'quiet' => true];
            }
            if ($controls['canRemove']) {
                $actions[] = ['label' => 'Remove', 'href' => '#expense-remove-' . $row['id'], 'editor' => true, 'icon' => 'archive', 'quiet' => true];
            }
            $receiptStatus = $canDownload ? ($row['receipt'] === null
                ? ['badge' => 'No receipt', 'tone' => 'neutral']
                : ['badge' => 'Receipt attached', 'tone' => 'success']) : null;
            return [
                'name' => $row['description'], 'cells' => [
                    $row['spentOn'], $row['category'], $row['amount'], ...($receiptStatus === null ? [] : [$receiptStatus]),
                ],
                'actions' => $actions, 'receiptStatus' => $receiptStatus,
            ] + $row;
        }, $rows);
        $singleDecision = count($transitions) === 1 ? array_key_first($transitions) : null;
        return compact('rows', 'history', 'controls', 'transitions', 'primaryRecordAction', 'secondaryRecordActions', 'singleDecision') + [
            'facts' => array_filter($facts, static fn ($value): bool => $value !== null),
            'status' => self::badge($claim['status']), 'categories' => ExpenseClaims::CATEGORIES,
            'reference' => self::reference((int) $claim['id']), 'total' => $money($claim['total_minor']),
            'itemCount' => count($itemRows), 'receiptCount' => $receiptCount,
            'today' => (new DateTimeImmutable('today', $zone))->format('Y-m-d'),
            'requiresDecisionReason' => $transitions !== [] && ! isset($transitions['submit']),
            'itemCollection' => [
                'key' => 'expense-claim-items', 'heading' => 'Expense items', 'nameColumn' => 'Description',
                'columns' => ['Date', 'Category', 'Amount', ...($canDownload ? ['Receipt'] : [])],
                'rows' => $itemRows, 'responsiveRows' => true,
                'cardView' => 'App\Modules\Expenses\Views\item_card',
                'empty' => 'No items have been added to this claim.', 'meta' => count($itemRows) . ' on this claim',
                'readOnly' => array_filter(array_column($itemRows, 'actions')) === [],
            ],
        ];
    }

    private static function badge(string $status): array
    {
        return ['badge' => ExpenseClaims::STATUSES[$status], 'tone' => self::TONES[$status]];
    }
}
