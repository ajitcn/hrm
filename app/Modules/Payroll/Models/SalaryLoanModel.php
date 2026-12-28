<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class SalaryLoanModel extends OrganizationScopedModel
{
    protected $table = 'hr_salary_loans';

    public function directory(array $scope): BaseBuilder
    {
        $table = $this->table;
        return $this->inOrganization($scope)->select("$table.*, e.name AS employee_name, e.user_id AS employee_user_id, b.name AS branch_name")
            ->join('hr_employees e', "e.id = $table.employee_id AND e.tenant_id = $table.tenant_id AND e.company_id = $table.company_id")
            ->join('hr_branches b', "b.id = $table.branch_id AND b.tenant_id = $table.tenant_id AND b.company_id = $table.company_id");
    }

    public function record(array $scope, int $id): ?array
    {
        return $this->directory($scope)->where("$this->table.id", $id)->get()->getRowArray();
    }

    public function reference(array $scope, int $employee, string $reference): ?array
    {
        return $this->inOrganization($scope)->where(['employee_id' => $employee, 'reference' => $reference])->get()->getRowArray();
    }

    public function append(array $loan): int
    {
        $this->db->table($this->table)->insert($loan);
        return (int) $this->db->insertID();
    }
}
