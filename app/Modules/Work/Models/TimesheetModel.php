<?php

namespace App\Modules\Work\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class TimesheetModel extends OrganizationScopedModel
{
    protected $table = 'hr_timesheets';

    public function directory(array $scope, ?array $branches, ?int $employee, string $status, int $page, ?int $requestId = null): array
    {
        $query = $this->scopedRequests($scope, $branches, $employee)
            ->select('hr_timesheets.*, e.name AS employee, p.name AS project, e.user_id AS employee_account')
            ->join('hr_work_projects p', 'p.id = hr_timesheets.project_id AND p.company_id = hr_timesheets.company_id AND p.tenant_id = hr_timesheets.tenant_id', 'left');
        if ($requestId !== null) {
            $query->where('hr_timesheets.id', $requestId);
        }
        if ($status !== '') {
            $query->where('hr_timesheets.status', $status);
        }
        return $query->orderBy('hr_timesheets.work_date', 'DESC')
            ->orderBy('hr_timesheets.id', 'DESC')->get(26, ($page - 1) * 25)->getResultArray();
    }

    public function scopedRequests(array $scope, ?array $branches, ?int $employee = null): BaseBuilder
    {
        $query = $this->inOrganization($scope)
            ->join('hr_employees e', 'e.id = hr_timesheets.employee_id AND e.company_id = hr_timesheets.company_id AND e.tenant_id = hr_timesheets.tenant_id');
        if ($employee !== null) {
            $query->where('hr_timesheets.employee_id', $employee);
        }
        if ($branches !== null) {
            $query->whereIn('hr_timesheets.branch_id', $branches ?: [0])->whereIn('e.branch_id', $branches ?: [0]);
        }
        return $query;
    }

    public function findInScope(array $scope, int $id): ?array
    {
        return $this->inOrganization($scope)->where('id', $id)->get()->getRowArray();
    }

    public function byKey(array $employee, string $key): ?array
    {
        return $this->owner($employee)->where('request_key', $key)->get()->getRowArray();
    }

    public function recordedMinutes(array $employee, string $date): int
    {
        return (int) ($this->owner($employee)->selectSum('minutes')
            ->where('work_date', $date)->whereIn('status', ['pending', 'approved'])->get()->getRowArray()['minutes'] ?? 0);
    }

    public function add(array $employee, array $data): int
    {
        $this->db->table($this->table)->insert([
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'], 'branch_id' => $employee['branch_id'],
            'employee_id' => $employee['id'],
        ] + $data);
        return (int) $this->db->insertID();
    }

    public function resolve(array $employee, int $id, array $data): bool
    {
        $this->owner($employee)->where(['id' => $id, 'status' => 'pending'])->update($data);
        return $this->db->affectedRows() === 1;
    }

    private function owner(array $employee): BaseBuilder
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id']);
    }
}
