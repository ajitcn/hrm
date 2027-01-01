<?php

namespace App\Modules\Access\Models;

use CodeIgniter\Model;

final class OrganizationGrantModel extends Model
{
    /** Login precedes workspace selection. Bind verification to the account's current admin grants. */
    public function loginAdminGrants(int $userId): array
    {
        return $this->db->table('hr_access_grants g')->select('g.id, g.tenant_id, g.company_id')
            ->join('hr_companies c', 'c.id = g.company_id AND c.tenant_id = g.tenant_id')
            ->where(['g.user_id' => $userId, 'g.role' => 'org_admin', 'g.branch_id' => null,
                'g.revoked_at' => null, 'c.archived_at' => null])
            ->orderBy('g.id')->get()->getResultArray();
    }

    public function isOrganizationAdmin(array $scope, int $actor): bool
    {
        return $this->db->table('hr_access_grants')->where([
            'tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'],
            'user_id' => $actor, 'role' => 'org_admin', 'branch_id' => null, 'revoked_at' => null,
        ])->countAllResults() > 0;
    }

    public function workspaceOrganizations(int $userId): array
    {
        return $this->db->table('hr_companies c')->select('c.*')->distinct()
            ->join('hr_access_grants g', 'g.company_id = c.id AND g.tenant_id = c.tenant_id')
            ->join('hr_branches b', 'b.id = g.branch_id AND b.company_id = g.company_id AND b.tenant_id = g.tenant_id', 'left')
            ->where(['g.user_id' => $userId, 'g.revoked_at' => null, 'c.archived_at' => null])
            ->groupStart()
                ->groupStart()->where('g.branch_id', null)->where('g.role', 'org_admin')->groupEnd()
                ->orGroupStart()->where('g.branch_id', null)->like('g.role', 'custom_', 'after')->groupEnd()
                ->orGroupStart()->whereIn('g.role', ['hr', 'branch_manager'])
                    ->groupStart()->where('g.branch_id', null)->orGroupStart()
                        ->where('b.id !=', null)->where('b.archived_at', null)
                    ->groupEnd()->groupEnd()
                ->groupEnd()
            ->groupEnd()
            ->orderBy('c.name')->get()->getResultArray();
    }

    public function hasCompanyHrAuthority(int $userId, array $scope): bool
    {
        return $this->db->table('hr_access_grants')->where([
            'tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'],
            'user_id' => $userId, 'branch_id' => null, 'revoked_at' => null,
        ])->whereIn('role', ['hr', 'org_admin'])->countAllResults() > 0;
    }

    public function teamGrants(int $userId, array $org): array
    {
        return $this->db->table('hr_access_grants g')->select('g.branch_id, g.role')
            ->join('hr_branches b', 'b.id = g.branch_id AND b.company_id = g.company_id AND b.tenant_id = g.tenant_id', 'left')
            ->where([
                'g.tenant_id' => $org['tenant_id'], 'g.company_id' => $org['id'],
                'g.user_id' => $userId, 'g.revoked_at' => null,
            ])
            ->whereIn('g.role', ['hr', 'branch_manager'])
            ->groupStart()
                ->groupStart()->where('g.role', 'hr')->where('g.branch_id', null)->groupEnd()
                ->orGroupStart()->where('b.id !=', null)->where('b.archived_at', null)->groupEnd()
            ->groupEnd()
            ->get()->getResultArray();
    }

    public function employeeGrants(array $employee): array
    {
        return $this->db->table('hr_access_grants')->select('id, branch_id, revoked_at')->where([
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'],
            'user_id' => $employee['user_id'], 'role' => 'employee',
        ])->orderBy('id')->get()->getResultArray();
    }

    public function activeIdsForAccount(array $scope, int $account): array
    {
        $rows = $this->db->table('hr_access_grants')->select('id')
            ->where(['tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'], 'user_id' => $account, 'revoked_at' => null])
            ->orderBy('id')->get()->getResultArray();
        return array_column($rows, 'id');
    }

    public function lockGrant(array $key): ?array
    {
        $this->db->table('hr_access_grants')->where($key)->set('id', 'id', false)->update();
        return $this->db->table('hr_access_grants')->where($key)->get()->getRowArray();
    }

    public function revokeActive(array $key, string $revokedAt): bool
    {
        $this->db->table('hr_access_grants')->where($key + ['revoked_at' => null])->update(['revoked_at' => $revokedAt]);
        return $this->db->affectedRows() === 1;
    }

    public function activateReplacement(array $key, ?int $branchId, ?array $previous, string $grantedAt): int
    {
        $values = ['granted_at' => $grantedAt, 'revoked_at' => null, 'case_review_enabled' => 0];
        if ($previous === null) {
            $this->db->table('hr_access_grants')->insert($key + $values + ['branch_id' => $branchId]);
            return (int) $this->db->insertID();
        }

        $this->db->table('hr_access_grants')->where($key + ['id' => $previous['id']])->update($values);
        return (int) $previous['id'];
    }

    public function moveEmployeeGrant(array $employee, int $grant, int $branch): bool
    {
        $this->db->table('hr_access_grants')->where([
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'],
            'user_id' => $employee['user_id'], 'role' => 'employee', 'id' => $grant,
            'branch_id' => $employee['branch_id'], 'revoked_at' => null,
        ])->update(['branch_id' => $branch, 'branch_key' => $branch]);

        return $this->db->affectedRows() === 1;
    }
}
