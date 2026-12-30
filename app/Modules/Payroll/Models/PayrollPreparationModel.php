<?php

namespace App\Modules\Payroll\Models;

use App\Modules\Employees\Models\EmployeeDeductionPlanModel;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Model;

final class PayrollPreparationModel extends Model
{
    public function people(array $scope, ?int $branch): array
    {
        $employees = $this->peopleQuery('hr_employees', 'e', 'employee_id', $scope, $branch)
            ->select("'employee' AS record_type, e.active", false);
        $drafts = $this->peopleQuery('hr_employee_onboarding', 'd', 'onboarding_id', $scope, $branch)
            ->select("'draft' AS record_type, 0 AS active", false)
            ->where('d.employee_id', null);
        return $this->db->newQuery()->fromSubquery($employees->unionAll($drafts), 'payroll_people')
            ->orderBy('name')->orderBy('record_type')->orderBy('id')->get()->getResultArray();
    }

    public function salaries(array $scope, ?int $branch, string $month): array
    {
        $latest = $this->db->table('hr_employee_salary_details')->select('employee_id')
            ->selectMax('effective_month', 'salary_month')->where($scope + ['effective_month <=' => $month])->groupBy('employee_id');
        $query = $this->db->newQuery()->fromSubquery($latest, 'effective_salary')
            ->select('s.employee_id, s.id AS salary_id, s.effective_month, s.monthly_minor, s.currency, p.id AS profile_id, p.applicability, p.components')
            ->join('hr_employee_salary_details s', 's.employee_id = effective_salary.employee_id AND s.effective_month = effective_salary.salary_month')
            ->join('hr_employee_payroll_profiles p', 'p.salary_id = s.id AND p.tenant_id = s.tenant_id AND p.company_id = s.company_id'
                . ' AND p.employee_id = s.employee_id AND p.effective_month = s.effective_month', 'left')
            ->where(['s.tenant_id' => $scope['tenant_id'], 's.company_id' => $scope['company_id']]);
        if ($branch !== null) {
            $this->byHomeBranch($query, 's', $branch);
        }
        $rows = array_column($query->get()->getResultArray(), null, 'employee_id');
        $ids = array_filter(array_column($rows, 'profile_id'));
        $changes = (new PayrollApplicabilityModel($this->db))->effective($scope, $ids, $month);
        foreach ($rows as $employee => $row) {
            $change = $changes[$employee][$row['profile_id']] ?? null;
            if ($change !== null) {
                $rows[$employee]['applicability'] = $change['applicability'];
            }
        }
        return $rows;
    }

    public function onboardingSalaries(array $scope, ?int $branch, string $month): array
    {
        $query = $this->db->table('hr_employee_onboarding_salary s')
            ->select('s.onboarding_id, s.effective_month, s.monthly_minor, s.currency')
            ->join('hr_employee_onboarding d', 'd.id = s.onboarding_id AND d.tenant_id = s.tenant_id AND d.company_id = s.company_id')
            ->where([
                's.tenant_id' => $scope['tenant_id'], 's.company_id' => $scope['company_id'],
                's.effective_month <=' => $month, 'd.employee_id' => null,
            ]);
        if ($this->db->fieldExists('starting_profile', 'hr_employee_onboarding_salary')) {
            $query->select('s.starting_profile');
        }
        if ($branch !== null) {
            $query->where('d.branch_id', $branch);
        }
        return array_column($query->get()->getResultArray(), null, 'onboarding_id');
    }

    public function lifecycle(array $scope, ?int $branch, string $nextMonth): array
    {
        return $this->employeeRecords('hr_employee_history', $scope, $branch)
            ->select('r.employee_id, r.kind, r.effective_date')
            ->where('r.effective_date <', $nextMonth)->whereIn('r.kind', ['exited', 'rehired'])
            ->orderBy('r.effective_date')->orderBy('r.id')->get()->getResultArray();
    }

    public function deductionDrafts(array $scope, ?int $branch, string $month, string $earliest): array
    {
        $query = $this->employeeRecords('hr_employee_deduction_plans', $scope, $branch)
            ->select('r.employee_id, r.first_month, r.months, r.amount_minor, r.currency')
            ->where(['r.first_month >=' => $earliest, 'r.first_month <=' => $month, 'r.cancelled_at' => null]);
        if ((new EmployeeDeductionPlanModel($this->db))->lifecycleAvailable()) {
            $query->where('r.approved_at', null);
        }
        return $query->get()->getResultArray();
    }

    public function approvedDeductionPlans(array $scope, ?int $branch, string $month, string $nextMonthUtc, ?int $employeeId = null): array
    {
        if (! (new EmployeeDeductionPlanModel($this->db))->lifecycleAvailable()) {
            return [];
        }
        $query = $this->employeeRecords('hr_employee_deduction_plans', $scope, $branch)
            ->select('r.id, r.employee_id, r.first_month, r.final_month, r.amount_minor, r.currency, r.approved_at')
            ->where('r.approved_at !=', null)
            ->where(['r.first_month <=' => $month, 'r.final_month >=' => $month])
            // Closure is a history milestone. Cancellation stops installments from its payroll month onward.
            ->groupStart()->where('r.cancelled_at', null)->orWhere('r.cancelled_at >=', $nextMonthUtc)->groupEnd();
        if ($employeeId !== null) {
            $query->where('r.employee_id', $employeeId);
        }

        if ($this->db->tableExists('hr_payroll_deduction_plan_inputs')) {
            // A legacy input owns this installment even if its reviewer later voided or withdrew it.
            $query->join('hr_payroll_deduction_plan_inputs l',
                'l.plan_id = r.id AND l.tenant_id = r.tenant_id AND l.company_id = r.company_id'
                    . ' AND l.employee_id = r.employee_id AND l.month_start = ' . $this->db->escape($month),
                'left')->where('l.input_id', null);
        }
        return $query->orderBy('r.id')->get()->getResultArray();
    }

    public function advances(array $scope, ?int $branch, string $start, string $nextMonth): array
    {
        return $this->employeeRecords('hr_employee_advances', $scope, $branch)
            ->select('r.employee_id, r.currency')->selectSum('r.amount_minor', 'amount_minor')
            ->selectCount('r.id', 'record_count')
            ->where(['r.paid_on >=' => $start, 'r.paid_on <' => $nextMonth, 'r.voided_at' => null])
            ->groupBy(['r.employee_id', 'r.currency'])->get()->getResultArray();
    }

    private function peopleQuery(string $table, string $alias, string $numberOwner, array $scope, ?int $branch): BaseBuilder
    {
        $query = $this->db->table("$table $alias")
            ->select("$alias.id, $alias.name, $alias.branch_id, $alias.onboarding_profile, b.name AS branch_name, n.number")
            ->join('hr_branches b', "b.id = $alias.branch_id AND b.tenant_id = $alias.tenant_id AND b.company_id = $alias.company_id")
            ->join('hr_employee_numbers n', "n.$numberOwner = $alias.id AND n.tenant_id = $alias.tenant_id AND n.company_id = $alias.company_id", 'left')
            ->where(["$alias.tenant_id" => $scope['tenant_id'], "$alias.company_id" => $scope['company_id']]);
        if ($branch !== null) {
            $query->where("$alias.branch_id", $branch);
        }
        return $query;
    }

    private function employeeRecords(string $table, array $scope, ?int $branch): BaseBuilder
    {
        $query = $this->db->table("$table r")->where(['r.tenant_id' => $scope['tenant_id'], 'r.company_id' => $scope['company_id']]);
        return $branch === null ? $query : $this->byHomeBranch($query, 'r', $branch);
    }

    private function byHomeBranch(BaseBuilder $query, string $alias, int $branch): BaseBuilder
    {
        return $query->join('hr_employees e', "e.id = $alias.employee_id AND e.tenant_id = $alias.tenant_id AND e.company_id = $alias.company_id")
            ->where('e.branch_id', $branch);
    }
}
