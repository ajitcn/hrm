<?php

namespace App\Modules\Payroll\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;
use DateTimeZone;

final class PayrollDraftCalculationPresenter
{
    private const VIEWS = ['employees' => 'Employee calculations', 'lines' => 'Calculation lines'];
    private const STATES = ['calculated' => 'Calculated', 'blocked' => 'Needs review', 'excluded' => 'Excluded'];
    private const KINDS = ['fixed' => 'Fixed earning', 'variable' => 'One-time earning', 'reimbursement' => 'Reimbursement', 'deduction' => 'Deduction'];
    private const EARNINGS = ['fixed' => 'Prorated fixed pay', 'variable' => 'One-time earnings'];
    private const AMOUNTS = ['gross' => 'Draft gross earnings', 'reimbursements' => 'Reimbursements'];
    private const BALANCE = ['deductions' => 'Approved deductions', 'beforeStatutory' => 'Balance before statutory deductions'];
    private string $path;

    public function __construct(private int $companyId, private int $draftId)
    {
        $this->path = "organization/$companyId/payroll/drafts/$draftId/calculation";
    }

    public function filters(array $input, bool $saved): array
    {
        $requested = $input['view'] ?? '';
        $view = is_string($requested) && (isset(self::VIEWS[$requested]) || (! $saved && $requested === 'history')) ? $requested : 'employees';
        $status = $input['state'] ?? '';
        return [
            'view' => $view, 'q' => $view === 'history' ? '' : RecordQuery::search($input['q'] ?? null),
            'state' => $view === 'employees' && is_string($status) && isset(self::STATES[$status]) ? $status : '',
            'page' => min(100000, RecordQuery::positiveId($input['page'] ?? null) ?? 1),
        ];
    }

    public function workspace(
        array $draft, array $filters, ?array $preview, array $history, ?array $existing, ?string $block, ?array $saved = null,
    ): array {
        $base = "organization/{$this->companyId}/payroll/drafts/{$this->draftId}";
        $path = $saved === null ? $this->path : $this->path . '/' . $saved['id'];
        $views = self::VIEWS + ($saved === null ? ['history' => 'Saved calculations'] : []);
        $tabs = [];
        foreach ($views as $key => $label) {
            $tabs[] = ['label' => $label, 'active' => $key === $filters['view'], 'url' => site_url($path) . '?view=' . $key];
        }
        $collection = match ($filters['view']) {
            'lines' => $this->lines($preview, $filters['q']),
            'history' => $this->history($history),
            default => $this->employees($preview, $filters),
        };
        $offset = $filters['view'] === 'history' ? 0 : ($filters['page'] - 1) * 25;
        $more = count($collection['rows']) > $offset + 25;
        $collection['rows'] = array_slice($collection['rows'], $offset, 25);
        $collection['meta'] = count($collection['rows']) . ' on this page';
        $counts = $preview['counts'] ?? [];
        $complete = $preview !== null && $counts['blocked'] === 0 && $counts['calculated'] > 0;
        $hasBalance = isset($preview['totals']['beforeStatutory']);
        $canSave = $complete && $saved === null && $existing === null;
        $month = (new DateTimeImmutable($draft['month_start']))->format('F Y');
        $lockUrl = $preview === null ? site_url("$base/attendance")
            : site_url("organization/{$this->companyId}/payroll/drafts/{$preview['attendanceDraftId']}/attendance") . '?version=' . $preview['attendanceVersion'];

        return [
            'title' => "$month · Draft {$draft['revision']}",
            'status' => $saved !== null ? 'Saved calculation' : ($preview !== null ? 'Live preview' : null),
            'draftUrl' => site_url($base), 'lockUrl' => $lockUrl, 'previewUrl' => $saved === null ? null : site_url($this->path),
            'savedUrl' => $existing === null ? null : site_url($this->path . '/' . $existing['id']),
            'primary' => $canSave ? ['label' => 'Save calculation draft', 'href' => '#save-earnings-draft', 'icon' => 'plus', 'editor' => true] : null,
            'capture' => null, 'block' => $block, 'counts' => $counts, 'money' => $complete ? $this->totals($preview) : [],
            'hasBalance' => $hasBalance,
            'recordedAt' => $saved === null ? null : (new DateTimeImmutable($saved['recorded_at']))
                ->setTimezone(new DateTimeZone($preview['timezone']))->format('d-m-Y, g:i a T'),
            'reason' => $saved['reason'] ?? null,
            'path' => $path, 'postPath' => $this->path, 'tabs' => $tabs, 'collection' => $collection,
            'filter' => $filters, 'states' => self::STATES, 'filterCount' => (int) ($filters['q'] !== '') + (int) ($filters['state'] !== ''),
            'pager' => ['page' => $filters['page'], 'more' => $more, 'filters' => array_diff_key($filters, ['page' => true])],
        ];
    }

    private function employees(?array $preview, array $filters): array
    {
        $amountColumns = isset($preview['totals']['beforeStatutory']) ? self::AMOUNTS + self::BALANCE : self::EARNINGS + self::AMOUNTS;
        $rows = [];
        foreach ($preview['rows'] ?? [] as $row) {
            $name = $this->name($row);
            if (mb_stripos("$name {$row['branch']}", $filters['q']) === false
                || ($filters['state'] !== '' && $filters['state'] !== $row['state'])) {
                continue;
            }
            $totals = array_map(
                fn (string $key): string => isset($row['totals'][$key]) ? $this->money($row['totals'][$key], $preview['currency']) : '',
                array_keys($amountColumns),
            );
            $days = $row['payableUnits'] === null ? '' : PayrollAttendanceDays::label($row['payableUnits'])
                . ' / ' . PayrollAttendanceDays::label($preview['denominator']);
            $rows[] = [
                'name' => $name, 'cells' => [
                    ['badge' => $row['branch']], $days, ...$totals,
                    $row['checks'] ?: ['badge' => self::STATES[$row['state']], 'active' => $row['state'] === 'calculated'],
                ],
            ];
        }
        return [
            'key' => 'payroll-calc-employees', 'heading' => 'Employee calculations', 'nameColumn' => 'Employee', 'readOnly' => true,
            'columns' => ['Home branch', 'Payable / calendar days', ...array_values($amountColumns), 'Status'],
            'rows' => $rows, 'empty' => 'No calculations match this view.',
        ];
    }

    private function lines(?array $preview, string $q): array
    {
        $rows = [];
        foreach ($preview['rows'] ?? [] as $person) {
            $name = $this->name($person);
            foreach ($person['lines'] as $line) {
                if (mb_stripos("$name {$line['label']} {$line['reference']}", $q) === false) {
                    continue;
                }
                $rows[] = [
                    'name' => $name,
                    'cells' => [
                        $line['label'], ['badge' => self::KINDS[$line['kind']]], $this->money($line['base'], $preview['currency']),
                        $this->money($line['amount'], $preview['currency']), $line['reference'],
                    ],
                ];
            }
        }
        return [
            'key' => 'payroll-calc-lines', 'heading' => 'Calculation lines', 'nameColumn' => 'Employee', 'readOnly' => true,
            'columns' => ['Component', 'Type', 'Source amount', 'Draft amount', 'Source period or reference'],
            'rows' => $rows, 'empty' => 'No calculation lines match this view.',
        ];
    }

    private function history(array $history): array
    {
        $rows = [];
        foreach ($history as $record) {
            $rows[] = [
                'name' => 'Calculation #' . $record['id'],
                'cells' => [$record['recorded_at'], 'Account #' . $record['prepared_by'], $record['reason']],
                'actions' => [[
                    'label' => 'Open calculation', 'href' => site_url($this->path . '/' . $record['id']),
                    'icon' => 'file', 'quiet' => true, 'compact' => true,
                ]],
            ];
        }
        return [
            'key' => 'payroll-calc-history', 'heading' => 'Saved calculations', 'nameColumn' => 'Calculation',
            'columns' => ['Saved at (UTC)', 'Prepared by', 'Reason'], 'rows' => $rows, 'empty' => 'No calculations have been saved for this draft.',
        ];
    }

    private function totals(array $preview): array
    {
        $totals = [];
        foreach (self::EARNINGS + self::AMOUNTS + self::BALANCE as $key => $label) {
            if (isset($preview['totals'][$key])) {
                $totals[$label] = $this->money($preview['totals'][$key], $preview['currency']);
            }
        }
        return $totals;
    }

    private function name(array $row): string
    {
        return $row['number'] ? "{$row['name']} · {$row['number']}" : $row['name'];
    }

    private function money(int $value, string $currency): string
    {
        return EmployeePayrollProfilePresenter::money($value, $currency);
    }
}
