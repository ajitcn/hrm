<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class ReportingManagerAssignment
{
    public function __construct(private BaseConnection $db, private ?array $branches = null)
    {
    }

    public function change(array $scope, int $employeeId, int $actor, ?int $managerId, ?int $expectedManagerId, string $reason): void
    {
        if ($managerId === null) {
            throw new DomainException('Choose a reporting manager.');
        }
        $this->save($scope, $employeeId, $actor, $managerId, $expectedManagerId, $reason);
    }

    public function remove(array $scope, int $employeeId, int $actor, ?int $expectedManagerId, string $reason): void
    {
        if ($expectedManagerId === null || $expectedManagerId <= 0) {
            throw new DomainException('Reopen the form for the reporting manager you want to remove.');
        }
        $this->save($scope, $employeeId, $actor, null, $expectedManagerId, $reason);
    }

    private function save(array $scope, int $employeeId, int $actor, ?int $managerId, ?int $expectedManagerId, string $reason): void
    {
        if ($expectedManagerId === null || $reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Enter a reason of up to 200 characters.');
        }

        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $employeeId, $actor, $managerId, $expectedManagerId, $reason): void {
            $organizations = new OrganizationReadModel($this->db);
            $employees = new EmployeeModel($this->db);
            // Use the same company-first lock order as employee edits so two changes cannot form a cycle.
            $organizations->lock($scope);
            $employees->lockForChange($scope, $employeeId);
            $employee = $employees->requireInOrganization($scope, $employeeId, true, $this->branches);
            $branch = $organizations->activeBranch($scope, (int) $employee['branch_id'])
                ?? throw new DomainException('Select an employee in an active branch.');
            $previous = (int) $employee['manager_id'];
            if ($previous === ($managerId ?? 0)) {
                return;
            }
            if ($previous !== $expectedManagerId) {
                throw new DomainException('The reporting manager changed. Reopen the form before saving.');
            }

            if ($managerId !== null) {
                (new ReportingLine($employees->reportingAssignments($scope)))->validateManager($employeeId, $managerId);
                $manager = $employees->requireInOrganization($scope, $managerId, true, $this->branches);
                if ($organizations->activeBranch($scope, (int) $manager['branch_id']) === null) {
                    throw new DomainException('Choose a reporting manager in an active branch.');
                }
            }

            $change = ['manager_id' => $managerId];
            $employees->updateInOrganization($scope, $employeeId, $change);
            $date = (new DateTimeImmutable('today', new DateTimeZone($branch['timezone'])))->format('Y-m-d');
            (new EmployeeHistoryModel($this->db))->assignmentChanges($change + $employee, $employee, $actor, $date);
            $admin->record($actor, 'employee.manager_changed', $employeeId, $scope + ['branch_id' => $branch['id']],
                ['manager_id' => $employee['manager_id']], $change + ['reason' => $reason, 'effective_date' => $date]);
        });
    }
}
