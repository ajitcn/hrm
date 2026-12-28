<?php

namespace App\Modules\Attendance\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class OvertimeRequestModel extends OrganizationScopedModel
{
    protected $table = 'hr_overtime_requests';

    public function visible(array $scope, ?array $branches, ?int $owner): BaseBuilder
    {
        $table = $this->table;
        return $this->scopedRequests($scope, $branches, $owner)
            ->select("$table.*, e.name AS employee_name, b.name AS branch_name, p.state AS payroll_state")
            ->join('hr_payroll_inputs p', "p.id = $table.payroll_input_id AND p.tenant_id = $table.tenant_id AND p.company_id = $table.company_id"
                . " AND p.employee_id = $table.employee_id", 'left');
    }

    public function scopedRequests(array $scope, ?array $branches, ?int $owner = null): BaseBuilder
    {
        $table = $this->table;
        $query = $this->inOrganization($scope)
            ->join('hr_employees e', "e.id = $table.employee_id AND e.tenant_id = $table.tenant_id AND e.company_id = $table.company_id")
            ->join('hr_branches b', "b.id = $table.branch_id AND b.tenant_id = $table.tenant_id AND b.company_id = $table.company_id");
        if ($branches !== null) {
            $query->whereIn("$table.branch_id", $branches ?: [0])->whereIn('e.branch_id', $branches ?: [0]);
        }
        if ($owner !== null) {
            $query->where("$table.employee_id", $owner);
        }
        return $query;
    }

    public function record(array $scope, int $id, ?array $branches, ?int $owner): ?array
    {
        return $this->visible($scope, $branches, $owner)->where("$this->table.id", $id)->get()->getRowArray();
    }

    public function directory(array $scope, ?array $branches, ?int $owner, array $filters, int $page): array
    {
        $query = $this->visible($scope, $branches, $owner);
        if ($filters['q'] !== '') {
            $query->groupStart()->like('e.name', $filters['q'])->orLike("$this->table.work_date", $filters['q'])->groupEnd();
        }
        if ($filters['status'] !== '') {
            $query->where("$this->table.status", $filters['status']);
        }
        $count = $query->countAllResults(false);
        return [$query->orderBy("$this->table.work_date", 'DESC')->orderBy("$this->table.id", 'DESC')
            ->get(30, ($page - 1) * 30)->getResultArray(), $count];
    }

    public function byDay(array $employee, string $date): ?array
    {
        return $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'work_date' => $date])->get()->getRowArray();
    }

    public function byRequest(array $employee, string $key): ?array
    {
        return $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'request_key' => $key])->get()->getRowArray();
    }

    public function linkedInput(array $scope, int $input): ?array
    {
        return $this->inOrganization($scope)->where('payroll_input_id', $input)->get()->getRowArray();
    }

    public function add(array $record): int
    {
        $this->db->table($this->table)->insert($record);
        return (int) $this->db->insertID();
    }

    public function revise(array $scope, int $id, int $revision, array $record): bool
    {
        $this->inOrganization($scope)->where(['id' => $id, 'revision' => $revision])->update($record);
        return $this->db->affectedRows() === 1;
    }
}
