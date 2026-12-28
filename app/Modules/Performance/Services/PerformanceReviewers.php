<?php

namespace App\Modules\Performance\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Models\OrganizationReadModel;
use CodeIgniter\Database\BaseConnection;

final class PerformanceReviewers
{
    private OrganizationReadModel $organizations;

    public function __construct(BaseConnection $db)
    {
        $this->organizations = new OrganizationReadModel($db);
    }

    public function choices(array $org, array $scope, int $employeeAccount, int $branch): array
    {
        $grants = $this->organizations->grants($scope)->where('g.revoked_at', null)
            ->groupStart()->where('g.branch_id', null)->orWhere('g.branch_id', $branch)->groupEnd()
            ->groupStart()->whereIn('g.role', ['org_admin', 'hr'])->orLike('g.role', 'custom_', 'after')->groupEnd()
            ->orderBy('email')->get()->getResultArray();
        $eligible = [];
        foreach (array_column($grants, 'email', 'user_id') as $id => $email) {
            if ($this->canAssign($org, (int) $id, $employeeAccount, $branch)) {
                $eligible[$id] = $email ?: 'Account #' . $id;
            }
        }
        return $eligible;
    }

    public function canAssign(array $org, int $reviewer, int $employeeAccount, int $branch): bool
    {
        if ($reviewer === $employeeAccount) {
            return false;
        }
        $account = auth()->getProvider()->findById($reviewer);
        if ($account === null || ! $account->isActivated() || $account->isBanned()) {
            return false;
        }
        $permissions = AdminAccess::permissionsForBranch(AdminAccess::organizationAccess($reviewer, $org), $branch);
        return AdminAccess::canViewEmployees($permissions)
            && in_array('performance_approve', $permissions, true) && in_array('payroll_inputs', $permissions, true);
    }

    public function withLabels(array $scope, array $reviews): array
    {
        $ids = array_values(array_unique(array_filter(array_column($reviews, 'assigned_reviewer_id'))));
        $labels = $ids === [] ? [] : array_column(
            $this->organizations->grants($scope)->whereIn('g.user_id', $ids)->get()->getResultArray(), 'email', 'user_id',
        );
        foreach ($reviews as &$review) {
            $id = $review['assigned_reviewer_id'] ?? null;
            $review['reviewer_label'] = $id === null ? 'Any authorized reviewer' : ($labels[$id] ?? 'Account #' . $id);
        }
        unset($review);
        return $reviews;
    }
}
