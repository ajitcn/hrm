<?php

namespace App\Modules\Leave\Models;

use App\Models\OrganizationScopedModel;

final class LeaveRequestDayModel extends OrganizationScopedModel
{
    protected $table = 'hr_leave_request_days';
    protected $allowedFields = ['tenant_id', 'company_id', 'employee_id', 'request_id', 'work_date', 'units', 'active_slot'];

    public function teamDays(array $scope, int $branch, string $from, string $until): array
    {
        $days = $this->table;
        return $this->inOrganization($scope)->select("$days.work_date, $days.units, e.name, r.status")
            ->join('hr_leave_requests r', "r.id = $days.request_id AND r.tenant_id = $days.tenant_id AND r.company_id = $days.company_id AND r.employee_id = $days.employee_id")
            ->join('hr_employees e', 'e.id = r.employee_id AND e.company_id = r.company_id AND e.tenant_id = r.tenant_id')
            ->where(['e.branch_id' => $branch, 'r.branch_id' => $branch, "$days.active_slot" => 1,
                "$days.work_date >=" => $from, "$days.work_date <" => $until])
            ->whereIn('r.status', ['pending', 'approved', 'cancel_pending'])
            ->orderBy("$days.work_date")->orderBy('e.name')->get()->getResultArray();
    }

    public function forRequest(array $employee, int $requestId): array
    {
        return $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'request_id' => $requestId])
            ->orderBy('work_date')->get()->getResultArray();
    }

    public function approvedDaysByType(array $employee, int $year, string $today): array
    {
        $days = $this->table;
        $qualifiedDays = $this->db->escapeIdentifiers($this->db->prefixTable($days));
        $cutoff = $this->db->escape($today);
        return array_column($this->inOrganization($employee)->select('r.type_id')
            ->select("SUM(CASE WHEN $qualifiedDays.work_date <= $cutoff THEN $qualifiedDays.units ELSE 0 END) AS taken_units", false)
            ->select("SUM(CASE WHEN $qualifiedDays.work_date > $cutoff THEN $qualifiedDays.units ELSE 0 END) AS upcoming_units", false)
            ->join('hr_leave_requests r', "r.id = $days.request_id AND r.tenant_id = $days.tenant_id"
                . " AND r.company_id = $days.company_id AND r.employee_id = $days.employee_id")
            ->where(["$days.employee_id" => $employee['id'], "$days.active_slot" => 1,
                "$days.work_date >=" => "$year-01-01", "$days.work_date <=" => "$year-12-31"])
            ->whereIn('r.status', ['approved', 'cancel_pending'])
            ->groupBy('r.type_id')->get()->getResultArray(), null, 'type_id');
    }

    public function reservedDates(array $employee, string $start, string $end): array
    {
        return array_column($this->inOrganization($employee)->select('work_date')->where([
            'employee_id' => $employee['id'], 'work_date >=' => $start, 'work_date <=' => $end, 'active_slot' => 1,
        ])->get()->getResultArray(), 'work_date');
    }

    public function release(array $employee, int $requestId): void
    {
        $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'request_id' => $requestId, 'active_slot' => 1])
            ->update(['active_slot' => null]);
    }
}
