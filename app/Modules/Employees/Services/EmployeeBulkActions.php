<?php

namespace App\Modules\Employees\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Access\Models\OrganizationGrantModel;
use App\Modules\Attendance\Models\AttendanceSessionModel;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeBulkActionModel;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeScheduleModel;
use App\Modules\Leave\Models\LeaveRequestModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmployeeBulkActions
{
    public const PAGE_SIZE = 50;
    public const MAX_BATCH = 50;

    public function __construct(private BaseConnection $db, private ?array $allowedBranches = null)
    {
    }

    public function preview(array $scope, int $actor, array $permissions, array $input): array
    {
        $selected = $input['employee_ids'] ?? [];
        if (! is_array($selected) || $selected === [] || count($selected) > self::MAX_BATCH) {
            throw new DomainException('Select between 1 and 50 active employees.');
        }
        $ids = [];
        foreach ($selected as $id) {
            $ids[] = $this->id($id);
        }
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_NUMERIC);
        $operation = $input['operation'] ?? '';
        if (! in_array($operation, ['branch', 'shift'], true)) {
            throw new DomainException('Select a bulk operation.');
        }
        $reason = is_string($input['reason'] ?? null) ? trim($input['reason']) : '';
        $date = $operation === 'shift' && is_string($input['effective_date'] ?? null) ? $input['effective_date'] : '';
        if ($reason === '' || mb_strlen($reason) > 200 || ($operation === 'shift' && ! AttendanceDates::validDate($date))) {
            throw new DomainException('Enter a reason and, for shift changes, a valid effective date.');
        }
        $target = $this->id($input[$operation . '_id'] ?? null);
        $request = compact('ids', 'operation', 'reason', 'date', 'target');
        $rows = $this->plan($scope, $actor, $permissions, $request);
        $display = array_map(static fn (array $row): array => array_intersect_key($row, array_flip(['name', 'from', 'to', 'date'])), $rows);

        return $request + ['display' => $display, 'fingerprint' => $this->fingerprint($rows), 'token' => bin2hex(random_bytes(16)),
            'actor' => $actor, 'expires' => time() + 1200];
    }

    public function apply(array $scope, int $actor, array $permissions, array $preview): void
    {
        if ($preview['actor'] !== $actor || $preview['expires'] < time()) {
            throw new DomainException('This preview expired. Preview the changes again.');
        }
        $this->requireOperation($preview['operation'], $permissions);
        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $actor, $permissions, $preview, $admin): void {
            // Use the same company-first ordering as leave and policy writes, then lock employees in ID order.
            (new OrganizationReadModel($this->db))->lock($scope);
            $employees = new EmployeeModel($this->db);
            foreach ($preview['ids'] as $id) {
                $employees->lockForChange($scope, $id);
            }
            $completed = new EmployeeBulkActionModel($this->db);
            if ($completed->completed($scope, $actor, $preview['token'])) {
                return;
            }
            $rows = $this->plan($scope, $actor, $permissions, $preview);
            if ($this->fingerprint($rows) !== $preview['fingerprint']) {
                throw new DomainException('Employee assignments changed. Preview the batch again.');
            }
            foreach ($rows as $row) {
                $employee = $row['employee'];
                if ($preview['operation'] === 'shift') {
                    (new EmployeeSchedule($this->db))->add($admin, $actor, $employee, $row['zone'], $row['date'], $row['assignments'], $preview['reason']);
                    continue;
                }
                $branch = $preview['target'];
                if ($row['grant'] !== null) {
                    if (! (new OrganizationGrantModel($this->db))->moveEmployeeGrant($employee, $row['grant'], $branch)) {
                        throw new DomainException('An employee access grant changed. Preview the batch again.');
                    }
                    $admin->record($actor, 'grant.employee_branch_moved', $row['grant'], array_replace($employee, ['branch_id' => $branch]),
                        ['branch_id' => $employee['branch_id']], ['branch_id' => $branch]);
                }
                $employees->updateInOrganization($scope, (int) $employee['id'], ['branch_id' => $branch]);
                $moved = array_replace($employee, ['branch_id' => $branch]);
                (new EmployeeHistoryModel($this->db))->assignmentChanges($moved, $employee, $actor, $row['date']);
                $admin->record($actor, 'employee.bulk_branch_changed', (int) $employee['id'], $moved,
                    ['branch_id' => $employee['branch_id']], ['branch_id' => $branch, 'effective_date' => $row['date'], 'reason' => $preview['reason']]);
            }
            $completed->complete($scope, $actor, $preview['token'], $preview['operation'], Administration::now());
        });
    }

    private function plan(array $scope, int $actor, array $permissions, array $request): array
    {
        ['ids' => $ids, 'operation' => $operation, 'target' => $target, 'date' => $date] = $request;
        $this->requireOperation($operation, $permissions);
        $org = new OrganizationReadModel($this->db);
        $branches = array_column($org->branches($scope), null, 'id');
        $catalog = array_column($org->catalog($scope), null, 'id');
        if ($operation === 'branch') {
            AdminAccess::requireBranch($this->allowedBranches, $target);
        }
        if ($operation === 'branch' && (! isset($branches[$target]) || $branches[$target]['archived_at'] !== null)) {
            throw new DomainException('Choose an active destination branch from this organization.');
        }
        if ($operation === 'shift') {
            if (($catalog[$target]['kind'] ?? null) !== 'shift') {
                throw new DomainException('Choose a shift from this organization.');
            }
            AttendanceDates::requireSameDayShift($catalog[$target]['details'] ?? '');
        }
        $employees = new EmployeeModel($this->db);
        $schedules = new EmployeeScheduleModel($this->db);
        $rows = [];
        foreach ($ids as $id) {
            $employee = $employees->requireInOrganization($scope, $id, true, $this->allowedBranches);
            if ((int) $employee['user_id'] === $actor) {
                throw new DomainException('Ask another administrator to apply your assignment changes.');
            }
            $home = $branches[$employee['branch_id']] ?? throw new DomainException('The employee branch could not be found.');
            $latest = $schedules->latestForEmployee($scope + ['employee_id' => $id]);
            $today = new DateTimeImmutable('today', new DateTimeZone($home['timezone']));
            $row = ['employee' => array_intersect_key($employee, array_flip(['id', 'user_id', 'tenant_id', 'company_id', 'branch_id'])), 'name' => $employee['name']];
            if ($operation === 'shift') {
                if ($home['archived_at'] !== null || $date <= $today->format('Y-m-d') || ($latest !== null && $latest['effective_date'] >= $date)) {
                    throw new DomainException('Choose a future branch date later than every selected employee’s latest schedule.');
                }
                $assignments = $latest === null ? [] : json_decode($latest['assignments'], true, flags: JSON_THROW_ON_ERROR);
                if ($latest === null) {
                    foreach (EmployeeOnboardingProfile::ASSIGNMENTS as $kind => $label) {
                        $master = $catalog[$employee[$kind . '_id'] ?? 0] ?? null;
                        $assignments[$kind] = $master === null ? null : $this->snapshot($master);
                    }
                }
                $currentShift = $assignments['shift']['name'] ?? 'Unassigned';
                $assignments['shift'] = $this->snapshot($catalog[$target]);
                $rows[] = $row + ['from' => $currentShift, 'to' => $catalog[$target]['name'], 'date' => $date,
                    'assignments' => $assignments, 'zone' => $home['timezone'], 'version' => $latest['effective_date'] ?? null];
                continue;
            }
            $destination = $branches[$target];
            $destinationDate = (new DateTimeImmutable('today', new DateTimeZone($destination['timezone'])))->format('Y-m-d');
            $sourceDate = $today->format('Y-m-d');
            if ((int) $employee['branch_id'] === $target || ($latest !== null && $latest['effective_date'] >= min($sourceDate, $destinationDate))
                || (new AttendanceSessionModel($this->db))->openFor($employee) !== null
                || (new LeaveRequestModel($this->db))->blocksBranchTransfer($employee, min($sourceDate, $destinationDate))) {
                throw new DomainException('Every branch transfer requires a different branch and no open attendance, outstanding leave, or schedule starting today or later.');
            }
            $rows[] = $row + ['from' => $home['name'], 'to' => $destination['name'], 'date' => $destinationDate,
                'zone' => $destination['timezone'], 'grant' => $this->grantToMove($employee, $target)];
        }

        return $rows;
    }

    private function grantToMove(array $employee, int $target): ?int
    {
        $grants = (new OrganizationGrantModel($this->db))->employeeGrants($employee);
        $active = array_values(array_filter($grants, static fn (array $grant): bool => $grant['revoked_at'] === null));
        if ($active === [] || (count($active) === 1 && $active[0]['branch_id'] === null)) {
            return null;
        }
        if (count($active) !== 1 || (int) $active[0]['branch_id'] !== (int) $employee['branch_id']
            || in_array($target, array_map('intval', array_column($grants, 'branch_id')), true)) {
            throw new DomainException('Review conflicting employee access grants before transferring branches.');
        }

        return (int) $active[0]['id'];
    }

    private function requireOperation(string $operation, array $permissions): void
    {
        if (! in_array('employees', $permissions, true)
            || ($operation === 'branch' && array_diff(['branches', 'users'], $permissions) !== [])) {
            throw new DomainException('Branch transfers require employee, branch and user administration access.');
        }
    }

    private function id(mixed $value): int
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            ?: throw new DomainException('Select valid employees and a valid destination.');
    }

    private function snapshot(array $master): array
    {
        return array_intersect_key($master, array_flip(['id', 'name', 'details']));
    }

    private function fingerprint(array $rows): string
    {
        return hash('sha256', json_encode($rows, JSON_THROW_ON_ERROR));
    }
}
