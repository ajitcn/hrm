<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class ProfileRequestModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_profile_requests';
    protected $allowedFields = ['tenant_id', 'company_id', 'employee_id', 'actor_id', 'created_at', 'status',
        'changes', 'previous_values', 'reviewer_id', 'reviewed_at'];

    public function forEmployee(array $employee): array
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id'])
            ->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function reviewQueue(array $scope, ?array $branches, int $actor): BaseBuilder
    {
        $requests = $this->table;
        $query = $this->inOrganization($scope)
            ->join('hr_employees e', "e.id = $requests.employee_id AND e.tenant_id = $requests.tenant_id AND e.company_id = $requests.company_id")
            ->where(["$requests.status" => 'pending', 'e.user_id !=' => $actor]);
        if ($branches !== null) {
            $query->whereIn('e.branch_id', $branches ?: [0]);
        }
        return $query;
    }

    public function review(array $employee, int $requestId, array $values): bool
    {
        $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'id' => $requestId, 'status' => 'pending'])
            ->update($values);
        return $this->db->affectedRows() === 1;
    }

    public function pendingCount(array $employee): int
    {
        return $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'status' => 'pending'])->countAllResults();
    }
}
