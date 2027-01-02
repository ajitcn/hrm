<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class PayrollInputModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_inputs';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'branch_id', 'reference', 'request_key', 'preparer_id',
        'revision', 'month_start', 'category', 'amount_minor', 'currency', 'state', 'input_reason', 'advance_id', 'adjusted_run_id',
    ];

    public function queue(array $scope, string $month, array $filters): array
    {
        $table = $this->table;
        $query = $this->visible($scope)->where("$table.month_start", $month);
        foreach (['branch_id', 'category', 'state'] as $field) {
            if ($filters[$field] !== '') {
                $query->where("$table.$field", $filters[$field]);
            }
        }
        if ($filters['q'] !== '') {
            $query->groupStart()->like('e.name', $filters['q'])->orLike('n.number', $filters['q'])
                ->orLike("$table.reference", $filters['q'])->groupEnd();
        }
        return $query->orderBy("$table.id", 'DESC')->get(26, ($filters['page'] - 1) * 25)->getResultArray();
    }

    public function record(array $scope, int $id): ?array
    {
        return $this->visible($scope)->where($this->table . '.id', $id)->get(1)->getRowArray();
    }

    public function counts(array $scope, string $month, ?int $branch): array
    {
        $query = $this->inOrganization($scope)->select('state')->selectCount('id', 'count')
            ->where('month_start', $month)->whereIn('state', ['draft', 'pending', 'returned', 'approved']);
        if ($branch !== null) {
            $query->where('branch_id', $branch);
        }
        return array_column($query->groupBy('state')->get()->getResultArray(), 'count', 'state');
    }

    public function monthEvidence(array $scope, string $month): array
    {
        return $this->inOrganization($scope)->select('id, employee_id, branch_id, category, state, revision, reference, amount_minor, currency, advance_id, adjusted_run_id')
            ->where('month_start', $month)->whereIn('state', ['draft', 'pending', 'returned', 'approved'])
            ->orderBy('id')->get()->getResultArray();
    }

    public function historyForEmployee(array $employee, array $categories): array
    {
        return $this->inOrganization($employee)->select('id, reference, month_start, category, state, amount_minor, currency')
            ->where('employee_id', $employee['id'])->whereIn('category', $categories)
            ->orderBy('month_start', 'DESC')->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function approvedRecoveryTotals(array $employee, ?int $advanceId = null): array
    {
        $query = $this->inOrganization($employee)->select('advance_id')->selectSum('amount_minor', 'total')
            ->where(['employee_id' => $employee['id'], 'category' => 'advance_recovery', 'state' => 'approved'])
            ->where('advance_id IS NOT NULL');
        if ($advanceId !== null) {
            $query->where('advance_id', $advanceId);
        }
        return array_map('intval', array_column($query->groupBy('advance_id')->get()->getResultArray(), 'total', 'advance_id'));
    }

    public function byRequest(array $scope, int $actor, string $key): ?array
    {
        return $this->inOrganization($scope)->where(['preparer_id' => $actor, 'request_key' => $key])->get(1)->getRowArray();
    }

    public function referenceExists(array $scope, int $employee, string $reference): bool
    {
        return $this->inOrganization($scope)->where(['employee_id' => $employee, 'reference' => $reference])->countAllResults() > 0;
    }

    public function revise(array $scope, array $record, array $values): bool
    {
        $this->inOrganization($scope)->where([
            'id' => $record['id'], 'employee_id' => $record['employee_id'],
            'revision' => $record['revision'], 'state' => $record['state'],
        ])->update($values);
        return $this->db->affectedRows() === 1;
    }

    public function employeeOptions(array $scope, int $actor): array
    {
        return $this->db->table('hr_employees e')->select('e.id, e.name, e.active, e.branch_id, b.name AS branch_name, n.number, dept.name AS department, job.name AS designation')
            ->join('hr_org_catalog dept', "dept.id = e.department_id AND dept.tenant_id = e.tenant_id AND dept.company_id = e.company_id AND dept.kind = 'department'", 'left')
            ->join('hr_org_catalog job', "job.id = e.designation_id AND job.tenant_id = e.tenant_id AND job.company_id = e.company_id AND job.kind = 'designation'", 'left')
            ->join('hr_branches b', 'b.id = e.branch_id AND b.tenant_id = e.tenant_id AND b.company_id = e.company_id')
            ->join('hr_employee_numbers n', 'n.employee_id = e.id AND n.tenant_id = e.tenant_id AND n.company_id = e.company_id', 'left')
            ->where(['e.tenant_id' => $scope['tenant_id'], 'e.company_id' => $scope['company_id']])
            ->groupStart()->where('e.user_id !=', $actor)->orWhere('e.user_id', null)->groupEnd()
            ->orderBy('e.active', 'DESC')->orderBy('e.name')->orderBy('e.id')->get()->getResultArray();
    }

    private function visible(array $scope): BaseBuilder
    {
        $table = $this->table;
        return $this->inOrganization($scope)->select("$table.*, e.name AS employee_name, e.user_id AS employee_user_id, n.number, b.name AS branch_name")
            ->join('hr_employees e', "e.id = $table.employee_id AND e.tenant_id = $table.tenant_id AND e.company_id = $table.company_id")
            ->join('hr_branches b', "b.id = $table.branch_id AND b.tenant_id = $table.tenant_id AND b.company_id = $table.company_id")
            ->join('hr_employee_numbers n', 'n.employee_id = e.id AND n.tenant_id = e.tenant_id AND n.company_id = e.company_id', 'left');
    }
}
