<?php

namespace App\Modules\Cases\Models;

use App\Modules\Organizations\Models\OrganizationReadModel;
use CodeIgniter\Database\BaseConnection;

final class CaseStaffModel
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function eligible(array $scope, string $permission, ?int $userId = null, bool $sharedReview = false): array
    {
        $organization = ['tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id']];
        // HR inherits case access. For shared review, other roles still need a reviewer grant.
        $roles = $sharedReview ? ['hr'] : ['org_admin', 'hr'];
        foreach ((new OrganizationReadModel($this->db))->catalog($organization, 'role') as $role) {
            $permissions = json_decode($role['permissions'], true);
            if (is_array($permissions) && in_array($permission, $permissions, true)) {
                $roles[] = 'custom_' . $role['id'];
            }
        }

        $tables = config('Auth')->tables;
        $query = $this->db->table('hr_access_grants g')->distinct()
            ->select('g.user_id, g.branch_id, ai.secret AS email')
            ->join($tables['users'] . ' u', 'u.id = g.user_id')
            ->join($tables['identities'] . ' ai', "ai.user_id = g.user_id AND ai.type = 'email_password'", 'left')
            ->join('hr_branches b', 'b.id = g.branch_id AND b.tenant_id = g.tenant_id AND b.company_id = g.company_id', 'left')
            ->where([
                'g.tenant_id' => $scope['tenant_id'], 'g.company_id' => $scope['company_id'], 'g.revoked_at' => null,
                'u.active' => 1, 'u.deleted_at' => null,
            ])
            ->groupStart()->where('u.status', null)->orWhere('u.status !=', 'banned')->groupEnd();
        $query->groupStart()->groupStart()->where('g.branch_id', null)->whereIn('g.role', $roles ?: [''])->groupEnd();
        if ($permission === 'case_review') {
            // A branch HR grant can confer review only in its own active branch.
            $query->orGroupStart()->where(['g.role' => 'hr', 'b.archived_at' => null])
                ->where('b.id !=', null);
            if (isset($scope['branch_id'])) {
                $query->where('g.branch_id', $scope['branch_id']);
            }
            $query->groupEnd();
        }
        $query->groupEnd();
        if ($userId !== null) {
            $query->where('g.user_id', $userId);
        }
        return $query->orderBy('email')->orderBy('g.user_id')->get()->getResultArray();
    }
}
