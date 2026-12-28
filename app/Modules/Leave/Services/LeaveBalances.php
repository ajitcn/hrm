<?php

namespace App\Modules\Leave\Services;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Leave\Models\LeaveLedgerModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Leave\Models\LeaveRequestModel;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DomainException;

final class LeaveBalances
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function available(array $employee, int $typeId, int $year, ?DateTimeImmutable $now = null): int
    {
        $now ??= new DateTimeImmutable();
        return $this->unallocated($employee, $typeId, $year)
            - $this->rollingUnits($employee, $typeId, $year, $now)
            + $this->previousRollingUnits($employee, $typeId, $year, $now);
    }

    private function unallocated(array $employee, int $typeId, int $year): int
    {
        return (new RollingLeaveCredits($this->db))->unallocated($employee, $typeId, $year);
    }

    private function previousRollingUnits(array $employee, int $type, int $year, DateTimeImmutable $now): int
    {
        $rolling = new RollingLeaveCredits($this->db);
        $previous = array_filter($rolling->fromPreviousYear($employee, $type, $year), fn (array $lot): bool => ! $rolling->isDue($lot, $now));
        return array_sum(array_column($previous, 'remaining'));
    }

    private function rollingUnits(array $employee, int $typeId, int $year, ?DateTimeImmutable $dueAt = null): int
    {
        $rolling = new RollingLeaveCredits($this->db);
        $lots = $rolling->remaining($employee, $typeId, $year);
        if ($dueAt !== null) {
            $lots = array_filter($lots, fn (array $lot): bool => $rolling->isDue($lot, $dueAt));
        }
        return array_sum(array_column($lots, 'remaining'));
    }

    public function overview(array $employee, int $year): array
    {
        $ledger = new LeaveLedgerModel($this->db);
        $requests = new LeaveRequestModel($this->db);
        $result = [];
        $rolling = new RollingLeaveCredits($this->db);
        $now = new DateTimeImmutable();
        foreach ((new LeaveTypeModel($this->db))->listForOrganization($employee) as $type) {
            $typeId = (int) $type['id'];
            $book = $ledger->balance($employee, $typeId, $year);
            $pending = $requests->pendingUnits($employee, $typeId, $year);
            $expiring = [];
            $due = 0;
            foreach ($rolling->remaining($employee, $typeId, $year) as $lot) {
                if ($rolling->isDue($lot, $now)) {
                    $due += $lot['remaining'];
                } else {
                    $date = $lot['expires_on'];
                    $expiring[$date] = ($expiring[$date] ?? 0) + $lot['remaining'];
                }
            }
            $previous = 0;
            foreach ($rolling->fromPreviousYear($employee, $typeId, $year) as $lot) {
                if (! $rolling->isDue($lot, $now)) {
                    $date = $lot['expires_on'];
                    $previous += $lot['remaining'];
                    $expiring[$date] = ($expiring[$date] ?? 0) + $lot['remaining'];
                }
            }
            ksort($expiring);
            $tracked = (bool) $type['balance_required'];
            $available = $tracked ? $rolling->unallocated($employee, $typeId, $year, $book, $pending) - $due + $previous : null;
            $result[] = [
                'id' => $typeId, 'name' => $type['name'], 'pending' => self::days($pending),
                'pending_units' => $pending,
                'posted' => $tracked ? self::days($book) : null,
                'available' => $available === null ? null : self::days($available),
                'available_units' => $available,
                'expiring' => array_map(self::days(...), $expiring),
                'archived' => $type['archived_at'] !== null,
            ];
        }
        return $result;
    }

    public function adjust(array $company, array $scope, int $actor, int $employeeId, int $typeId, int $year, string $days, string $reason, string $key): void
    {
        if ($year < 2000 || $year > 9999 || ! preg_match('/\A(-?)(\d{1,3})(?:\.(0|00|5|50))?\z/', $days, $parts)
            || $reason === '' || mb_strlen($reason) > 500 || ! preg_match('/\A[a-f0-9]{32}\z/', $key)) {
            throw new DomainException('Enter a year, a signed adjustment in half-day increments, and a reason.');
        }
        $halves = ((int) $parts[2] * 2 + (int) str_starts_with($parts[3] ?? '', '5')) * ($parts[1] === '-' ? -1 : 1);
        if ($halves === 0) {
            throw new DomainException('Enter a nonzero leave adjustment.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $company, $scope, $actor, $employeeId, $typeId, $year, $halves, $reason, $key): void {
            (new OrganizationReadModel($this->db))->lock($scope);
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, $employeeId);
            $branches = (new LeaveReviewAccess($this->db, $company, $actor))->balanceBranches();
            $employee = $employees->requireInOrganization($scope, $employeeId, true, $branches);
            $type = (new LeaveTypeModel($this->db))->findScoped($scope, $typeId);
            if ((int) $employee['user_id'] === $actor || ! ($type['balance_required'] ?? false) || $type['archived_at'] !== null) {
                throw new DomainException('Select an active balance-tracked type for another employee.');
            }
            $ledger = new LeaveLedgerModel($this->db);
            $existing = $ledger->byKey($employee, $key);
            if ($existing !== null) {
                if ((int) $existing['units'] === $halves && (int) $existing['type_id'] === $typeId
                    && (int) $existing['balance_year'] === $year && $existing['reason'] === $reason) {
                    return;
                }
                throw new DomainException('Refresh the form before entering a different balance adjustment.');
            }
            if ($ledger->hasKind($employee, $typeId, $year, ['carry_out'])) {
                throw new DomainException('This balance year is closed. Review any correction in the open balance year.');
            }
            if ($this->unallocated($employee, $typeId, $year) - $this->rollingUnits($employee, $typeId, $year) + $halves < 0) {
                throw new DomainException('The adjustment would spend reserved or expiring leave credits.');
            }
            $context = $scope + ['employee_id' => $employeeId, 'branch_id' => $employee['branch_id']];
            $id = (int) $ledger->insert($context + [
                'type_id' => $typeId, 'balance_year' => $year, 'units' => $halves, 'kind' => 'adjustment',
                'reason' => $reason, 'request_key' => $key, 'actor_id' => $actor, 'created_at' => Administration::now(),
            ]);
            $admin->record($actor, 'leave_balance.adjusted', $id, $context, null,
                ['employee_id' => $employeeId, 'type_id' => $typeId, 'year' => $year, 'units' => $halves]);
        });
    }

    public static function days(int $halves): string
    {
        return ($halves < 0 ? '−' : '') . intdiv(abs($halves), 2) . (abs($halves) % 2 === 1 ? '.5' : '');
    }
}
