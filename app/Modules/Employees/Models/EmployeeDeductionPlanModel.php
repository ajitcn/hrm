<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;

final class EmployeeDeductionPlanModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_deduction_plans';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'label', 'first_month', 'months',
        'amount_minor', 'percentage_basis_points', 'salary_basis_minor', 'currency',
        'created_at', 'cancelled_at', 'cancellation_reason', 'approved_at', 'closed_at', 'final_month',
    ];

    public function lifecycleAvailable(): bool
    {
        return $this->db->tableExists($this->table) && $this->db->fieldExists('final_month', $this->table);
    }

    public function listForOrganization(array $scope, ?int $employeeId = null): array
    {
        $query = $this->inOrganization($scope);
        if ($employeeId !== null) {
            $query->where('employee_id', $employeeId);
        }
        return $query->orderBy('first_month', 'DESC')->get()->getResultArray();
    }

    public function findByReference(array $scope, string $label, string $month): ?array
    {
        return $this->inOrganization($scope)->where([
            'employee_id' => $scope['employee_id'], 'label' => $label, 'first_month' => $month,
        ])->get()->getRowArray();
    }

    public function findForEmployee(array $scope, int $id): ?array
    {
        return $this->inOrganization($scope)->where(['employee_id' => $scope['employee_id'], 'id' => $id])->get()->getRowArray();
    }

    public function cancelForEmployee(array $scope, int $id, string $time, string $reason): bool
    {
        // A repeated cancellation preserves the original timestamp and reason.
        $query = $this->inOrganization($scope)->where(['employee_id' => $scope['employee_id'], 'id' => $id, 'cancelled_at' => null]);
        if ($this->lifecycleAvailable()) {
            $query->where('closed_at', null);
        }
        $query->update(['cancelled_at' => $time, 'cancellation_reason' => $reason]);
        return $this->db->affectedRows() === 1;
    }

    public function updateLifecycle(array $scope, int $id, array $values): void
    {
        $this->inOrganization($scope)->where(['employee_id' => $scope['employee_id'], 'id' => $id])->update($values);
    }

    public function dueForClosure(array $scope, string $currentMonth, ?int $branch, int $actor, ?array $allowedBranches = null): array
    {
        $table = $this->table;
        $query = $this->inOrganization($scope)->select("$table.*, e.name AS employee_name")
            ->join('hr_employees e', "e.id = $table.employee_id AND e.tenant_id = $table.tenant_id AND e.company_id = $table.company_id")
            ->where(["$table.closed_at" => null, "$table.cancelled_at" => null])
            ->where("$table.approved_at !=", null)->where("$table.final_month <", $currentMonth)
            ->groupStart()->where('e.user_id !=', $actor)->orWhere('e.user_id', null)->groupEnd();
        if ($branch !== null) {
            $query->where('e.branch_id', $branch);
        }
        return $this->inBranches($query, $allowedBranches, 'e.branch_id')->orderBy("$table.final_month")->orderBy("$table.id")->get()->getResultArray();
    }
}
