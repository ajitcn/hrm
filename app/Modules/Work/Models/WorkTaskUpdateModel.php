<?php

namespace App\Modules\Work\Models;

use App\Models\OrganizationScopedModel;

final class WorkTaskUpdateModel extends OrganizationScopedModel
{
    protected $table = 'hr_work_task_updates';

    public function append(array $values): void
    {
        $this->db->table($this->table)->insert($values);
    }

    public function history(array $scope, int $task): array
    {
        return $this->inOrganization($scope)->where('task_id', $task)->orderBy('revision', 'DESC')->get(100)->getResultArray();
    }

    public function attachable(array $employee, string $start, string $end, ?array $ids = null): array
    {
        $updates = $this->table;
        $query = $this->inOrganization($employee)->select("$updates.id, $updates.title, $updates.status")
            ->join('hr_work_tasks t', "t.id = $updates.task_id AND t.tenant_id = $updates.tenant_id AND t.company_id = $updates.company_id")
            ->join('hr_work_report_updates r', "r.update_id = $updates.id AND r.tenant_id = $updates.tenant_id AND r.company_id = $updates.company_id", 'left')
            ->where([
                't.employee_id' => $employee['id'], "$updates.actor_id" => $employee['user_id'], "$updates.kind" => 'progress',
                "$updates.recorded_at >=" => $start, "$updates.recorded_at <=" => $end, 'r.update_id' => null,
            ]);
        if ($ids !== null) {
            $query->whereIn("$updates.id", $ids ?: [0]);
        }
        return $query->orderBy("$updates.id", 'DESC')->get(20)->getResultArray();
    }

    public function linkToReport(array $employee, int $sessionId, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $links = array_map(static fn (int $id): array => [
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'], 'session_id' => $sessionId, 'update_id' => $id,
        ], $ids);
        $this->db->table('hr_work_report_updates')->insertBatch($links);
    }

    public function reportLinks(array $scope, array $sessionIds, ?int $employeeId = null, ?array $branches = null): array
    {
        if ($sessionIds === []) {
            return [];
        }
        $updates = $this->table;
        $query = $this->inOrganization($scope)
            ->select("r.session_id, $updates.id, $updates.title, $updates.status, $updates.note")
            ->join('hr_work_report_updates r', "r.update_id = $updates.id AND r.tenant_id = $updates.tenant_id AND r.company_id = $updates.company_id")
            ->join('hr_work_tasks t', "t.id = $updates.task_id AND t.tenant_id = $updates.tenant_id AND t.company_id = $updates.company_id")
            ->join('hr_attendance_sessions s', 's.id = r.session_id AND s.tenant_id = r.tenant_id AND s.company_id = r.company_id AND s.employee_id = t.employee_id')
            ->join('hr_employees e', 'e.id = t.employee_id AND e.tenant_id = t.tenant_id AND e.company_id = t.company_id')
            ->whereIn('r.session_id', $sessionIds);
        if ($employeeId !== null) {
            $query->where('s.employee_id', $employeeId);
        }
        if ($branches !== null) {
            $query->whereIn('t.branch_id', $branches ?: [0])->whereIn('e.branch_id', $branches ?: [0]);
        }
        $links = [];
        foreach ($query->orderBy("$updates.id")->get()->getResultArray() as $row) {
            $links[(int) $row['session_id']][] = $row;
        }
        return $links;
    }
}
