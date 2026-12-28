<?php

namespace App\Modules\Reports\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class OperationsReportModel extends OrganizationScopedModel
{
    protected $table = 'hr_employees';

    public function people(array $scope, array $branches, int $department): BaseBuilder
    {
        $query = $this->inOrganization($scope)
            ->select('hr_employees.id, hr_employees.name, hr_employees.branch_id, hr_employees.active, hr_employees.onboarding_profile, '
                . 'b.name AS branch, b.timezone, dc.name AS department')
            ->join('hr_branches b', 'b.id = hr_employees.branch_id AND b.tenant_id = hr_employees.tenant_id AND b.company_id = hr_employees.company_id')
            ->join('hr_org_catalog dc', 'dc.id = hr_employees.department_id AND dc.tenant_id = hr_employees.tenant_id '
                . 'AND dc.company_id = hr_employees.company_id', 'left')
            ->whereIn('hr_employees.branch_id', $branches ?: [0])->orderBy('hr_employees.name')->orderBy('hr_employees.id');
        if ($department !== 0) {
            $query->where('hr_employees.department_id', $department);
        }
        return $query;
    }

    public function exits(array $scope, array $employees, string $start, string $end): array
    {
        return $this->db->table('hr_employee_history')->select('employee_id, effective_date')->where([
            'tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'], 'kind' => 'exited',
            'effective_date >=' => $start, 'effective_date <=' => $end,
        ])->whereIn('employee_id', $employees ?: [0])->orderBy('effective_date')->get(1001)->getResultArray();
    }

    public function employmentEvents(array $scope, array $employees, string $end): array
    {
        return $this->db->table('hr_employee_history')->select('employee_id, effective_date, kind')->where([
            'tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'], 'effective_date <=' => $end,
        ])->whereIn('employee_id', $employees ?: [0])
            ->whereIn('kind', ['exited', 'rehired', 'deactivated', 'reactivated'])
            ->orderBy('effective_date')->orderBy('id')->get()->getResultArray();
    }

    public function leaveDays(array $scope, array $branches, int $department, string $start, string $end): array
    {
        return $this->recorded($scope, 'hr_attendance_leave_days', $branches, $department)
            ->select('r.work_date, r.portion, employee.name AS employee, b.name AS branch')
            ->where(['r.active_slot' => 1, 'r.work_date >=' => $start, 'r.work_date <=' => $end])
            ->orderBy('r.work_date')->orderBy('employee.name')->get(1001)->getResultArray();
    }

    public function overtime(array $scope, array $branches, int $department, string $start, string $end): array
    {
        return $this->recorded($scope, 'hr_overtime_requests', $branches, $department)
            ->select('r.work_date, r.minutes, r.status, employee.name AS employee, b.name AS branch')
            ->where(['r.work_date >=' => $start, 'r.work_date <=' => $end])->whereIn('r.status', ['approved', 'payroll'])
            ->orderBy('r.work_date')->orderBy('employee.name')->get(1001)->getResultArray();
    }

    public function branchAttendanceCounts(array $scope, array $branches, array $allowed, string $date): array
    {
        $rows = $this->recorded($scope, 'hr_attendance_sessions', $allowed, 0)->where('r.work_date', $date)
            ->whereIn('r.branch_id', $branches ?: [0])
            ->select('r.branch_id, COUNT(DISTINCT r.employee_id) AS tapped_in, COUNT(DISTINCT CASE WHEN r.open_slot = 1 THEN r.employee_id END) AS open_taps', false)
            ->groupBy('r.branch_id')->get()->getResultArray();
        return array_column($rows, null, 'branch_id');
    }

    public function branchLeaveCounts(array $scope, array $branches, array $allowed, string $date): array
    {
        $rows = $this->recorded($scope, 'hr_attendance_leave_days', $allowed, 0)
            ->where(['r.work_date' => $date, 'r.active_slot' => 1])->whereIn('r.branch_id', $branches ?: [0])
            ->select('r.branch_id, COUNT(DISTINCT r.employee_id) AS people', false)->groupBy('r.branch_id')->get()->getResultArray();
        return array_map('intval', array_column($rows, 'people', 'branch_id'));
    }

    public function attendanceTrend(array $scope, array $allowed, array $selected, string $start, string $end): array
    {
        return $this->peopleByDay($this->recorded($scope, 'hr_attendance_sessions', $allowed, 0), $selected, $start, $end);
    }

    public function leaveTrend(array $scope, array $allowed, array $selected, string $start, string $end): array
    {
        $query = $this->recorded($scope, 'hr_attendance_leave_days', $allowed, 0)->where('r.active_slot', 1);
        return $this->peopleByDay($query, $selected, $start, $end);
    }

    private function peopleByDay(BaseBuilder $query, array $selected, string $start, string $end): array
    {
        // Count an employee once per work date, including when they have multiple Tap In sessions.
        $rows = $query->select('r.work_date, COUNT(DISTINCT r.employee_id) AS people', false)
            ->whereIn('r.branch_id', $selected ?: [0])->where(['r.work_date >=' => $start, 'r.work_date <=' => $end])
            ->groupBy('r.work_date')->orderBy('r.work_date')->get()->getResultArray();
        return array_map('intval', array_column($rows, 'people', 'work_date'));
    }

    public function movements(array $scope, array $branches, int $department, string $start, string $end): array
    {
        return $this->recorded($scope, 'hr_attendance_sessions', $branches, $department)
            ->select('r.work_date, employee.name AS employee, b.name AS home_branch, work.name AS work_branch')->distinct()
            ->join('hr_branches work', 'work.id = r.work_branch_id AND work.tenant_id = r.tenant_id AND work.company_id = r.company_id')
            ->whereIn('r.work_branch_id', $branches ?: [0])->where('r.work_branch_id != r.branch_id', null, false)
            ->where(['r.work_date >=' => $start, 'r.work_date <=' => $end])
            ->orderBy('r.work_date')->orderBy('employee.name')->get(1001)->getResultArray();
    }

    public function duties(array $scope, array $branches, array $authorizedBranches, int $department, string $start, string $end): array
    {
        return $this->recorded($scope, 'hr_field_duties', $authorizedBranches, $department, 'home_branch_id')
            ->select('r.title, r.starts_on, r.ends_on, r.cost_center, r.status, employee.name AS employee, work.name AS work_branch')
            ->join('hr_branches work', 'work.id = r.work_branch_id AND work.tenant_id = r.tenant_id AND work.company_id = r.company_id', 'left')
            ->where(['r.starts_on <=' => $end, 'r.ends_on >=' => $start])
            ->groupStart()->where('r.work_branch_id', null)->orWhereIn('r.work_branch_id', $authorizedBranches ?: [0])->groupEnd()
            ->groupStart()->whereIn('r.work_branch_id', $branches ?: [0])->orGroupStart()->where('r.work_branch_id', null)
                ->whereIn('r.home_branch_id', $branches ?: [0])->groupEnd()->groupEnd()
            ->orderBy('r.starts_on')->orderBy('employee.name')->get(1001)->getResultArray();
    }

    public function expenses(array $scope, array $branches, int $department, string $start, string $end): array
    {
        return $this->recorded($scope, 'hr_expense_claims', $branches, $department)
            ->select('r.id, r.currency, r.status, employee.name AS employee, b.name AS branch')
            ->join('hr_expense_items line', 'line.claim_id = r.id AND line.tenant_id = r.tenant_id AND line.company_id = r.company_id')
            ->selectSum('line.amount_minor', 'amount_minor')
            ->where(['line.removed_revision' => null, 'line.spent_on >=' => $start, 'line.spent_on <=' => $end])
            ->whereIn('r.status', ['approved', 'paid', 'payroll'])
            ->groupBy(['r.id', 'r.currency', 'r.status', 'employee.name', 'b.name'])
            ->orderBy('employee.name')->get(1001)->getResultArray();
    }

    private function recorded(array $scope, string $table, array $branches, int $department, string $home = 'branch_id'): BaseBuilder
    {
        $query = $this->db->table("$table r")
            ->join('hr_employees employee', 'employee.id = r.employee_id AND employee.tenant_id = r.tenant_id AND employee.company_id = r.company_id')
            ->join('hr_branches b', "b.id = r.$home AND b.tenant_id = r.tenant_id AND b.company_id = r.company_id")
            ->where(['r.tenant_id' => $scope['tenant_id'], 'r.company_id' => $scope['company_id']])
            ->whereIn("r.$home", $branches ?: [0])->whereIn('employee.branch_id', $branches ?: [0]);
        if ($department !== 0) {
            $query->where('employee.department_id', $department);
        }
        return $query;
    }
}
