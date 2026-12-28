<?php

namespace App\Modules\Leave\Services;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Leave\Models\LeaveCreditReservationModel;
use App\Modules\Leave\Models\LeaveLedgerModel;
use App\Modules\Leave\Models\LeaveRequestModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class RollingLeaveCredits
{
    private LeaveLedgerModel $ledger;
    private LeaveCreditReservationModel $reservations;

    public function __construct(private BaseConnection $db)
    {
        $this->ledger = new LeaveLedgerModel($db);
        $this->reservations = new LeaveCreditReservationModel($db);
    }

    public function remaining(array $employee, int $type, int $year): array
    {
        $rows = $this->ledger->rollingCredits($employee, $type, $year);
        if ($rows === []) {
            return [];
        }
        $ids = array_column($rows, 'id');
        $held = $this->reservations->allocated($employee, $ids);
        $expired = $this->ledger->postedExpiries($employee, $ids);
        $remaining = [];
        foreach ($rows as $row) {
            $units = (int) $row['units'] - (int) ($held[$row['id']] ?? 0) + (int) ($expired[$row['id']] ?? 0);
            if ($units > 0) {
                $remaining[] = $row + ['remaining' => $units];
            }
        }
        return $remaining;
    }

    public function allocation(array $employee, int $type, array $days, DateTimeImmutable $now): array
    {
        $year = (int) substr(array_key_first($days), 0, 4);
        $current = $this->remaining($employee, $type, $year);
        $lots = [...$current, ...$this->fromPreviousYear($employee, $type, $year)];
        usort($lots, static fn (array $a, array $b): int => [$a['expires_on'], (int) $a['id']] <=> [$b['expires_on'], (int) $b['id']]);
        $permanent = $this->unallocated($employee, $type, $year) - array_sum(array_column($current, 'remaining'));
        $result = [];
        foreach ($days as $date => $units) {
            foreach ($lots as &$lot) {
                if ($units === 0) {
                    break;
                }
                if ($lot['remaining'] > 0 && $lot['earned_on'] <= $date && $date < $lot['expires_on'] && ! $this->isDue($lot, $now)) {
                    $fromCredit = min($units, $lot['remaining']);
                    $result[$lot['id']] = ($result[$lot['id']] ?? 0) + $fromCredit;
                    $lot['remaining'] -= $fromCredit;
                    $units -= $fromCredit;
                }
            }
            unset($lot);
            $permanent -= $units;
            if ($permanent < 0) {
                throw new DomainException('The available leave balance does not cover the requested days. Comp-off must be valid on each leave date.');
            }
        }
        return $result;
    }

    public function unallocated(
        array $employee,
        int $type,
        int $year,
        ?int $posted = null,
        ?int $pending = null,
    ): int {
        // Overview pages already read both figures for display. Reuse those exact balances.
        $posted ??= $this->ledger->balance($employee, $type, $year);
        $pending ??= (new LeaveRequestModel($this->db))->pendingUnits($employee, $type, $year);
        return $posted - $pending + $this->reservations->pendingTransfers($employee, $type, $year);
    }

    public function fromPreviousYear(array $employee, int $type, int $year): array
    {
        return array_values(array_filter($this->remaining($employee, $type, $year - 1),
            static fn (array $lot): bool => $lot['expires_on'] > "$year-01-01"));
    }

    public function reconcileYearBoundary(array $employee, array $request, int $actor, bool $reverse): void
    {
        $year = (int) substr($request['start_date'], 0, 4);
        foreach ($this->reservations->sourceYears($employee, (int) $request['id'], $year) as $source => $units) {
            $amount = $reverse ? -(int) $units : (int) $units;
            // Linked by a deterministic request key. The ordinary usage and reversal keep their existing unique constraint.
            $pair = [$source => -$amount, $year => $amount];
            $action = $reverse ? 'reverse' : 'post';
            foreach ($pair as $balanceYear => $delta) {
                $id = $request['id'];
                $this->ledger->insert([
                    'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'], 'employee_id' => $employee['id'],
                    'type_id' => $request['type_id'], 'balance_year' => $balanceYear, 'units' => $delta, 'kind' => 'comp_xfer',
                    'reason' => "Rolling comp-off allocation for leave request #$id", 'actor_id' => $actor, 'created_at' => Administration::now(),
                    'request_key' => substr(hash('sha256', "comp-transfer:$id:$source:$balanceYear:$action"), 0, 32),
                ]);
            }
        }
    }

    public function reserve(array $employee, int $request, array $allocation): void
    {
        foreach ($allocation as $credit => $units) {
            $this->reservations->insert([
                'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'], 'employee_id' => $employee['id'],
                'request_id' => $request, 'credit_id' => $credit, 'units' => $units,
            ]);
        }
    }

    public function isDue(array $lot, DateTimeImmutable $now): bool
    {
        return $now->setTimezone(new DateTimeZone($lot['expiry_timezone']))->format('Y-m-d') >= $lot['expires_on'];
    }

    public function expire(array $scope, int $id, int $employeeId, DateTimeImmutable $now): bool
    {
        $admin = new Administration($this->db);
        return $admin->write(function () use ($admin, $scope, $id, $employeeId, $now): bool {
            $organizations = new OrganizationReadModel($this->db);
            $organizations->lock($scope);
            if ($organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']) === null) {
                return false;
            }
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, $employeeId);
            $employee = $employees->requireInOrganization($scope, $employeeId);
            $credit = $this->ledger->expiryCredit($scope, $id);
            if ($credit === null || (int) $credit['employee_id'] !== $employeeId || ! $this->isDue($credit, $now)) {
                return false;
            }
            $held = $this->reservations->allocated($employee, [$id]);
            $expired = $this->ledger->postedExpiries($employee, [$id]);
            $remaining = (int) $credit['units'] - (int) ($held[$id] ?? 0) + (int) ($expired[$id] ?? 0);
            if ($remaining <= 0) {
                return false;
            }
            $entry = (int) $this->ledger->insert($scope + [
                'employee_id' => $employeeId, 'type_id' => $credit['type_id'], 'balance_year' => $credit['balance_year'],
                'kind' => 'expiry', 'units' => -$remaining, 'source_credit_id' => $id,
                'reason' => 'Scheduled comp-off expiry', 'actor_id' => 0, 'created_at' => Administration::now(),
                'request_key' => substr(hash('sha256', "comp-off-expiry:$id:" . (int) ($expired[$id] ?? 0)), 0, 32),
            ]);
            $admin->record(0, 'leave_credit.rolling_expiry', $entry, $scope + ['branch_id' => $employee['branch_id']], null, [
                'credit_id' => $id, 'employee_id' => $employeeId, 'type_id' => $credit['type_id'], 'units' => -$remaining,
                'expires_on' => $credit['expires_on'],
            ]);
            return true;
        });
    }
}
