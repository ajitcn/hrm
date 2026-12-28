<?php

namespace App\Modules\Attendance\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Model;

final class AttendanceRegisterModel extends Model
{
    public const BATCH_SIZE = 50;

    public function employees(array $scope, int $after, ?int $owner, array $branches, string $start, string $end): array
    {
        $query = $this->scoped('hr_employees', 'e', $scope)
            ->select('e.id, e.name, e.branch_id, e.active, e.onboarding_profile, e.shift_id, e.weekly_off_id, e.attendance_id, e.leave_id, n.number')
            ->join('hr_employee_numbers n', 'n.employee_id = e.id AND n.tenant_id = e.tenant_id AND n.company_id = e.company_id', 'left')
            ->where('e.id >', $after);
        if ($owner !== null) {
            $query->where('e.id', $owner);
        } else {
            // A former home branch can have reportable days even when no punch was recorded there.
            $assignments = $this->scoped('hr_employee_history', 'h', $scope)->select('h.employee_id')->where('h.kind', 'assignment')
                ->groupStart()
                ->whereIn("(CASE WHEN JSON_VALID(h.details) THEN JSON_EXTRACT(h.details, '$.branch_id.from') END)", $branches)
                ->orWhereIn("(CASE WHEN JSON_VALID(h.details) THEN JSON_EXTRACT(h.details, '$.branch_id.to') END)", $branches)
                ->groupEnd();
            $query->groupStart()->whereIn('e.branch_id', $branches)->orWhereIn('e.id', $assignments);
            foreach (['hr_attendance_sessions', 'hr_attendance_corrections', 'hr_attendance_leave_days'] as $table) {
                $recorded = $this->scoped($table, 'a', $scope)->select('a.employee_id')->whereIn('a.branch_id', $branches)
                    ->where(['a.work_date >=' => $start, 'a.work_date <=' => $end]);
                $query->orWhereIn('e.id', $recorded);
            }
            $query->groupEnd();
        }
        return $query->orderBy('e.id')->get(self::BATCH_SIZE)->getResultArray();
    }

    public function placements(array $scope, array $employees): array
    {
        return $this->scoped('hr_employee_history', 'h', $scope)
            ->select('h.employee_id, h.effective_date, h.kind, h.details')
            ->whereIn('h.employee_id', $employees)
            ->whereIn('h.kind', ['assignment', 'deactivated', 'reactivated', 'exited', 'rehired'])
            ->orderBy('h.effective_date')->orderBy('h.id')->get()->getResultArray();
    }

    public function ownBranchIds(array $employee): array
    {
        $id = (int) $employee['id'];
        $branches = [(int) $employee['branch_id']];
        foreach ($this->placements($employee, [$id]) as $event) {
            if ($event['kind'] === 'assignment') {
                $change = (json_decode($event['details'], true) ?: [])['branch_id'] ?? [];
                $branches[] = (int) ($change['from'] ?? 0);
                $branches[] = (int) ($change['to'] ?? 0);
            }
        }
        foreach (['hr_attendance_sessions', 'hr_attendance_corrections', 'hr_attendance_leave_days'] as $table) {
            $rows = $this->scoped($table, 'a', $employee)->select('a.branch_id')->distinct()
                ->where('a.employee_id', $id)->get()->getResultArray();
            array_push($branches, ...array_map('intval', array_column($rows, 'branch_id')));
        }
        return array_values(array_unique(array_filter($branches)));
    }

    public function schedules(array $scope, array $employees, string $end): array
    {
        return $this->scoped('hr_employee_schedules', 's', $scope)
            ->select('s.employee_id, s.effective_date, s.assignments')->whereIn('s.employee_id', $employees)
            ->where('s.effective_date <=', $end)->orderBy('s.effective_date')->get()->getResultArray();
    }

    public function floatingHolidays(array $scope, array $employees, array $branches, string $start, string $end): array
    {
        return $this->scoped('hr_floating_holiday_picks', 'p', $scope)
            ->select('p.employee_id, p.branch_id, p.work_date, h.name')
            ->join('hr_floating_holidays h', 'h.id = p.option_id AND h.tenant_id = p.tenant_id AND h.company_id = p.company_id')
            ->where(['p.active_slot' => 1, 'p.work_date >=' => $start, 'p.work_date <=' => $end])
            ->whereIn('p.employee_id', $employees)->whereIn('p.branch_id', $branches)->get()->getResultArray();
    }

    public function remoteDays(array $scope, array $employees, array $branches, string $start, string $end): array
    {
        return $this->scoped('hr_wfh_requests', 'r', $scope)->select('r.employee_id, r.branch_id, r.work_date, r.status, r.portion')
            ->where(['r.active_slot' => 1, 'r.status' => 'approved', 'r.work_date >=' => $start, 'r.work_date <=' => $end])
            ->whereIn('r.employee_id', $employees)->whereIn('r.branch_id', $branches)->get()->getResultArray();
    }

    private function scoped(string $table, string $alias, array $scope): BaseBuilder
    {
        return $this->db->table("$table $alias")->where([
            "$alias.tenant_id" => $scope['tenant_id'], "$alias.company_id" => $scope['company_id'],
        ]);
    }
}
