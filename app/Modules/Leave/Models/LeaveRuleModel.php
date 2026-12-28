<?php

namespace App\Modules\Leave\Models;

use App\Models\OrganizationScopedModel;

final class LeaveRuleModel extends OrganizationScopedModel
{
    protected $table = 'hr_leave_rules';
    protected $allowedFields = ['tenant_id', 'company_id', 'branch_id', 'type_id', 'kind', 'effective_date', 'settings', 'actor_id', 'created_at'];

    public function effective(array $scope, ?int $branch, int $type, string $kind, string $date, bool $exactScope = false): ?array
    {
        $query = $this->inOrganization($scope)->where(['type_id' => $type, 'kind' => $kind, 'effective_date <=' => $date]);
        if ($branch === null || $exactScope) {
            $query->where('branch_id', $branch);
        } else {
            $query->groupStart()->where('branch_id', $branch)->orWhere('branch_id', null)->groupEnd();
        }
        $row = $query->orderBy('branch_id', 'DESC')->orderBy('effective_date', 'DESC')->orderBy('id', 'DESC')->get(1)->getRowArray();
        if ($row !== null) {
            $row['settings'] = json_decode($row['settings'], true, flags: JSON_THROW_ON_ERROR);
        }
        return $row;
    }

    public function forOrganization(array $scope): array
    {
        return $this->inOrganization($scope)->select('hr_leave_rules.*, t.name AS type_name, b.name AS branch_name')
            ->join('hr_leave_types t', 't.id = hr_leave_rules.type_id AND t.company_id = hr_leave_rules.company_id AND t.tenant_id = hr_leave_rules.tenant_id')
            ->join('hr_branches b', 'b.id = hr_leave_rules.branch_id AND b.company_id = hr_leave_rules.company_id AND b.tenant_id = hr_leave_rules.tenant_id', 'left')
            ->orderBy('hr_leave_rules.id', 'DESC')->get(100)->getResultArray();
    }

    public function hasCreditRules(array $scope): bool
    {
        return $this->inOrganization($scope)->whereIn('kind', ['accrual', 'carry'])->get(1)->getRowArray() !== null;
    }
}
