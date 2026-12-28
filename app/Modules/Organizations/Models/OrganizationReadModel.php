<?php

namespace App\Modules\Organizations\Models;

use App\Models\OrganizationScopedModel;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseBuilder;

final class OrganizationReadModel extends OrganizationScopedModel
{
    protected $table = 'hr_branches';
    public function overviewMetrics(array $scope, array $permissions): array
    {
        $db = $this->db;
        $metrics = [];
        if (in_array('branches', $permissions, true)) {
            $metrics['branches'] = ['Active branches', 'building',
                $db->table('hr_branches')->where($scope + ['archived_at' => null])->countAllResults()];
        }
        if (in_array('employees', $permissions, true)) {
            $metrics['employees'] = ['Active employee records', 'people',
                $db->table('hr_employees')->where($scope + ['active' => 1])->countAllResults()];
        }
        if (in_array('users', $permissions, true)) {
            $metrics['users'] = ['Pending invitations', 'mail', $db->table('hr_invites i')
                ->join('hr_branches b', 'b.id = i.branch_id AND b.tenant_id = i.tenant_id AND b.company_id = i.company_id', 'left')
                ->where(['i.tenant_id' => $scope['tenant_id'], 'i.company_id' => $scope['company_id'],
                    'i.role !=' => 'org_admin', 'i.accepted_at' => null, 'i.revoked_at' => null,
                    'i.expires_at >' => Administration::now(), 'b.archived_at' => null])->countAllResults()];
        }
        return $metrics;
    }

    public function activeHeadcountByDepartment(array $scope, array $branches): array
    {
        return $this->db->table('hr_employees e')->select('d.id, d.name, COUNT(e.id) AS people', false)
            ->join('hr_org_catalog d', "d.id = e.department_id AND d.tenant_id = e.tenant_id AND d.company_id = e.company_id AND d.kind = 'department'", 'left')
            ->where(['e.tenant_id' => $scope['tenant_id'], 'e.company_id' => $scope['company_id'], 'e.active' => 1])
            ->whereIn('e.branch_id', $branches ?: [0])->groupBy(['d.id', 'd.name'])
            ->orderBy('people', 'DESC')->orderBy('d.name')->get()->getResultArray();
    }

    public function grants(array $scope): BaseBuilder
    {
        $identities = config('Auth')->tables['identities'];
        return $this->db->table('hr_access_grants g')
            ->select('g.id, g.user_id, g.branch_id, g.role, g.revoked_at, ai.secret AS email')
            ->join($identities . ' ai', "ai.user_id = g.user_id AND ai.type = 'email_password'", 'left')
            ->where(['g.company_id' => $scope['company_id'], 'g.tenant_id' => $scope['tenant_id']]);
    }

    public function currentEmployeeGrants(array $scope, ?int $id = null): array
    {
        return $this->employeeGrants($scope, id: $id);
    }

    public function employeeGrants(array $scope, bool $revoked = false, ?int $id = null): array
    {
        $accounts = config('Auth')->tables['users'];
        $query = $this->grants($scope)
            ->select('g.granted_at, e.id AS employee_id, e.name AS employee_name, e.branch_id AS employee_branch_id, n.number AS employee_number, b.name AS grant_branch')
            ->select('e.active AS employee_active, u.active AS account_active, u.deleted_at AS account_deleted_at, u.status AS account_status, home.archived_at AS home_archived_at, b.archived_at AS grant_branch_archived_at')
            ->join('hr_employees e', 'e.user_id = g.user_id AND e.tenant_id = g.tenant_id AND e.company_id = g.company_id')
            ->join('hr_employee_numbers n', 'n.employee_id = e.id AND n.tenant_id = e.tenant_id AND n.company_id = e.company_id', 'left')
            ->join($accounts . ' u', 'u.id = g.user_id')
            ->join('hr_branches home', 'home.id = e.branch_id AND home.tenant_id = e.tenant_id AND home.company_id = e.company_id')
            ->join('hr_branches b', 'b.id = g.branch_id AND b.tenant_id = g.tenant_id AND b.company_id = g.company_id', 'left');
        if ($revoked) {
            $query->where('g.revoked_at !=', null)->orderBy('g.revoked_at', 'DESC');
        } else {
            $query->where(['g.revoked_at' => null, 'e.active' => 1, 'u.active' => 1, 'u.deleted_at' => null, 'home.archived_at' => null])
                ->groupStart()->where('u.status', null)->orWhere('u.status !=', 'banned')->groupEnd()
                ->groupStart()->where('g.branch_id', null)
                    ->orGroupStart()->where('b.id !=', null)->where('b.archived_at', null)->groupEnd()
                ->groupEnd();
        }
        if ($id !== null) {
            $query->where('g.id', $id);
        }
        return $query->orderBy('e.name')->orderBy('e.id')->orderBy('g.role')->orderBy('b.name')->orderBy('g.id')->get()->getResultArray();
    }

    public function branches(array $scope, ?array $branches = null): array
    {
        return $this->inBranches($this->inOrganization($scope), $branches, 'id')->orderBy('name')->get()->getResultArray();
    }

    public function searchActiveBranches(array $scope, ?array $branchIds, string $name): array
    {
        if ($branchIds === []) {
            return [];
        }

        $query = $this->inOrganization($scope)->select('id, name')->where('archived_at', null);
        $hasAddress = $this->db->fieldExists('address', $this->table);
        if ($hasAddress) {
            $query->select('address');
        }
        if ($name !== '') {
            $query->groupStart()->like('name', $name);
            if ($hasAddress) {
                $query->orLike('address', $name);
            }
            $query->groupEnd();
        }
        if ($branchIds !== null) {
            $query->whereIn('id', $branchIds);
        }

        return $query->orderBy('name')->orderBy('id')->get()->getResultArray();
    }

    public function activeBranch(array $scope, int $branch): ?array
    {
        return $this->inOrganization($scope)->where(['id' => $branch, 'archived_at' => null])->get()->getRowArray();
    }

    public function branchName(array $scope, int $id): string
    {
        return $this->inOrganization($scope)->select('name')->where('id', $id)->get()->getRowArray()['name'] ?? '';
    }

    public function branchTimezone(array $scope, int $branchId): ?string
    {
        return $this->inOrganization($scope)->select('timezone')->where('id', $branchId)->get()->getRowArray()['timezone'] ?? null;
    }

    public function activeCompany(int $id, ?int $tenant = null): ?array
    {
        $query = $this->db->table('hr_companies')->where(['id' => $id, 'archived_at' => null]);
        if ($tenant !== null) {
            $query->where('tenant_id', $tenant);
        }
        return $query->get()->getRowArray();
    }

    public function lock(array $scope): void
    {
        // Leave writes and policy revisions acquire the same company lock before any employee locks.
        $this->db->table('hr_companies')->where(['id' => $scope['company_id'], 'tenant_id' => $scope['tenant_id']])
            ->set('id', 'id', false)->update();
    }

    public function catalog(array $scope, ?string $kind = null): array
    {
        $query = $this->db->table('hr_org_catalog')->where($scope);
        if ($kind !== null) {
            $query->where('kind', $kind);
        }
        return $query->orderBy('name')->get()->getResultArray();
    }

    public function shiftOptions(array $scope): array
    {
        return array_values(array_filter($this->catalog($scope, 'shift'), static fn (array $shift): bool =>
            AttendanceDates::sameDayShift($shift['details'] ?? '')));
    }

    public function invitations(array $scope): array
    {
        return $this->db->table('hr_invites')->where($scope)->where('role !=', 'org_admin')
            ->select('id, email, role, branch_id, accepted_at, expires_at, revoked_at')->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function pendingInviteIdsForAccount(array $scope, int $account, string $now): array
    {
        $identities = config('Auth')->tables['identities'];
        $rows = $this->db->table('hr_invites i')->select('i.id')->distinct()
            ->join($identities . ' ai', "ai.secret = i.email AND ai.type = 'email_password'")
            ->where([
                'i.tenant_id' => $scope['tenant_id'], 'i.company_id' => $scope['company_id'], 'ai.user_id' => $account,
                'i.accepted_at' => null, 'i.revoked_at' => null, 'i.expires_at >' => $now,
            ])->orderBy('i.id')->get()->getResultArray();
        return array_column($rows, 'id');
    }
}
