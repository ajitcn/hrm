<?php

namespace App\Modules\Payroll\Services;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Services\AttendanceMonthReview;
use App\Modules\Attendance\Services\AttendanceRegisterSummary;
use App\Modules\Attendance\Services\ContractWorkday;

final class PayrollAttendancePresenter
{
    private const VIEWS = ['exceptions' => 'Exceptions', 'lines' => 'All employees', 'branches' => 'Branch evidence', 'history' => 'Lock history'];
    private const SHEET_ACTIONS = [
        'open' => ['Open worksheet', 'plus'],
        'lock' => ['Lock payroll attendance', 'key'],
        'restart' => ['Restart review cycle', 'edit'],
        'reopen' => ['Reopen attendance lock', 'edit'],
    ];
    private const LINE_ACTIONS = [
        'submit' => ['Save for review', 'edit'], 'approve' => ['Approve attendance', 'audit'], 'return' => ['Return line', 'edit'],
    ];

    private string $path;

    public function __construct(private int $companyId, int $draftId)
    {
        $this->path = "organization/$companyId/payroll/drafts/$draftId/attendance";
    }

    public static function filters(array $input): array
    {
        $view = $input['view'] ?? '';
        return [
            'q' => RecordQuery::search($input['q'] ?? null),
            'view' => is_string($view) && isset(self::VIEWS[$view]) ? $view : 'exceptions',
            'page' => min(100000, RecordQuery::positiveId($input['page'] ?? null) ?? 1),
        ];
    }

    public function workbook(
        array $draft, array $snapshot, ?array $sheet, array $lines, array $history, array $evidence, array $filters,
        ?int $archived, bool $filed, ?int $other, bool $canReview, ?array $queue = null,
    ): array {
        $baseline = $sheet === null ? null : json_decode($sheet['evidence_json'], true, flags: JSON_THROW_ON_ERROR);
        $stale = $archived === null && $sheet !== null && ($evidence['block'] !== null || ! hash_equals($baseline['hash'], $evidence['hash']));
        $locked = $sheet !== null && $sheet['active_slot'] !== null;
        $approved = count(array_filter($lines, static fn (array $row): bool => ($row['state'] ?? 'approved') === 'approved'));
        $total = count($snapshot['people']);
        $actions = [];
        if ($archived === null && ! $filed) {
            if ($sheet === null && $evidence['block'] === null && $total > 0) {
                $actions[] = 'open';
            } elseif ($locked && $canReview) {
                $actions[] = 'reopen';
            } elseif ($sheet !== null && ! $locked && $evidence['block'] === null) {
                if (! $stale && $canReview && $approved === $total && $other === null) {
                    $actions[] = 'lock';
                }
                $actions[] = 'restart';
            }
        }
        $actions = $this->actions($actions, self::SHEET_ACTIONS, 'sheet');
        $params = $archived === null ? [] : ['version' => (string) $archived];
        $tabs = $batchActions = $exceptions = [];
        if ($queue !== null) {
            foreach ($queue['exceptions'] as $key => $issue) {
                $exceptions[$key] = $snapshot['people'][$key];
                $exceptions[$key]['checks'] = [$issue];
            }
            foreach (['approve' => 'Approve all eligible', 'prepare' => 'Calculate remaining'] as $key => $label) {
                if ($queue[$key]) {
                    $batchActions[] = [
                        'label' => $label . ' (' . count($queue[$key]) . ')', 'icon' => 'audit', 'editor' => true,
                        'key' => $key . '_all', 'href' => '#sheet-' . $key . '_all',
                    ];
                }
            }
        } elseif ($filters['view'] === 'exceptions') {
            $filters['view'] = 'lines';
        }
        foreach (self::VIEWS as $key => $label) {
            if ($key === 'exceptions') {
                if ($queue === null) {
                    continue;
                }
                $label .= ' (' . count($exceptions) . ')';
            }
            $tabs[] = ['label' => $label, 'active' => $filters['view'] === $key, 'url' => $this->url($this->path, $params + ['view' => $key])];
        }
        $collection = match ($filters['view']) {
            'exceptions' => [
                'heading' => 'Exceptions to review', 'empty' => $filters['q'] ? 'No matching exceptions.' : 'No exceptions to review.',
            ] + $this->lines($exceptions, $lines, true, null, $filters['q'], true),
            'branches' => $this->branches($evidence['branches'], substr($snapshot['month'], 0, 7), $filters['q']),
            'history' => $this->history($history, $filters['q']),
            default => $this->lines($snapshot['people'], $lines, $sheet !== null, $archived, $filters['q']),
        };
        $offset = ($filters['page'] - 1) * 25;
        $more = count($collection['rows']) > $offset + 25;
        $collection['rows'] = array_slice($collection['rows'], $offset, 25);
        $collection['meta'] = count($collection['rows']) . ' on this page';
        return [
            'batchPeople' => $queue === null ? [] : array_map(static fn ($key) => [
                'name' => trim($snapshot['people'][$key]['number'] . ' ' . $snapshot['people'][$key]['name']),
                'branch' => $snapshot['people'][$key]['branch'],
                'days' => PayrollAttendanceDays::label($lines[$key]['payable_units']),
            ], array_keys($queue['approve'])),
            'queue' => $queue, 'batchActions' => $batchActions,
            'tone' => match (true) {
                $stale, $evidence['block'] !== null => 'danger',
                $locked, $archived !== null => 'success',
                $sheet === null => 'warning',
                default => 'info',
            },
            'progress' => $total > 0 ? (int) floor(100 * $approved / $total) : 0,
            'remaining' => max(0, $total - $approved),
            'employeesUrl' => $this->url($this->path, $params + ['view' => 'lines']),
            'exceptionsUrl' => $this->url($this->path, $params + ['view' => 'exceptions']),
            'exceptionCount' => count($exceptions),
            'title' => display_month(substr($snapshot['month'], 0, 7)) . " · Draft {$draft['revision']}",
            'status' => $archived !== null ? "Lock version $archived" : ($locked ? 'Locked' : ($sheet === null ? 'Worksheet pending' : 'In reconciliation')),
            'cycle' => (int) ($sheet['cycle'] ?? 0), 'version' => (int) ($sheet['version'] ?? 0),
            'approved' => $approved, 'total' => $total, 'stale' => $stale, 'block' => $evidence['block'], 'filed' => $filed,
            'other' => $other === null ? null : site_url("organization/{$this->companyId}/payroll/drafts/$other/attendance"),
            'actions' => $actions, 'primary' => $actions[0] ?? null, 'tabs' => $tabs, 'collection' => $collection,
            'path' => $this->path, 'draftUrl' => site_url("organization/{$this->companyId}/payroll/drafts/{$draft['id']}"),
            'calculationUrl' => $locked && ! $stale && $archived === null
                ? site_url("organization/{$this->companyId}/payroll/drafts/{$draft['id']}/calculation") : null,
            'currentUrl' => $archived === null ? null : site_url($this->path), 'params' => $params + ['view' => $filters['view']],
            'q' => $filters['q'], 'reset' => $this->url($this->path, $params + ['view' => $filters['view']]),
            'pager' => ['page' => $filters['page'], 'more' => $more, 'filters' => $params + ['view' => $filters['view'], 'q' => $filters['q']]],
        ];
    }

    public function line(
        string $key, array $person, array $snapshot, array $sheet, ?array $latest, array $history,
        array $keys, ?int $version, array $offDays = [], array $hours = [], array $issues = [], array $suggested = [],
        array $leaveReview = [],
    ): array
    {
        $month = AttendanceMonthReview::start(substr($snapshot['month'], 0, 7), $snapshot['timezone']);
        $values = $latest === null ? $suggested : json_decode($latest['day_codes'] ?? 'null', true, flags: JSON_THROW_ON_ERROR);
        $calendar = [];
        $minutes = [];
        for ($day = 1; $day <= (int) $month->format('t'); $day++) {
            $code = $values[$day] ?? '';
            $rule = $hours[$day] ?? null;
            $editorCode = isset($offDays[$day]) && in_array($code, ['', 'paid'], true) ? 'weekly_off' : $code;
            $options = null;
            if ($rule !== null) {
                if ($code !== 'outside') {
                    foreach ($rule['comparison'] ?? [] as $measure => $value) {
                        $minutes[$measure] = ($minutes[$measure] ?? 0) + $value;
                    }
                }
                $editorCode = $code === 'outside' ? $code : PayrollAttendanceDays::hoursCode($rule, $code);
                $options = [$rule['code'], 'outside'];
                if ($rule['leave']) {
                    $options[] = PayrollAttendanceDays::hoursCode($rule, 'leave_half');
                }
            }
            $calendar[] = [
                'day' => $day, 'label' => $month->setDate((int) $month->format('Y'), (int) $month->format('m'), $day)->format('D j'),
                'code' => $code, 'status' => PayrollAttendanceDays::LABELS[$code] ?? '',
                'isWeeklyOff' => isset($offDays[$day]),
                'reviewLeave' => isset($leaveReview[$day]),
                'editorCode' => isset($leaveReview[$day]) && $code === '' ? '' : $editorCode, 'hoursOptions' => $options,
                'hoursLabel' => $rule === null ? ($issues[$day] ?? null) : $rule['status'] . ' · '
                    . AttendanceRegisterSummary::duration($rule['minutes'])
                    . (isset($rule['comparison']) ? ' · ' . ContractWorkday::summary($rule['comparison']) : '')
                    . ($rule['leave'] ? ' · Approved half-day leave' : ''),
            ];
        }
        $actions = $this->actions($keys, self::LINE_ACTIONS, 'line');
        $comparison = [];
        foreach (['target' => 'Target hours', 'worked' => 'Worked hours', 'shortfall' => 'Shortfall', 'extra' => 'Extra hours'] as $keyName => $label) {
            if (isset($minutes[$keyName])) {
                $comparison[$label] = AttendanceRegisterSummary::duration($minutes[$keyName]);
            }
        }
        return [
            'comparison' => $comparison, 'hoursIssues' => array_unique($issues),
            'name' => $person['name'], 'branch' => $person['branch'], 'month' => $month->format('F Y'), 'joined' => $person['joined'],
            'checks' => $person['checks'], 'isDraft' => $person['draft'], 'calendar' => $calendar, 'codes' => PayrollAttendanceDays::LABELS,
            'excluded' => $latest !== null && $latest['day_codes'] === null, 'status' => $this->statusCell($latest['state'] ?? null),
            'totals' => $latest === null ? [] : $this->totals($latest),
            'cycle' => (string) $sheet['cycle'], 'revision' => (string) ($latest['revision'] ?? 0),
            'primary' => $actions[0] ?? null, 'actions' => $actions,
            'url' => $this->path . '/people/' . rawurlencode($key), 'back' => $this->url($this->path, $version === null ? [] : ['version' => $version]),
            'source' => $this->url("organization/{$this->companyId}/attendance/month-end", [
                'branch' => $person['branchId'], 'month' => $month->format('Y-m'),
            ]),
            'history' => array_map(fn (array $row): array => [
                'title' => "Cycle {$row['cycle']} · Revision {$row['revision']} · " . $this->label($row['state']),
                'actor' => 'Account #' . $row['actor_id'], 'reason' => $row['reason'], 'recorded' => $row['recorded_at'],
            ], $history),
        ];
    }

    private function lines(array $people, array $lines, bool $opened, ?int $version, string $q, bool $exceptions = false): array
    {
        $rows = [];
        foreach ($people as $key => $person) {
            if (mb_stripos($person['name'] . ' ' . $person['number'] . ' ' . $person['branch'], $q) === false) {
                continue;
            }
            $line = $lines[$key] ?? null;
            $state = $line === null ? null : ($line['state'] ?? 'approved');
            $totals = $line === null ? ['', '', '', ''] : array_values($this->totals($line));
            $rows[] = [
                'name' => $person['name'],
                'subtitle' => ($person['number'] ? $person['number'] . ' · ' : '') . $person['branch'],
                'cells' => $exceptions ? [
                    implode(' · ', $person['checks']), $this->statusCell($state),
                ] : [
                    $this->statusCell($state), ...$totals, $person['checks'],
                ],
                'actions' => $opened ? [$this->link($exceptions ? 'Review' : 'Open line', $this->url($this->path . '/people/' . rawurlencode($key), $version === null ? [] : ['version' => $version]))] : [],
            ];
        }
        return [
            'key' => 'payroll-attendance-lines', 'heading' => 'Employee reconciliation', 'nameColumn' => 'Employee',
            'columns' => $exceptions ? ['Needs attention', 'Status'] : ['Review', 'Eligible days', 'Unpaid leave', 'Unpaid absence', 'Payable days', 'Input checks'],
            'rows' => $rows, 'readOnly' => ! $opened, 'empty' => 'No employees match this filter.',
        ];
    }

    private function branches(array $branches, string $month, string $q): array
    {
        $rows = [];
        foreach ($branches as $branch) {
            if (mb_stripos($branch['name'], $q) === false) {
                continue;
            }
            $url = $this->url("organization/{$this->companyId}/attendance/month-end", ['branch' => $branch['id'], 'month' => $month]);
            $rows[] = [
                'name' => $branch['name'], 'cells' => [
                    ['badge' => PayrollAttendanceEvidence::label($branch['status']),
                        'tone' => PayrollAttendanceEvidence::verified($branch['status']) ? 'success'
                            : ($branch['status'] === 'No recorded activity' ? 'info' : 'warning')],
                    (string) ($branch['receiptRevision'] ?? ''),
                ], 'actions' => [$this->link('Open branch review', $url)],
            ];
        }
        return [
            'key' => 'payroll-attendance-branches', 'heading' => 'Branch attendance evidence', 'nameColumn' => 'Branch',
            'columns' => ['Evidence check', 'Review revision'], 'rows' => $rows, 'empty' => 'No branch evidence matches this filter.',
        ];
    }

    private function history(array $history, string $q): array
    {
        $rows = [];
        foreach ($history as $item) {
            $name = 'Version ' . $item['version'];
            if (mb_stripos($name . ' ' . $item['action'] . ' ' . $item['reason'], $q) === false) {
                continue;
            }
            $rows[] = [
                'name' => $name, 'cells' => [
                    ['badge' => ucfirst($item['action']), 'tone' => match ($item['action']) {
                        'locked' => 'success',
                        'reopened', 'restarted' => 'warning',
                        default => 'info',
                    }], (string) $item['cycle'], 'Account #' . $item['actor_id'],
                    $item['reason'], $item['recorded_at'],
                ],
                'actions' => $item['action'] === 'locked' ? [$this->link('View lock', $this->url($this->path, ['version' => $item['version']]))] : [],
            ];
        }
        return [
            'key' => 'payroll-attendance-history', 'heading' => 'Attendance lock history', 'nameColumn' => 'Version',
            'columns' => ['Action', 'Review cycle', 'Recorded by', 'Reason', 'Recorded at (UTC)'], 'rows' => $rows,
            'empty' => 'No worksheet events match this filter.',
        ];
    }

    private function totals(array $row): array
    {
        return [
            'Eligible days' => PayrollAttendanceDays::label($row['eligible_units']),
            'Unpaid leave' => PayrollAttendanceDays::label($row['leave_units']),
            'Unpaid absence' => PayrollAttendanceDays::label($row['absence_units']),
            'Payable days' => PayrollAttendanceDays::label($row['payable_units']),
        ];
    }

    private function statusCell(?string $state): array
    {
        return ['badge' => $this->label($state), 'tone' => match ($state) {
            'approved' => 'success',
            'pending' => 'warning',
            'returned' => 'danger',
            default => 'neutral',
        }];
    }

    private function label(?string $state): string
    {
        return match ($state) {
            'pending' => 'Awaiting review',
            'approved' => 'Approved',
            'returned' => 'Returned',
            default => 'Unreconciled',
        };
    }

    private function actions(array $keys, array $map, string $prefix): array
    {
        return array_map(static fn (string $key): array => [
            'key' => $key, 'label' => $map[$key][0], 'icon' => $map[$key][1], 'href' => "#$prefix-$key", 'editor' => true,
        ], $keys);
    }

    private function link(string $label, string $url): array
    {
        return ['label' => $label, 'href' => $url, 'icon' => 'file', 'quiet' => true, 'compact' => true];
    }

    private function url(string $path, array $query): string
    {
        return site_url($path) . ($query === [] ? '' : '?' . http_build_query($query));
    }
}
