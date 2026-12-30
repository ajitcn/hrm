<?php

namespace App\Modules\Payroll\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;
use DateTimeZone;

final class PayrollDraftRunPresenter
{
    private const VIEWS = ['employees' => 'Employee inputs', 'one-time' => 'One-time inputs', 'attendance' => 'Branch reviews'];
    private const FILTERS = [
        'employees' => ['checks' => 'Needs attention', 'clear' => 'No input checks', 'missing' => 'Missing salary', 'setup' => 'Account setup pending'],
        'one-time' => PayrollInputs::STATES,
        'attendance' => ['reviewed' => 'Review recorded', 'reopened' => 'Reopened', 'waiting' => 'Automatic check'],
    ];

    public function __construct(private string $path, private int $companyId)
    {
    }

    public function filters(array $input, bool $saved): array
    {
        $requested = $input['view'] ?? null;
        $extra = $saved ? 'changes' : 'history';
        $view = is_string($requested) && (isset(self::VIEWS[$requested]) || $requested === $extra) ? $requested : 'employees';
        $status = $input['status'] ?? '';
        return [
            'status' => is_string($status) && isset(self::FILTERS[$view][$status]) ? $status : '',
            'view' => $view, 'q' => $view === 'history' ? '' : RecordQuery::search($input['q'] ?? null),
            'branch' => isset(self::VIEWS[$view]) ? RecordQuery::positiveId($input['branch'] ?? null) : null,
            'page' => min(100000, RecordQuery::positiveId($input['page'] ?? null) ?? 1),
        ];
    }

    public function preview(
        array $snapshot, string $hash, ?array $latest, array $history, array $filters, bool $locked,
    ): array {
        $same = $latest !== null && hash_equals($latest['source_hash'], $hash);
        $canCapture = $snapshot['people'] !== [] && ! $same && ! $locked;
        $collection = $filters['view'] === 'history' ? $this->history($history, $snapshot['timezone']) : $this->collection($snapshot, $filters);
        $heading = [
            'title' => $this->monthLabel($snapshot),
            'status' => $locked ? 'Payroll locked' : ($same ? 'Matches latest draft' : ($latest ? 'Inputs changed' : 'Live inputs')),
            'tone' => $locked || $same ? 'success' : ($latest ? 'warning' : 'info'),
            'hint' => match (true) {
                $locked => 'Live inputs are shown for reference. Locked pay remains unchanged.',
                $same => 'The latest draft already includes these inputs. Open it to continue.',
                ! $snapshot['people'] => 'No employee records for this month.',
                default => 'Check flagged inputs before capture. Filters only change the list. A draft includes all branches.',
            },
        ];
        $openLatest = $latest === null ? null : [
            'label' => 'Open draft ' . $latest['revision'], 'href' => site_url($this->path . '/' . $latest['id']), 'icon' => 'file',
        ];
        return $this->page($snapshot, $filters, $collection, $heading, null) + [
            'unchanged' => $same && ! $locked,
            'primary' => $canCapture ? ['label' => 'Capture draft', 'href' => '#capture-payroll-draft', 'icon' => 'plus', 'editor' => true] : $openLatest,
            'secondary' => $canCapture && $openLatest !== null ? [$openLatest] : [],
            'capture' => $canCapture ? ['request_key' => bin2hex(random_bytes(16)), 'source_hash' => $hash, 'month' => substr($snapshot['month'], 0, 7)] : null,
        ];
    }

    public function saved(array $record, array $snapshot, ?array $prior, ?array $previous, array $filters): array
    {
        $heading = ['title' => "{$this->monthLabel($snapshot)} · Draft {$record['revision']}", 'status' => 'Captured draft'];
        $collection = $filters['view'] === 'changes'
            ? $this->comparison($snapshot, $previous, $filters['q']) : $this->collection($snapshot, $filters);
        return $this->page($snapshot, $filters, $collection, $heading, (int) $record['id']) + [
            'tone' => 'info',
            'recorded' => $this->localTime($record['recorded_at'], $snapshot['timezone']),
            'reason' => $record['reason'], 'actor' => 'Account #' . $record['prepared_by'], 'capture' => null,
            'prior' => $prior === null ? null : ['revision' => $prior['revision'], 'url' => site_url($this->path . '/' . $prior['id'])],
        ];
    }

    private function page(
        array $snapshot, array $filters, array $collection, array $heading, ?int $id,
    ): array {
        $month = substr($snapshot['month'], 0, 7);
        $path = $id === null ? $this->path : $this->path . '/' . $id;
        $options = self::VIEWS + ($id === null ? ['history' => 'Saved drafts'] : ['changes' => 'Changes from prior draft']);
        $tabs = [];
        foreach ($options as $key => $label) {
            $target = ['month' => $month, 'view' => $key];
            if (isset(self::VIEWS[$key]) && $filters['branch'] !== null) {
                $target['branch'] = $filters['branch'];
            }
            $tabs[] = ['label' => $label, 'active' => $filters['view'] === $key, 'href' => $this->url($path, $target)];
        }
        $allRows = $collection['rows'];
        $offset = $filters['view'] === 'history' ? 0 : ($filters['page'] - 1) * 25;
        $collection['rows'] = array_slice($allRows, $offset, 25);
        $collection['meta'] = count($collection['rows']) . ' on this page';
        $query = ['month' => $month, 'view' => $filters['view']];
        $checks = $filters['view'] !== 'history';
        $fields = array_filter([
            'view' => $filters['view'], 'branch' => $filters['branch'], 'status' => $filters['status'], 'q' => $filters['q'],
        ], static fn ($value) => $value !== null && $value !== '');
        $links = [];
        $selected = null;
        foreach ([
            'Employee records' => ['employees', ''],
            'Records with input checks' => ['employees', 'checks'],
            'Approved one-time inputs' => ['one-time', 'approved'],
            'Branches with reviews recorded' => ['attendance', 'reviewed'],
        ] as $label => [$view, $status]) {
            // These counts cover all branches, so each link opens the entire matching set.
            $links[$label] = $this->url($path, ['month' => $month, 'view' => $view, 'status' => $status]);
            if ($filters['view'] === $view && $filters['status'] === $status && ! $filters['branch'] && $filters['q'] === '') {
                $selected = $label;
            }
        }

        return $heading + [
            'links' => $links, 'selected' => $selected, 'period' => ['month' => $month], 'monthFields' => $fields,
            'collection' => $collection, 'stats' => $this->summary($snapshot), 'path' => $path, 'month' => $month, 'saved' => $id !== null,
            'latestUrl' => $this->url($this->path, ['month' => $month]), 'tabs' => $tabs,
            'filters' => [
                'view' => $filters['view'], 'q' => $filters['q'], 'branch' => $filters['branch'], 'branches' => $snapshot['attendance'],
                'showSearch' => $checks, 'showBranch' => isset(self::VIEWS[$filters['view']]),
                'statuses' => self::FILTERS[$filters['view']] ?? [], 'status' => $filters['status'],
                'active' => count($fields) - 1,
                'resetUrl' => $this->url($path, $query),
            ],
            'pager' => [
                'page' => $filters['page'], 'more' => count($allRows) > $offset + 25,
                'filters' => $query + $fields,
            ],
        ];
    }

    private function collection(array $snapshot, array $filters): array
    {
        return match ($filters['view']) {
            'attendance' => $this->attendance($snapshot, $filters),
            'one-time' => $this->oneTime($snapshot, $filters),
            default => $this->employees($snapshot, $filters),
        };
    }

    private function employees(array $snapshot, array $filters): array
    {
        $people = $snapshot['people'];
        uasort($people, static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']));
        $rows = [];
        foreach ($people as $person) {
            $name = $this->personName($person);
            $include = match ($filters['status']) {
                'checks' => $person['checks'] !== [],
                'clear' => $person['checks'] === [],
                'missing' => $person['salary'] === null,
                'setup' => $person['draft'],
                default => true,
            };
            if (! $include || ! $this->matches($filters, $name . ' ' . $person['branch'], $person['branchId'])) {
                continue;
            }
            $salary = $person['salary'];
            $fixed = $salary === null ? [] : [
                'Fixed' => EmployeePayrollProfilePresenter::money($salary['amount'], $salary['currency']),
                'From' => display_month(substr($salary['month'], 0, 7)),
            ];
            $path = "organization/{$this->companyId}/employees";
            $period = substr($snapshot['month'], 0, 7);
            $source = $person['draft'] ? site_url("$path/onboarding/{$person['id']}")
                : $this->url("$path/{$person['id']}/payroll", ['month' => $period]);
            $rows[] = [
                'name' => $name, 'nameHref' => $source, 'subtitle' => $person['branch'],
                'cells' => [
                    $fixed,
                    array_filter(['Addition' => $this->approved($person['oneTime'], false), 'Deduction' => $this->approved($person['oneTime'], true)]),
                    array_filter([
                        'Approved plan' => EmployeePayrollProfilePresenter::planAmounts($person['planDeductions'] ?? []),
                        'Draft only' => $this->money($person['draftDeductions']), 'Advance' => $this->money($person['advances']),
                    ]),
                    $person['checks'],
                ],
                'actions' => [$this->action($person['draft'] ? 'Employee setup' : 'Payroll profile', $source)],
            ];
        }
        return [
            'key' => 'draft-run-employees', 'heading' => 'Employee payroll inputs', 'nameColumn' => 'Employee',
            'columns' => ['Monthly salary', 'Approved inputs', 'Plans & advances', 'Input checks'],
            'cellViews' => array_fill(0, 3, 'App\Modules\Payroll\Views\draft_amounts') + [3 => 'App\Modules\Payroll\Views\draft_checks'],
            'rows' => $rows, 'empty' => 'No employee inputs match this month and filter.',
        ];
    }

    private function oneTime(array $snapshot, array $filters): array
    {
        $rows = [];
        foreach ($snapshot['people'] as $person) {
            foreach ($person['oneTime'] as $item) {
                if ($filters['status'] !== '' && $filters['status'] !== $item['state']) {
                    continue;
                }
                $name = $this->personName($person);
                if (! $this->matches($filters, "$name {$item['reference']}", $item['branchId'])) {
                    continue;
                }
                $approved = $item['state'] === 'approved';
                $branch = $snapshot['attendance'][$item['branchId']]['name'] ?? '';
                $rows[] = [
                    'name' => $name,
                    'cells' => [
                        ['badge' => $branch], PayrollInputs::CATEGORIES[$item['category']], $item['reference'],
                        ['badge' => PayrollInputs::STATES[$item['state']], 'tone' => $approved ? 'success' : ($item['state'] === 'pending' ? 'warning' : 'neutral')],
                        $approved ? EmployeePayrollProfilePresenter::money($item['amount'], $item['currency']) : '',
                        (string) $item['revision'],
                    ],
                    'actions' => [$this->action('Open source input', site_url("organization/{$this->companyId}/payroll/inputs/{$item['id']}"))],
                ];
            }
        }
        return [
            'key' => 'draft-run-one-time', 'heading' => 'One-time payroll inputs', 'nameColumn' => 'Employee',
            'columns' => ['Recorded branch', 'Type', 'Reference', 'Status', 'Approved amount', 'Source revision'],
            'rows' => $rows, 'empty' => 'No one-time inputs match this month and filter.',
        ];
    }

    private function attendance(array $snapshot, array $filters): array
    {
        $rows = [];
        foreach ($snapshot['attendance'] as $branch) {
            $key = in_array($branch['state'], ['reviewed', 'reopened'], true) ? $branch['state'] : 'waiting';
            if (($filters['status'] !== '' && $filters['status'] !== $key) || ! $this->matches($filters, $branch['name'], $branch['id'])) {
                continue;
            }
            $state = match ($branch['state']) {
                'reviewed' => 'Review recorded',
                'reopened' => 'Reopened',
                default => 'Automatic check',
            };
            $path = "organization/{$this->companyId}/attendance/month-end";
            $url = $this->url($path, ['branch' => $branch['id'], 'month' => substr($snapshot['month'], 0, 7)]);
            $rows[] = [
                'name' => $branch['name'] . ($branch['archived'] ? ' · Archived' : ''),
                'cells' => [
                    ['badge' => $state, 'tone' => $key === 'waiting' ? 'info' : ($key === 'reviewed' ? 'success' : 'warning')], $branch['revision'] === null ? '' : (string) $branch['revision'],
                    $branch['recordedAt'] === null ? '' : $this->localTime($branch['recordedAt'], $branch['reviewTimezone']),
                ],
                'actions' => [$this->action('Open month-end', $url)],
            ];
        }
        return [
            'key' => 'draft-run-attendance', 'heading' => 'Operational attendance references', 'nameColumn' => 'Branch',
            'columns' => ['Review record', 'Source revision', 'Recorded at'], 'rows' => $rows,
            'empty' => 'No branch references match these filters.',
        ];
    }

    private function history(array $history, string $timezone): array
    {
        $rows = [];
        foreach ($history as $record) {
            $rows[] = [
                'name' => 'Draft ' . $record['revision'],
                'cells' => ['Account #' . $record['prepared_by'], $this->localTime($record['recorded_at'], $timezone), $record['reason']],
                'actions' => [$this->action('Open draft', site_url($this->path . '/' . $record['id']))],
            ];
        }
        return [
            'key' => 'draft-run-history', 'heading' => 'Saved drafts', 'nameColumn' => 'Version',
            'columns' => ['Captured by', 'Captured at', 'Capture reason'], 'rows' => $rows, 'empty' => 'No drafts have been captured for this month.',
        ];
    }

    private function comparison(array $snapshot, ?array $previous, string $q): array
    {
        $rows = [];
        if ($previous !== null) {
            foreach ((new PayrollDraftComparison())->changes($previous, $snapshot) as $change) {
                if (mb_stripos($change['name'], $q) !== false) {
                    $rows[] = ['name' => $change['name'], 'cells' => [$change['kind'], ['badge' => $change['change']], $change['fields']]];
                }
            }
        }
        return [
            'key' => 'draft-run-changes', 'heading' => 'Changes from prior draft', 'nameColumn' => 'Record', 'readOnly' => true,
            'columns' => ['Source', 'Change', 'Changed fields'], 'rows' => $rows,
            'empty' => $previous === null ? 'This is the first captured draft for the month.' : 'No changes match the search.',
        ];
    }

    private function summary(array $snapshot): array
    {
        $stats = ['Employee records' => 0, 'Records with input checks' => 0, 'Approved one-time inputs' => 0, 'Branches with reviews recorded' => 0];
        foreach ($snapshot['people'] as $row) {
            $stats['Employee records']++;
            $stats['Records with input checks'] += (int) ($row['checks'] !== []);
            foreach ($row['oneTime'] as $item) {
                $stats['Approved one-time inputs'] += (int) ($item['state'] === 'approved');
            }
        }
        $stats['Branches with reviews recorded'] = count(array_filter($snapshot['attendance'], static fn (array $branch): bool => $branch['state'] === 'reviewed'));
        return $stats;
    }

    private function approved(array $inputs, bool $deduction): string
    {
        $totals = [];
        foreach ($inputs as $item) {
            if ($item['state'] === 'approved' && PayrollInputs::isDeduction($item['category']) === $deduction) {
                $currency = $item['currency'];
                $totals[$currency]['amount'] = ($totals[$currency]['amount'] ?? 0) + $item['amount'];
            }
        }
        ksort($totals);
        return $this->money($totals);
    }

    private function money(array $amounts): string
    {
        $labels = [];
        foreach ($amounts as $currency => $item) {
            $labels[] = EmployeePayrollProfilePresenter::money($item['amount'], $currency);
        }
        return implode(' · ', $labels);
    }

    private function matches(array $filters, string $text, int $branch): bool
    {
        return ($filters['branch'] === null || $filters['branch'] === $branch) && mb_stripos($text, $filters['q']) !== false;
    }

    private function personName(array $row): string
    {
        return $row['number'] === null || $row['number'] === '' ? $row['name'] : "{$row['name']} · {$row['number']}";
    }

    private function monthLabel(array $snapshot): string
    {
        return (new DateTimeImmutable($snapshot['month']))->format('F Y');
    }

    private function localTime(string $utc, string $zone): string
    {
        return (new DateTimeImmutable($utc))->setTimezone(new DateTimeZone($zone))->format('d-m-Y, g:i a T');
    }

    private function action(string $label, string $url): array
    {
        return ['label' => $label, 'href' => $url, 'icon' => 'file', 'quiet' => true, 'compact' => true];
    }

    private function url(string $path, array $query): string
    {
        return site_url($path) . '?' . http_build_query($query);
    }
}
