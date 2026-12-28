<?php

namespace App\Modules\Organizations\Models;

use App\Models\OrganizationScopedModel;

final class PolicyDefaultsModel extends OrganizationScopedModel
{
    protected $table = 'hr_policy_defaults';
    protected $allowedFields = ['tenant_id', 'company_id', 'branch_id', 'kind', 'effective_date', 'settings', 'created_by', 'created_at'];

    public function hasHoursPolicy(array $scope, string $through): bool
    {
        return $this->inOrganization($scope)->select('id')
            ->where(['kind' => 'work', 'effective_date <=' => $through])
            ->like('settings', '"minimum_hours":{')->limit(1)->get()->getRowArray() !== null;
    }

    public function onDate(array $scope, ?int $branch, string $kind, string $date): ?array
    {
        return $this->inOrganization($scope)
            ->where(['branch_id' => $branch, 'kind' => $kind, 'effective_date <=' => $date])
            ->orderBy('effective_date', 'DESC')->orderBy('id', 'DESC')->limit(1)->get()->getRowArray();
    }

    public function revisions(array $scope, ?int $branch, string $kind): array
    {
        return $this->inOrganization($scope)
            ->select('effective_date')->where(['branch_id' => $branch, 'kind' => $kind])
            ->distinct()->orderBy('effective_date', 'DESC')->limit(50)->get()->getResultArray();
    }
}
