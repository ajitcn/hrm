<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class BangladeshPayrollModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_bd_workpapers';

    public function latest(array $scope, int $calculation, int $employee): ?array
    {
        return $this->employee($scope, $calculation, $employee)->orderBy('revision', 'DESC')->get(1)->getRowArray();
    }

    public function latestForCalculation(array $scope, int $calculation): array
    {
        $table = $this->table;
        $rows = $this->inOrganization($scope)->select("$table.*")
            ->join("$table newer", "newer.tenant_id = $table.tenant_id AND newer.company_id = $table.company_id"
                . " AND newer.calculation_id = $table.calculation_id AND newer.employee_id = $table.employee_id"
                . " AND newer.revision > $table.revision", 'left')
            ->where(["$table.calculation_id" => $calculation, 'newer.id' => null])->get()->getResultArray();
        return array_column($rows, null, 'employee_id');
    }

    public function request(array $scope, int $actor, string $key): ?array
    {
        return $this->inOrganization($scope)->where(['prepared_by' => $actor, 'request_key' => $key])->get()->getRowArray();
    }

    public function history(array $scope, int $calculation, int $employee): array
    {
        return $this->employee($scope, $calculation, $employee)->orderBy('revision', 'DESC')->get(25)->getResultArray();
    }

    public function append(array $data): int
    {
        $this->db->table($this->table)->insert($data);
        return (int) $this->db->insertID();
    }

    public function review(array $scope, int $calculation, int $employee, int $id, string $expected, array $review): bool
    {
        $this->employee($scope, $calculation, $employee)->where(['id' => $id, 'state' => $expected])->update($review);
        return $this->db->affectedRows() === 1;
    }

    private function employee(array $scope, int $calculation, int $employee): BaseBuilder
    {
        return $this->inOrganization($scope)->where(['calculation_id' => $calculation, 'employee_id' => $employee]);
    }
}
