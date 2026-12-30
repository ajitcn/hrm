<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;

use DomainException;

final class EmployeeOnboardingModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_onboarding';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'branch_id', 'name', 'email', 'department_id', 'designation_id',
        'onboarding_profile', 'manager_id', 'shift_id', 'weekly_off_id', 'attendance_id', 'leave_id', 'opening_leave_snapshot',
    ];

    public function pendingForOrganization(array $scope, ?array $branches = null): array
    {
        return $this->inBranches($this->inOrganization($scope), $branches, 'hr_employee_onboarding.branch_id')
            ->select('hr_employee_onboarding.*, i.expires_at, i.revoked_at')
            ->join('hr_invites i', 'i.id = hr_employee_onboarding.invite_id AND i.tenant_id = hr_employee_onboarding.tenant_id'
                . ' AND i.company_id = hr_employee_onboarding.company_id', 'left')
            ->where('hr_employee_onboarding.employee_id', null)->orderBy('hr_employee_onboarding.name')->get()->getResultArray();
    }

    public function requirePending(array $scope, ?int $id, ?array $branches = null): array
    {
        return $this->inBranches($this->inOrganization($scope), $branches)->where(['id' => $id, 'employee_id' => null])->get()->getRowArray()
            ?? throw new DomainException('Select a pending employee from this organization.');
    }

    public function changeUnlinkedContact(array $scope, array $draft, string $email, int $branch): void
    {
        if ($draft['invite_id'] !== null && $this->db->table('hr_invites')->where([
            'tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'], 'id' => $draft['invite_id'],
            'onboarding_id' => $draft['id'], 'accepted_at' => null, 'revoked_at' => null, 'expires_at >' => gmdate('Y-m-d\TH:i:s\Z'),
        ])->countAllResults()) {
            throw new DomainException('Cancel the pending invitation before changing the work email or branch.');
        }
        $this->inOrganization($scope)->where(['id' => $draft['id'], 'employee_id' => $draft['employee_id']])
            ->update(['email' => $email, 'branch_id' => $branch, 'invite_id' => null]);
    }

    public function unlinked(array $scope, int $employeeId): array
    {
        return $this->inOrganization($scope)->where('employee_id', $employeeId)->get()->getRowArray()
            ?? throw new DomainException('The original employee record is unavailable.');
    }

    /** After HR completes the record, only an active employee without a login may still be invited. */
    public function lockInvitable(array $scope, int $id): array
    {
        $draft = $this->lockRow($scope, $id);
        if ($draft['employee_id'] !== null) {
            $employee = (new EmployeeModel($this->db))->lockAtExpectedBranch($scope, (int) $draft['employee_id'], true);
            if ($employee['user_id'] !== null || (int) $employee['branch_id'] !== (int) $draft['branch_id']) {
                throw new DomainException('The employee account or branch has changed.');
            }
        }
        return $draft;
    }

    public function lockPending(array $scope, int $id): array
    {
        $draft = $this->lockRow($scope, $id);
        if ($draft['employee_id'] !== null) {
            throw new DomainException('Select a pending employee from this organization.');
        }
        return $draft;
    }

    private function lockRow(array $scope, int $id): array
    {
        // Serialize setup edits with invitation acceptance before reading the current draft.
        $query = $this->inOrganization($scope)->where('id', $id);
        if ($this->db->DBDriver === 'MySQLi') {
            return $this->db->query($query->getCompiledSelect() . ' FOR UPDATE')->getRowArray()
                ?? throw new DomainException('Select a pending employee from this organization.');
        }
        $query->set('id', 'id', false)->update();
        return $this->inOrganization($scope)->where('id', $id)->get()->getRowArray()
            ?? throw new DomainException('Select an employee from this organization.');
    }

    public function updatePending(array $scope, int $id, ?int $inviteId, array $values, bool $keepInvitation = false): void
    {
        $condition = ['id' => $id, 'employee_id' => null, 'invite_id' => $inviteId];
        $fields = array_diff($this->allowedFields, ['tenant_id', 'company_id']);
        $changes = array_intersect_key($values, array_flip($fields));
        // A concurrent invitation or activation invalidates this edit.
        $this->inOrganization($scope)->where($condition)->update($changes + ['invite_id' => $keepInvitation ? $inviteId : null]);
        if ($this->db->affectedRows() === 0 && ! $this->inOrganization($scope)->where($condition)->countAllResults()) {
            throw new DomainException('The employee details changed. Refresh and try again.');
        }
    }
}
