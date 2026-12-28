<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class PayrollDeductionPlanInputModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_deduction_plan_inputs';
    protected $primaryKey = 'input_id';
    protected $useAutoIncrement = false;
    protected $allowedFields = ['input_id', 'plan_id', 'tenant_id', 'company_id', 'employee_id', 'month_start', 'authorization_reference'];

    public function forEmployee(array $employee): array
    {
        return $this->sources($employee)->get()->getResultArray();
    }

    public function forInput(array $employee, int $inputId): ?array
    {
        return $this->sources($employee)->where($this->table . '.input_id', $inputId)->get(1)->getRowArray();
    }

    private function sources(array $employee): BaseBuilder
    {
        $table = $this->table;
        return $this->inOrganization($employee)->select("$table.*, p.label AS plan_label, p.amount_minor, p.currency")
            ->join('hr_employee_deduction_plans p', "p.id = $table.plan_id AND p.tenant_id = $table.tenant_id"
                . " AND p.company_id = $table.company_id AND p.employee_id = $table.employee_id")
            ->where("$table.employee_id", $employee['id']);
    }
}
