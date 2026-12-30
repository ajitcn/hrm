<?php

namespace App\Modules\Employees\Services;

use App\Modules\Access\Models\OrganizationGrantModel;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Models\AttendanceSessionModel;
use App\Modules\Employees\Models\EmployeeAssetModel;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeOffboardingModel;
use App\Modules\Employees\Models\EmployeeWorkBranchModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmploymentLifecycle
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function promote(array $scope, int $id, int $actor, ?int $expectedDesignation, ?int $designation, string $reason, ?array $branches = null): void
    {
        if ($designation === null || $reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Choose a new designation and enter a reason up to 200 characters.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $id, $actor, $expectedDesignation, $designation, $reason, $branches): void {
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, $id);
            $employee = $employees->requireInOrganization($scope, $id, true, $branches);
            if ((int) $employee['user_id'] === $actor) {
                throw new DomainException('Ask another administrator to record your promotion.');
            }
            $previous = isset($employee['designation_id']) ? (int) $employee['designation_id'] : null;
            if ($previous !== $expectedDesignation || $designation === $previous) {
                throw new DomainException('Reload the employee record and choose a different designation.');
            }
            $records = new OrganizationReadModel($this->db);
            $designations = array_column($records->catalog($scope, 'designation'), 'name', 'id');
            $branch = $records->activeBranch($scope, (int) $employee['branch_id']);
            if (! isset($designations[$designation]) || $branch === null) {
                throw new DomainException('Choose a designation in this organization and assign an active home branch.');
            }
            $date = (new DateTimeImmutable('today', new DateTimeZone($branch['timezone'])))->format('Y-m-d');
            $employees->updateInOrganization($scope, $id, ['designation_id' => $designation]);
            (new EmployeeHistoryModel($this->db))->append($employee, $actor, 'promotion', $date, [
                'from_designation' => $designations[$previous] ?? 'Unassigned',
                'to_designation' => $designations[$designation],
                'reason' => $reason,
            ]);
            $admin->record($actor, 'employee.promoted', $id, $employee, ['designation_id' => $previous],
                ['designation_id' => $designation, 'effective_date' => $date, 'reason' => $reason]);
        });
    }

    public function change(array $scope, int $id, int $actor, string $action, string $reason, ?int $noticeRevision = null, ?array $branches = null): void
    {
        if (! in_array($action, ['deactivated', 'reactivated', 'exited', 'rehired'], true)
            || $reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Choose a lifecycle action and enter a reason of up to 200 characters.');
        }

        $admin = new Administration($this->db);
        $employees = new EmployeeModel($this->db);
        $history = new EmployeeHistoryModel($this->db);
        $admin->write(function () use ($scope, $id, $actor, $action, $reason, $noticeRevision, $admin, $employees, $history, $branches): void {
            $nextActive = in_array($action, ['reactivated', 'rehired'], true);
            if ($nextActive) {
                (new \App\Modules\Platform\Services\TenantEntitlements($this->db))->requireSeat((int) $scope['tenant_id']);
            }
            if (in_array($action, ['exited', 'rehired'], true)) {
                // Serialize employment changes with access grants before locking the employee row.
                (new OrganizationReadModel($this->db))->lock($scope);
            }
            $employees->lockForChange($scope, $id);
            $employee = $employees->requireInOrganization($scope, $id, branches: $branches);
            if ((int) $employee['user_id'] === $actor) {
                throw new DomainException('Ask another administrator to manage your employment status.');
            }
            $exited = $history->hasExited($employee);
            $active = (bool) $employee['active'];
            $valid = match ($action) {
                'deactivated' => $active && ! $exited,
                'reactivated' => ! $active && ! $exited,
                'exited' => ! $exited,
                'rehired' => $exited,
            };
            if (! $valid) {
                throw new DomainException('That lifecycle action is unavailable for this employee.');
            }
            $sessions = new AttendanceSessionModel($this->db);
            if (! $nextActive && $sessions->openFor($employee) !== null) {
                throw new DomainException('Close the open attendance session before deactivation or exit. Use Tap Out from Offboarding or ask the employee to Tap Out.');
            }
            $branch = $admin->row('hr_branches', (int) $employee['branch_id']);
            $date = (new DateTimeImmutable('today', new DateTimeZone($branch['timezone'])))->format('Y-m-d');
            if ($action === 'exited') {
                $organization = (new OrganizationReadModel($this->db))->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id'])
                    ?? throw new DomainException('Select an active organization.');
                $currentAccess = AdminAccess::organizationAccess($actor, $organization);
                AdminAccess::requireBranch(AdminAccess::branchesFor($currentAccess, 'employees'), (int) $employee['branch_id']);
                if ((new EmployeeAssetModel($this->db))->hasOutstanding($employee)) {
                    throw new DomainException('Record all assigned asset returns before finalizing exit.');
                }
                $offboarding = new EmployeeOffboardingModel($this->db);
                $case = $offboarding->latest($employee);
                if (($case['state'] ?? '') === 'notice') {
                    if ($noticeRevision !== (int) $case['revision'] || $date < $case['last_working_day']
                        || (int) $case['clearance'] !== EmployeeOffboarding::COMPLETE_CLEARANCE) {
                        throw new DomainException('Review the current notice, complete clearance, and record exit on or after the last working day.');
                    }
                    $offboarding->revise($employee, $case, ['state' => 'exited']);
                } elseif ($noticeRevision !== null) {
                    throw new DomainException('The notice is no longer open. Reload the page before recording an exit.');
                }
                $now = Administration::now();
                $this->revokeOrganizationAccess($admin, $employee, $actor, $reason, $now);
                $revoked = (new EmployeeWorkBranchModel($this->db))->revokeAtExit($employee, $date, $now);
                if ($revoked > 0) {
                    $admin->record($actor, 'employee_work_branch.exit_revocation', $id, $employee, null, ['count' => $revoked]);
                }
            }
            if ($nextActive && $branch['archived_at'] !== null) {
                throw new DomainException('Assign an active branch before activating this employee.');
            }
            $employees->updateInOrganization($scope, $id, ['active' => (int) $nextActive]);
            $history->append($employee, $actor, $action, $date, ['reason' => $reason]);
            $admin->record($actor, 'employee.' . $action, $id, $scope + ['branch_id' => $employee['branch_id']],
                ['active' => $active], ['active' => $nextActive, 'effective_date' => $date, 'reason' => $reason]);
        });
    }

    private function revokeOrganizationAccess(Administration $admin, array $employee, int $actor, string $reason, string $now): void
    {
        $scope = ['tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id']];
        $account = (int) $employee['user_id'];
        if ($employee['user_id'] === null) {
            $draft = (new \App\Modules\Employees\Models\EmployeeOnboardingModel($this->db))->unlinked($scope, (int) $employee['id']);
            if ($draft['invite_id'] !== null) {
                $admin->revoke($actor, 'hr_invites', (int) $draft['invite_id'], $scope + ['onboarding_id' => $draft['id']], $reason, $now);
            }
            return;
        }
        foreach ((new OrganizationGrantModel($this->db))->activeIdsForAccount($scope, $account) as $grantId) {
            $admin->revoke($actor, 'hr_access_grants', (int) $grantId, $scope + ['user_id' => $account], $reason, $now);
        }
        foreach ((new OrganizationReadModel($this->db))->pendingInviteIdsForAccount($scope, $account, $now) as $inviteId) {
            $admin->revoke($actor, 'hr_invites', (int) $inviteId, $scope, $reason, $now);
        }
    }
}
