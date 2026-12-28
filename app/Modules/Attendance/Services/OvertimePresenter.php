<?php

namespace App\Modules\Attendance\Services;

use App\Libraries\RecordQuery;
use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;

final class OvertimePresenter
{
    public function filters(mixed $search, mixed $status): array
    {
        $filters = RecordQuery::filters($search, $status, OvertimeRequests::STATUS);
        $filters['status'] = array_search($filters['status'], OvertimeRequests::STATUS, true) ?: '';
        return $filters;
    }

    public function directory(string $path, array $records, int $total, array $filters, int $page): array
    {
        $status = OvertimeRequests::STATUS[$filters['status']] ?? '';
        $query = $this->returnQuery($filters['q'], $status, $page);
        $rows = array_map(static fn (array $item): array => [
            'name' => $item['employee_name'], 'subtitle' => $item['branch_name'], 'cells' => [
                ['date' => $item['work_date']], AttendanceRegisterSummary::duration((int) $item['minutes']), self::statusCell($item['status']),
            ],
            'actions' => [['label' => 'View request', 'href' => site_url("$path/{$item['id']}") . $query, 'quiet' => true, 'compact' => true, 'icon' => 'file']],
        ], $records);
        $collection = [
            'key' => 'overtime', 'heading' => 'Overtime requests', 'nameColumn' => 'Employee',
            'columns' => ['Work date', 'Overtime', 'Status'], 'rows' => $rows, 'responsiveRows' => true,
            'meta' => RecordQuery::countLabel(count($rows), $total, 'request', 'requests'), 'empty' => 'No overtime requests match this view.',
        ];
        $search = [
            'path' => $path, 'label' => 'Employee or work date', 'q' => $filters['q'], 'status' => $status,
            'statuses' => array_values(OvertimeRequests::STATUS), 'resetUrl' => site_url($path),
            'activeCount' => (int) ($filters['q'] !== '') + (int) ($status !== ''),
        ];
        $pager = ['page' => $page, 'more' => $page * 30 < $total, 'filters' => array_filter(['q' => $filters['q'], 'status' => $status])];
        $tabs = RecordQuery::statusTabs($path, ['' => 'All requests'] + array_combine(OvertimeRequests::STATUS, OvertimeRequests::STATUS), $status, $filters['q']);
        return compact('collection', 'search', 'pager', 'tabs');
    }

    public function returnQuery(string $search, string $status, int $page): string
    {
        $filters = array_filter(['q' => $search, 'status' => $status], static fn (string $value): bool => $value !== '');
        $filters += $page > 1 ? ['page' => $page] : [];
        return $filters === [] ? '' : '?' . http_build_query($filters);
    }

    public function detail(array $record, array $actions): array
    {
        $facts = [
            'Employee' => $record['employee_name'], 'Branch' => $record['branch_name'], 'Work date' => display_date($record['work_date']),
            'Requested overtime' => AttendanceRegisterSummary::duration((int) $record['minutes']),
            'Completed attendance at review' => $record['recorded_minutes'] === null ? null
                : AttendanceRegisterSummary::duration((int) $record['recorded_minutes']),
        ];
        if ($record['amount_minor'] !== null) {
            $facts += [
                'Payroll amount' => EmployeePayrollProfilePresenter::money((int) $record['amount_minor'], $record['currency']),
                'Payroll input status' => ucfirst($record['payroll_state']),
            ];
        }
        $canPay = in_array('payroll', $actions, true);
        $decisions = array_intersect_key(['approve' => 'Approve overtime', 'decline' => 'Decline overtime'], array_flip($actions));
        return compact('decisions', 'canPay') + [
            'facts' => array_filter($facts, static fn ($value): bool => $value !== null),
            'status' => self::statusCell($record['status']), 'revision' => (string) $record['revision'],
            'contextLabel' => $record['employee_name'] . ' · ' . display_date($record['work_date']),
            'notes' => array_filter(['Request reason' => $record['reason']]),
            'reviewNote' => $record['decision_reason'],
            'primaryRecordAction' => $actions === [] ? null : [
                'label' => $canPay ? 'Send to payroll' : 'Review overtime', 'href' => '#overtime-action', 'editor' => true, 'icon' => 'edit',
            ],
        ];
    }

    private static function statusCell(string $status): array
    {
        return ['badge' => OvertimeRequests::STATUS[$status], 'tone' => match ($status) {
            'pending' => 'warning', 'approved' => 'success', 'declined' => 'danger', default => 'info',
        }];
    }
}
