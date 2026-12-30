<?php

namespace App\Modules\Payroll\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;
use DateTimeZone;

final class PayrollStatutoryPresenter
{
    public function __construct(private string $path, private DateTimeZone $zone, private array $schemes = PayrollStatutoryPolicies::SCHEMES)
    {
    }

    public function filters(array $query): array
    {
        return [
            'month' => PayrollPreparation::month($query['month'] ?? null, $this->zone)?->format('Y-m'),
            'scheme' => $this->option($query['scheme'] ?? null, $this->schemes),
            'state' => $this->option($query['state'] ?? null, PayrollStatutoryPolicies::STATES),
            'page' => min(100000, RecordQuery::positiveId($query['page'] ?? null) ?? 1),
        ];
    }

    public function queue(array $records, array $filters, array $branches, ?array $form): array
    {
        $rows = [];
        foreach (array_slice($records, 0, 25) as $record) {
            $rows[] = [
                'name' => $this->schemes[$record['scheme']] ?? PayrollStatutoryPolicies::SCHEMES[$record['scheme']],
                'cells' => [
                    $this->scope($record, $branches), substr($record['effective_month'], 0, 7), 'Version #' . $record['id'],
                    PayrollStatutoryPolicies::COVERAGE[$record['coverage']], $this->badge($record),
                ],
                'actions' => [$this->link('Open policy', $this->path . '/' . $record['id'], 'file')],
            ];
        }
        return [
            'reset' => $this->path . (isset($filters['month']) ? '?month=' . $filters['month'] : ''),
            'path' => $this->path, 'filters' => $filters, 'form' => $form,
            'schemes' => $this->schemes, 'states' => PayrollStatutoryPolicies::STATES,
            'activeCount' => (int) ($filters['scheme'] !== '') + (int) ($filters['state'] !== ''),
            'pager' => ['page' => $filters['page'], 'more' => count($records) > 25, 'filters' => array_diff_key($filters, ['page' => true])],
            'collection' => [
                'key' => 'statutory-policy-versions', 'heading' => 'Policy versions', 'nameColumn' => 'Scheme',
                'columns' => ['Scope', 'Effective from', 'Version', 'Treatment', 'Status'], 'meta' => count($rows) . ' on this page',
                'rows' => $rows, 'empty' => 'No policy versions match these filters.',
            ],
        ];
    }

    public function form(array $branches, ?array $copy): array
    {
        $active = array_filter($branches, static fn (array $branch): bool => $branch['archived_at'] === null);
        // Templates are only editor suggestions. Never use them to resolve an approved payroll policy.
        $presets = [];
        if ($copy === null && $this->schemes === PayrollStatutoryPolicies::SCHEMES) {
            $presets = json_decode(file_get_contents(__DIR__ . '/../Config/india-statutory-presets.json'), true, flags: JSON_THROW_ON_ERROR);
        }
        return [
            'presets' => $presets,
            'ptPresets' => isset($this->schemes['pt'])
                ? json_decode(file_get_contents(__DIR__ . '/../Config/india-pt-presets.json'), true, flags: JSON_THROW_ON_ERROR) : [],
            'title' => $copy === null ? 'Propose statutory policy' : 'Propose a new version',
            'requestKey' => bin2hex(random_bytes(16)), 'schemes' => $this->schemes,
            'branches' => array_column($active, 'name', 'id'), 'treatments' => PayrollStatutoryPolicies::COVERAGE,
            'scheme' => $copy['scheme'] ?? '', 'branch' => (int) ($copy['branch_id'] ?? 0),
            'jurisdiction' => isset($copy['branch_id']) ? $copy['jurisdiction'] : '',
            'effective' => $copy === null ? (new DateTimeImmutable('now', $this->zone))->format('Y-m') : substr($copy['effective_month'], 0, 7),
            'coverage' => $copy['coverage'] ?? '', 'reference' => $copy['source_reference'] ?? '', 'terms' => $copy['terms'] ?? '',
            'formula' => $this->formulaForEditor($copy),
            'employeeRate' => $this->rate($copy['employee_rate_units'] ?? null),
            'employerRate' => $this->rate($copy['employer_rate_units'] ?? null),
            'wageLimit' => isset($copy['wage_limit_minor']) ? EmployeePayrollProfilePresenter::decimal((int) $copy['wage_limit_minor']) : '',
        ];
    }

    public function detail(array $record, array $branches, array $actions, bool $canPropose): array
    {
        $id = (int) $record['id'];
        $path = $this->path . '/' . $id;
        $decisions = [];
        foreach ($actions as $decision) {
            $decisions[] = [
                'decision' => $decision, 'id' => 'policy-' . $decision, 'label' => PayrollStatutoryPolicies::DECISIONS[$decision],
                'href' => '#policy-' . $decision, 'icon' => $decision === 'approved' ? 'audit' : 'edit', 'editor' => true,
            ];
        }
        $facts = [
            'Scope' => $this->scope($record, $branches), 'Effective from' => substr($record['effective_month'], 0, 7),
            'Treatment' => PayrollStatutoryPolicies::COVERAGE[$record['coverage']], 'Source reference' => $record['source_reference'],
            'Proposed by' => $this->actor($record['preparer_id'], $record['prepared_at']),
        ];
        if ($record['employee_rate_units'] !== null) {
            $facts['Employee rate'] = $this->rate($record['employee_rate_units']) . '%';
        }
        if ($record['employer_rate_units'] !== null) {
            $facts['Employer rate'] = $this->rate($record['employer_rate_units']) . '%';
        }
        if ($record['wage_limit_minor'] !== null) {
            $facts['Recorded wage limit'] = EmployeePayrollProfilePresenter::money((int) $record['wage_limit_minor'], 'INR');
        }
        if ($record['scheme'] === 'pt' && isset($record['formula'])) {
            $rule = json_decode($record['formula'], true, flags: JSON_THROW_ON_ERROR)['formula'];
            if (isset($rule['automatic'])) {
                $facts['Calculation'] = 'Automatic on monthly gross · INR';
                $facts[isset($rule['womenBands']) ? 'Men' : 'Monthly slabs'] = $this->slabs($rule['bands']);
                if (isset($rule['womenBands'])) {
                    $facts['Women'] = $this->slabs($rule['womenBands']);
                }
            }
        }
        if ($record['decision_at'] !== null) {
            $facts['Decision by'] = $this->actor($record['decision_by'], $record['decision_at']);
            $facts['Decision reason'] = $record['decision_reason'];
        }
        return [
            'title' => ($this->schemes[$record['scheme']] ?? PayrollStatutoryPolicies::SCHEMES[$record['scheme']]) . ' · Version #' . $id,
            'path' => $path, 'status' => $this->badge($record), 'facts' => $facts, 'terms' => $record['terms'], 'actions' => $decisions,
            'formula' => isset($record['formula']) ? json_encode(json_decode($record['formula'], true), JSON_PRETTY_PRINT) : null,
            'back' => $this->link('Policy versions', $this->path, 'list'),
            'prior' => $record['replaces_id'] === null ? null
                : $this->link('Earlier version #' . $record['replaces_id'], $this->path . '/' . $record['replaces_id'], 'file'),
            'primary' => $decisions[0] ?? ($canPropose
                ? $this->link('Propose a new version', $this->path . '?copy=' . $id . '#statutory-propose', 'plus', false) : null),
        ];
    }

    private function slabs(array $bands): string
    {
        $money = EmployeePayrollProfilePresenter::decimal(...);
        $lines = [];
        foreach ($bands as $band) {
            $label = $band['to'] === null ? 'Remaining wages' : 'Up to ' . $money($band['to']);
            $line = $label . ' → ₹' . $money($band['charge']);
            foreach ($band['months'] as $month => $amount) {
                $line .= sprintf(' (%02d → ₹%s)', $month, $money($amount));
            }
            $lines[] = $line;
        }
        return implode(' · ', $lines);
    }

    private function formulaForEditor(?array $copy): string
    {
        if (! isset($copy['formula'])) {
            return '';
        }
        $saved = json_decode($copy['formula'], true, flags: JSON_THROW_ON_ERROR);
        $formula = $saved['formula'];
        $money = EmployeePayrollProfilePresenter::decimal(...);
        $percentage = static fn (int $rate): string => sprintf('%d.%04d', intdiv($rate, 10000), $rate % 10000);
        $fields = ['rounding' => $formula['rounding']];
        if (isset($formula['basis'])) {
            $fields['basis'] = $formula['basis'];
        }
        if (isset($formula['employeeExemptThrough'])) {
            $fields['employee_exempt_at_or_below'] = $money($formula['employeeExemptThrough']);
        }
        if ($copy['scheme'] === 'pt') {
            $bands = static fn (array $rows): array => array_map(static fn (array $band): array => [
                'to' => $band['to'] === null ? null : $money($band['to']), 'charge' => $money($band['charge']),
                'months' => (object) array_map($money, $band['months']),
            ], $rows);
            $fields['bands'] = $bands($formula['bands']);
            if (isset($formula['automatic'])) {
                $fields['automatic'] = true;
            }
            if (isset($formula['womenBands'])) {
                $fields['women_bands'] = $bands($formula['womenBands']);
            }
        }
        if ($copy['scheme'] === 'tds') {
            $taxFields = static fn (array $terms): array => [
                'supported_through' => $money($terms['supportedThrough']),
                'rebate_through' => $money($terms['rebateThrough']), 'rebate_limit' => $money($terms['rebateLimit']),
                'rebate_marginal_relief' => $terms['rebateMarginalRelief'], 'cess_percent' => $percentage($terms['cessRate']),
                'annual_rounding' => $terms['annualRounding'] ?? 'paise',
                'bands' => array_map(static fn (array $band): array => [
                    'to' => $band['to'] === null ? null : $money($band['to']), 'percent' => $percentage($band['rate']),
                ], $terms['bands']),
            ];
            $fields['tax_year'] = $formula['year'];
            if (isset($formula['startMonth'])) {
                $fields['tax_year_start_month'] = $formula['startMonth'];
            }
            $fields += isset($formula['regimes']) ? ['regimes' => array_map($taxFields, $formula['regimes'])] : $taxFields($formula);
        }
        return json_encode($fields + ['examples' => $saved['examples']], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }

    private function badge(array $record): array
    {
        return ['badge' => PayrollStatutoryPolicies::STATES[$record['state']], 'active' => $record['state'] === 'approved'];
    }

    private function scope(array $record, array $branches): string
    {
        return $record['branch_id'] === null ? 'Whole company · ' . $record['jurisdiction']
            : ($branches[$record['branch_id']]['name'] ?? 'Branch #' . $record['branch_id']) . ' · ' . $record['jurisdiction'];
    }

    private function actor(int|string $id, string $instant): string
    {
        $date = (new DateTimeImmutable($instant))->setTimezone($this->zone);
        return 'Account #' . $id . ' · ' . $date->format('d-m-Y, g:i a T');
    }

    private function rate(int|string|null $units): string
    {
        return $units === null ? '' : intdiv((int) $units, 10000) . '.' . str_pad((string) ((int) $units % 10000), 4, '0', STR_PAD_LEFT);
    }

    private function link(string $label, string $path, string $icon, bool $quiet = true): array
    {
        return ['label' => $label, 'href' => site_url($path), 'icon' => $icon, 'quiet' => $quiet];
    }

    private function option(mixed $value, array $options): string
    {
        return is_string($value) && isset($options[$value]) ? $value : '';
    }
}
