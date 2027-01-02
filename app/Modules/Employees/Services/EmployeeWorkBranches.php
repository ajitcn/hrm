<?php

namespace App\Modules\Employees\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeOnboardingModel;
use App\Modules\Employees\Models\EmployeeWorkBranchModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmployeeWorkBranches
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function assignMany(array $employee, bool $draft, int $actor, array $selected, string $start, string $end, string $reason, ?array $branches): void
    {
        if (! $selected) {
            throw new DomainException('Choose at least one work branch.');
        }
        $ids = [];
        foreach ($selected as $value) {
            if (! is_scalar($value) || ! ctype_digit((string) $value) || (int) $value < 1) {
                throw new DomainException('Choose valid work branches.');
            }
            $ids[(int) $value] = (int) $value;
        }
        ksort($ids);
        (new Administration($this->db))->write(function () use ($employee, $draft, $actor, $ids, $start, $end, $reason, $branches): void {
            foreach ($ids as $id) {
                $this->assign($employee, $draft, $actor, null, $id, $start, $end, $reason, $branches);
            }
        });
    }

    public function assign(array $employee, bool $draft, int $actor, ?int $revoke, ?int $branch, string $start, string $end, string $reason, ?array $branches = null): void
    {
        if ($reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Enter the reason for this work branch change.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($employee, $draft, $actor, $revoke, $branch, $start, $end, $reason, $admin, $branches): void {
            if ($draft) {
                $employee = (new EmployeeOnboardingModel($this->db))->lockPending($employee, (int) $employee['id']);
            } else {
                $employees = new EmployeeModel($this->db);
                $employees->lockForChange($employee, (int) $employee['id']);
                $employee = $employees->requireInOrganization($employee, (int) $employee['id'], $revoke === null);
                if ((int) $employee['user_id'] === $actor) {
                    throw new DomainException('Ask another administrator to manage your work branches.');
                }
            }
            AdminAccess::requireBranch($branches, (int) $employee['branch_id']);
            $model = new EmployeeWorkBranchModel($this->db);
            if ($revoke !== null) {
                if (! $model->revoke($employee, $draft, $revoke, Administration::now(), $branches)) {
                    throw new DomainException('Select an active assignment for this employee.');
                }
                $admin->record($actor, 'employee_work_branch.revoked', $revoke, $employee, null, ['reason' => $reason]);
                return;
            }

            $organizations = new OrganizationReadModel($this->db);
            $home = $organizations->activeBranch($employee, (int) $employee['branch_id']);
            if ($branch === null || $home === null || (int) $home['id'] === $branch
                || $organizations->activeBranch($employee, $branch) === null) {
                throw new DomainException('Choose another active branch in this organization.');
            }
            AdminAccess::requireBranch($branches, $branch);
            $today = (new DateTimeImmutable('today', new DateTimeZone($home['timezone'])))->format('Y-m-d');
            if (! AttendanceDates::validDate($start) || $start < $today
                || ($end !== '' && (! AttendanceDates::validDate($end) || $end < $start))) {
                throw new DomainException('Choose a start date from today and an optional end date on or after it.');
            }
            $until = $end === '' ? null : $end;
            if ($model->overlaps($employee, $draft, $branch, $start, $until)) {
                throw new DomainException('This work branch already has an overlapping assignment.');
            }
            $values = ['branch_id' => $branch, 'starts_on' => $start, 'ends_on' => $until];
            $id = $model->add($employee, $draft, $values);
            $admin->record($actor, 'employee_work_branch.assigned', $id, $employee, null, $values + ['reason' => $reason]);
        });
    }
}
