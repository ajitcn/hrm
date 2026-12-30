<?php

declare(strict_types=1);

namespace App\Modules\Leave\Models;

use App\Models\OrganizationScopedModel;

final class LeavePolicyModel extends OrganizationScopedModel
{
    protected $table = 'hr_leave_policy_versions';
    protected $allowedFields = ['tenant_id', 'company_id', 'policy_id', 'effective_date', 'settings', 'actor_id', 'created_at'];

    public function configured(array $scope): bool
    {
        return $this->db->tableExists($this->table) && $this->inOrganization($scope)->select('id')->get(1)->getRowArray() !== null;
    }

    public function revision(array $scope, int $policy, string $date): ?array
    {
        if (!$policy || !$this->db->tableExists($this->table)) {
            return null;
        }
        $row = $this->inOrganization($scope)->where(['policy_id' => $policy, 'effective_date <=' => $date])
            ->orderBy('effective_date', 'DESC')->orderBy('id', 'DESC')->get(1)->getRowArray();
        if ($row !== null) {
            $row['settings'] = json_decode($row['settings'], true, flags: JSON_THROW_ON_ERROR);
        }
        return $row;
    }

    public function assignments(array $employee): array
    {
        return $this->db->table('hr_employee_history')->select('effective_date, details')
            ->where(['tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'],
                'employee_id' => $employee['id'], 'kind' => 'assignment'])
            ->like('details', '"leave_id"')->orderBy('effective_date', 'DESC')->orderBy('id', 'DESC')
            ->get()->getResultArray();
    }
}
