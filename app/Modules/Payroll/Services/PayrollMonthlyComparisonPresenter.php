<?php

namespace App\Modules\Payroll\Services;

use App\Libraries\RecordQuery;
use DateTimeImmutable;

final class PayrollMonthlyComparisonPresenter
{
    private const PAGE_SIZE = 25;
    private const STATUS = [
        'joiner' => 'Payroll joiner', 'leaver' => 'Payroll leaver', 'changed' => 'Pay changed', 'unchanged' => 'No pay change',
    ];
    private const FILTERS = [
        'changes' => 'All changes', 'all' => 'All employees', 'joiner' => 'Payroll joiners', 'leaver' => 'Payroll leavers',
        'increase' => 'Net pay increased', 'decrease' => 'Net pay decreased', 'unexplained' => 'Net change without gross or deduction change',
        'gross' => 'Gross pay changed', 'deductions' => 'Deductions changed', 'net' => 'Net pay changed', 'unchanged' => 'No pay change',
    ];

    public function page(array $comparison, string $base, array $query): array
    {
        $current = $comparison['current'];
        $previous = $comparison['previous'];
        $currentPath = "$base/{$current['id']}";
        $path = "$currentPath/compare";
        $month = $this->month($current['month']);
        $priorMonth = $this->month($comparison['previousMonth']);
        $priorPath = $previous === null ? null : "$base/{$previous['id']}";
        $block = match ($comparison['blocked']) {
            'missing' => "No locked payroll run is available for $priorMonth.",
            'currency' => 'The two runs use different currencies. Open the runs to review each amount in its original currency.',
            default => null,
        };
        $sources = [
            ['label' => "Current run · $month", 'href' => site_url($currentPath), 'quiet' => true],
        ];
        if ($priorPath !== null) {
            $sources[] = ['label' => "Previous locked run · $priorMonth", 'href' => site_url($priorPath), 'quiet' => true];
        }
        $data = [
            'path' => $path, 'period' => "$priorMonth to $month", 'currentState' => PayrollFinalRuns::STATES[$current['state']],
            'sources' => $sources, 'block' => $block, 'previousMonth' => $priorMonth, 'currentMonth' => $month,
        ];
        if ($block !== null) {
            return $data;
        }

        $currency = $comparison['currency'];
        $filters = RecordQuery::filters($query['q'] ?? null, $query['status'] ?? null, array_keys(self::FILTERS));
        $filters['status'] = $filters['status'] === '' ? 'changes' : $filters['status'];
        $threshold = filter_var($query['variance'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
        $filters['variance'] = $threshold ?: '';
        $page = min(100000, RecordQuery::positiveId($query['page'] ?? null) ?? 1);
        $offset = ($page - 1) * self::PAGE_SIZE;
        $counts = ['joiner' => 0, 'leaver' => 0, 'changed' => 0, 'unchanged' => 0];
        $rows = [];
        $matched = 0;
        foreach ($comparison['people'] as $person) {
            $counts[$person['status']]++;
            if (! $this->matches($person, $filters)) {
                continue;
            }
            $index = $matched++;
            if ($index >= $offset && count($rows) < self::PAGE_SIZE) {
                $rows[] = $this->row($person, $currency);
            }
        }

        $totals = [];
        foreach (PayrollMonthlyComparison::MEASURES as $key => $label) {
            $amounts = $comparison['totals'][$key];
            $totals[] = [
                'label' => $label,
                'previous' => EmployeePayrollProfilePresenter::money($amounts['previous'], $currency),
                'current' => EmployeePayrollProfilePresenter::money($amounts['current'], $currency),
                'delta' => $this->signed($amounts['delta'], $currency),
            ];
        }
        return $data + [
            'totals' => $totals, 'counts' => [
                'Payroll joiners' => $counts['joiner'], 'Payroll leavers' => $counts['leaver'], 'Continuing employees with pay changes' => $counts['changed'],
            ],
            'filters' => $filters, 'options' => self::FILTERS,
            'activeCount' => (int) ($filters['q'] !== '') + (int) ($filters['status'] !== 'changes') + (int) (bool) $threshold,
            'collection' => [
                'key' => 'payroll-monthly-comparison', 'heading' => 'Employee changes', 'nameColumn' => 'Employee',
                'columns' => ['Recorded home branch', 'Changes', ...array_values(PayrollMonthlyComparison::MEASURES)],
                'meta' => RecordQuery::countLabel(count($rows), $matched, 'employee', 'employees'),
                'empty' => 'No employees match these comparison filters.',
                'rows' => $rows, 'readOnly' => true, 'responsiveRows' => true,
            ],
            'pager' => ['page' => $page, 'more' => $matched > $offset + self::PAGE_SIZE, 'filters' => $filters],
        ];
    }

    private function matches(array $row, array $filters): bool
    {
        $status = $filters['status'];
        $net = $row['amounts']['net'];
        $continuing = $row['status'] === 'changed';
        if ($filters['variance'] && (! $continuing || ! $net['previous']
            || abs($net['delta']) * 100 < $net['previous'] * $filters['variance'])) {
            return false;
        }
        $text = implode(' ', [$row['name'], $row['number'], $row['branch'], $row['previousName'], $row['previousNumber'], $row['previousBranch']]);
        return ($filters['q'] === '' || mb_stripos($text, $filters['q']) !== false)
            && match ($status) {
                'all' => true,
                'increase' => $continuing && $net['delta'] > 0,
                'decrease' => $continuing && $net['delta'] < 0,
                'unexplained' => $continuing && $row['changes'] === ['net'],
                'changes' => $row['status'] !== 'unchanged',
                'gross', 'deductions', 'net' => in_array($status, $row['changes'], true),
                default => $row['status'] === $status,
            };
    }

    private function row(array $row, string $currency): array
    {
        $tags = [self::STATUS[$row['status']]];
        $net = $row['amounts']['net'];
        if ($row['status'] === 'changed' && $net['delta'] !== 0) {
            $tags[] = $net['previous'] ? sprintf('Net %+.2f%%', $net['delta'] * 100 / $net['previous']) : 'Previously zero net';
        }
        foreach ($row['changes'] as $field) {
            $tags[] = PayrollMonthlyComparison::MEASURES[$field] . ' changed';
        }
        $branch = $row['previousBranch'] !== null && $row['previousBranch'] !== $row['branch']
            ? $row['previousBranch'] . ' → ' . $row['branch'] : $row['branch'];
        $cells = [$branch, $tags];
        foreach ($row['amounts'] as $amount) {
            $previous = $amount['previous'] === null ? '—' : EmployeePayrollProfilePresenter::money($amount['previous'], $currency);
            $current = $amount['current'] === null ? '—' : EmployeePayrollProfilePresenter::money($amount['current'], $currency);
            $cells[] = "$previous → $current (" . $this->signed($amount['delta'], $currency) . ')';
        }
        return ['name' => $row['name'], 'subtitle' => $row['number'], 'cells' => $cells];
    }

    private function month(string $date): string
    {
        return (new DateTimeImmutable($date))->format('F Y');
    }

    private function signed(int $amount, string $currency): string
    {
        return ($amount < 0 ? '−' : ($amount > 0 ? '+' : '')) . EmployeePayrollProfilePresenter::money(abs($amount), $currency);
    }
}
