<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Payroll\Models\PayrollFinalRunModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DomainException;

final class PayrollMonthlyComparison
{
    public const MEASURES = ['gross' => 'Gross pay', 'deductions' => 'Total deductions', 'net' => 'Net pay'];

    public function __construct(private BaseConnection $db)
    {
    }

    public static function available(array $run): bool
    {
        return (int) $run['active_slot'] === 1 && in_array($run['state'], ['pending', 'locked'], true);
    }

    public function forRun(array $scope, int $id): ?array
    {
        $runs = new PayrollFinalRunModel($this->db);
        $current = $runs->ready() ? $runs->record($scope, $id) : null;
        if ($current === null || ! self::available($current)) {
            return null;
        }

        $snapshots = new PayrollRunSnapshot($this->db);
        $after = $snapshots->read($current);
        $previousMonth = (new DateTimeImmutable($current['month_start']))->modify('first day of previous month')->format('Y-m-d');
        $previous = $runs->lockedForMonth($scope, $previousMonth);
        $comparison = [
            'current' => $this->source($current), 'previousMonth' => $previousMonth,
            'previous' => $previous === null ? null : $this->source($previous), 'currency' => $after['currency'],
        ];
        if ($previous === null) {
            return $comparison + ['blocked' => 'missing'];
        }
        $before = $snapshots->read($previous);
        if ($before['currency'] !== $after['currency']) {
            return $comparison + ['blocked' => 'currency'];
        }
        return $comparison + [
            'blocked' => null,
            'totals' => $this->delta($this->amounts($before['totals']), $this->amounts($after['totals'])),
            'people' => $this->people($before['people'], $after['people']),
        ];
    }

    private function people(array $before, array $after): array
    {
        $rows = [];
        // The employee ID is stable across name, employee number and branch changes.
        foreach (array_keys($after + $before) as $id) {
            $prior = $before[$id] ?? null;
            $current = $after[$id] ?? null;
            $identity = $current ?? $prior;
            $amounts = $this->delta(
                $prior === null ? null : $this->amounts($prior['money']),
                $current === null ? null : $this->amounts($current['money']),
            );
            $changes = array_keys(array_filter($amounts, static fn (array $value): bool => $value['delta'] !== 0));
            $rows[$id] = [
                'name' => $identity['name'], 'number' => $identity['number'], 'branch' => $identity['branch'],
                'previousBranch' => $prior['branch'] ?? null, 'previousName' => $prior['name'] ?? null,
                'previousNumber' => $prior['number'] ?? null,
                'status' => match (true) {
                    $prior === null => 'joiner',
                    $current === null => 'leaver',
                    $changes !== [] => 'changed',
                    default => 'unchanged',
                },
                'changes' => $changes, 'amounts' => $amounts,
            ];
        }
        // Keep equal names in stable employee ID order across pages.
        ksort($rows);
        uasort($rows, static fn (array $left, array $right): int => strnatcasecmp($left['name'], $right['name']));
        return $rows;
    }

    private function amounts(array $source): array
    {
        foreach (['gross', 'deductions', 'statutory', 'net'] as $field) {
            if (! is_int($source[$field] ?? null) || $source[$field] < 0) {
                throw new DomainException('The saved payroll amounts could not be verified.');
            }
        }
        $deductions = $source['deductions'] + $source['statutory'];
        if (! is_int($deductions)) {
            throw new DomainException('The saved payroll deductions are outside the supported range.');
        }
        return ['gross' => $source['gross'], 'deductions' => $deductions, 'net' => $source['net']];
    }

    private function delta(?array $before, ?array $after): array
    {
        $result = [];
        foreach (self::MEASURES as $field => $label) {
            $previous = $before[$field] ?? null;
            $current = $after[$field] ?? null;
            $result[$field] = ['previous' => $previous, 'current' => $current, 'delta' => ($current ?? 0) - ($previous ?? 0)];
        }
        return $result;
    }

    private function source(array $run): array
    {
        return ['id' => (int) $run['id'], 'month' => $run['month_start'], 'state' => $run['state']];
    }
}
