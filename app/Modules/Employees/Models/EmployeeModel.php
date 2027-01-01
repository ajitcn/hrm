<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;

use DomainException;

final class EmployeeModel extends OrganizationScopedModel
{
    protected $table = 'hr_employees';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'branch_id', 'user_id', 'name', 'active',
        'department_id', 'designation_id', 'onboarding_profile', 'manager_id',
        'shift_id', 'weekly_off_id', 'attendance_id', 'leave_id',
    ];

    public function listForOrganization(array $scope, ?array $branches = null): array
    {
        return $this->inBranches($this->inOrganization($scope), $branches, 'hr_employees.branch_id')
            ->select('hr_employees.*, o.email AS unlinked_email, o.invite_id AS login_invite_id, i.expires_at, i.revoked_at')
            ->join('hr_employee_onboarding o', 'o.employee_id = hr_employees.id AND o.company_id = hr_employees.company_id'
                . ' AND o.tenant_id = hr_employees.tenant_id AND hr_employees.user_id IS NULL', 'left')
            ->join('hr_invites i', 'i.id = o.invite_id AND i.company_id = o.company_id AND i.tenant_id = o.tenant_id', 'left')
            ->orderBy('hr_employees.name')->get()->getResultArray();
    }

    public function forAttendanceLocationSetup(array $scope, ?array $branchIds, int $actor, string $search): array
    {
        if ($branchIds === []) {
            return [];
        }
        $query = $this->inOrganization($scope)->select('hr_employees.id, hr_employees.name, b.name AS branch_name')
            ->join('hr_branches b', 'b.id = hr_employees.branch_id AND b.tenant_id = hr_employees.tenant_id AND b.company_id = hr_employees.company_id')
            ->where(['hr_employees.active' => 1, 'b.archived_at' => null])
            ->groupStart()->where('hr_employees.user_id !=', $actor)->orWhere('hr_employees.user_id', null)->groupEnd();
        if ($branchIds !== null) {
            $query->whereIn('hr_employees.branch_id', $branchIds);
        }
        if ($search !== '') {
            $query->groupStart()->like('hr_employees.name', $search)->orLike('b.name', $search)->groupEnd();
        }
        return $query->orderBy('hr_employees.name')->orderBy('hr_employees.id')->get()->getResultArray();
    }

    public function activeReportingRoster(array $scope, ?array $branches = null): array
    {
        $query = $this->db->table('hr_employees e')->select('e.id, e.name, e.manager_id, e.branch_id, b.name AS branch, d.name AS designation')
            ->join('hr_branches b', 'b.id = e.branch_id AND b.company_id = e.company_id AND b.tenant_id = e.tenant_id')
            ->join('hr_org_catalog d', "d.id = e.designation_id AND d.tenant_id = e.tenant_id AND d.company_id = e.company_id AND d.kind = 'designation'", 'left')
            ->where(['e.tenant_id' => $scope['tenant_id'], 'e.company_id' => $scope['company_id'], 'e.active' => 1, 'b.archived_at' => null]);
        return $this->inBranches($query, $branches, 'e.branch_id')->orderBy('e.name')->orderBy('e.id')->get()->getResultArray();
    }

    public function reportingAssignments(array $scope): array
    {
        return $this->inOrganization($scope)->select('id, name, manager_id, active')->get()->getResultArray();
    }

    public function bulkCandidates(array $scope, int $actor, string $search, int $branch, int $limit, int $offset, ?array $branches = null): array
    {
        $query = $this->inOrganization($scope)
            ->select('hr_employees.id, hr_employees.name, hr_employees.branch_id, n.number, d.name AS designation')
            ->join('hr_employee_numbers n', 'n.employee_id = hr_employees.id AND n.tenant_id = hr_employees.tenant_id AND n.company_id = hr_employees.company_id', 'left')
            ->join('hr_org_catalog d', "d.id = hr_employees.designation_id AND d.tenant_id = hr_employees.tenant_id AND d.company_id = hr_employees.company_id AND d.kind = 'designation'", 'left')
            ->where('hr_employees.active', 1)
            ->groupStart()->where('hr_employees.user_id !=', $actor)->orWhere('hr_employees.user_id', null)->groupEnd();
        if ($branch > 0) {
            $query->where('hr_employees.branch_id', $branch);
        }
        if ($search !== '') {
            $query->groupStart()->like('hr_employees.name', $search)->orLike('n.number', $search)->groupEnd();
        }

        return $this->inBranches($query, $branches, 'hr_employees.branch_id')
            ->orderBy('hr_employees.name')->orderBy('hr_employees.id')->get($limit, $offset)->getResultArray();
    }

    public function activeIdsAfter(array $scope, int $after): array
    {
        return array_map('intval', array_column($this->inOrganization($scope)->select('id')->where(['active' => 1, 'id >' => $after])
            ->orderBy('id')->get(100)->getResultArray(), 'id'));
    }

    public function dashboardAssignments(array $employee): array
    {
        $query = $this->db->table('hr_org_catalog')->select('kind, name, details')
            ->where(['tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id']])
            ->groupStart();
        foreach (['department', 'designation', 'shift', 'weekly_off'] as $kind) {
            // OR joins assignment pairs. Both the category and the saved ID must match.
            $query->orGroupStart()
                ->where('kind', $kind)
                ->where('id', $employee[$kind . '_id'] ?? null)
                ->groupEnd();
        }
        return array_column($query->groupEnd()->get()->getResultArray(), null, 'kind');
    }

    public function activeManagerId(array $scope, int $id): ?int
    {
        if ($id <= 0) {
            return null;
        }
        $manager = $this->inOrganization($scope)->select('id')
            ->where(['id' => $id, 'active' => 1])->get(1)->getRowArray();

        return $manager ? (int) $manager['id'] : null;
    }

    public function reportingManagerAccount(array $employee): ?int
    {
        if (empty($employee['manager_id'])) {
            return null;
        }
        $manager = $this->inOrganization($employee)->select('user_id')
            ->where(['id' => $employee['manager_id'], 'active' => 1])->get()->getRowArray();
        return isset($manager['user_id']) ? (int) $manager['user_id'] : null;
    }

    public function activeForAccount(int $userId): ?array
    {
        $employee = $this->db->table('hr_employees e')
            ->select('e.*, b.name AS branch_name, b.timezone, c.name AS company_name, m.name AS manager_name')
            ->join('hr_branches b', 'b.id = e.branch_id AND b.company_id = e.company_id AND b.tenant_id = e.tenant_id')
            ->join('hr_companies c', 'c.id = e.company_id AND c.tenant_id = e.tenant_id')
            ->join('hr_employees m', 'm.id = e.manager_id AND m.company_id = e.company_id AND m.tenant_id = e.tenant_id', 'left')
            ->where(['e.user_id' => $userId, 'e.active' => 1, 'c.archived_at' => null, 'b.archived_at' => null])->get()->getRowArray();
        if ($employee === null) {
            return null;
        }

        $grantScope = [
            'user_id' => $userId,
            'tenant_id' => $employee['tenant_id'],
            'company_id' => $employee['company_id'],
            'role' => 'employee',
        ];
        $grants = $this->db->table('hr_access_grants')->select('revoked_at')->where($grantScope)->get()->getResultArray();
        // Directly linked employee records predate employee invitations and may have no employee grant.
        foreach ($grants as $grant) {
            if ($grant['revoked_at'] === null) {
                return $employee;
            }
        }
        return $grants === [] ? $employee : null;
    }

    public function requireInOrganization(array $scope, ?int $id, bool $activeOnly = false, ?array $branches = null): array
    {
        $query = $this->inOrganization($scope)->where('id', $id);
        if ($activeOnly) {
            $query->where('active', 1);
        }
        return $this->inBranches($query, $branches)->get()->getRowArray() ?? throw new DomainException('Select an employee from this organization.');
    }

    public function updateInOrganization(array $scope, int $id, array $values): void
    {
        $fields = array_diff($this->allowedFields, ['tenant_id', 'company_id']);
        $this->inOrganization($scope)->where('id', $id)->update(array_intersect_key($values, array_flip($fields)));
    }

    public function lockForChange(array $scope, int $id): void
    {
        // Use a write lock on the employee row on MySQL and SQLite.
        $this->inOrganization($scope)->where('id', $id)->set('id', 'id', false)->update();
    }

    public function lockAtExpectedBranch(array $scope, int $id, bool $activeOnly = false): array
    {
        $this->lockForChange($scope, $id);
        $employee = $this->requireInOrganization($scope, $id, $activeOnly);
        // The caller authorized the previous placement before entering the transaction.
        if (isset($scope['branch_id']) && (int) $scope['branch_id'] !== (int) $employee['branch_id']) {
            throw new DomainException('The employee’s branch changed. Refresh and try again.');
        }
        return $employee;
    }

    public function idForAccount(array $scope, int $account): ?int
    {
        $employee = $this->inOrganization($scope)->select('id')->where('user_id', $account)->get(1)->getRowArray();
        return $employee === null ? null : (int) $employee['id'];
    }

    public function lockOrganizationForPayroll(array $scope): void
    {
        // Capture salary and employment facts under the same locks their writers acquire.
        $this->inOrganization($scope)->set('id', 'id', false)->update();
    }
}
