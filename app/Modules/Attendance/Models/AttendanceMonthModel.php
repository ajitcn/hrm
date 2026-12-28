<?php

namespace App\Modules\Attendance\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Model;
use Generator;

final class AttendanceMonthModel extends Model
{
    public function branches(array $scope, ?array $branches): array
    {
        $query = $this->db->table('hr_branches')->select('id, name, timezone, archived_at')->where($scope);
        if ($branches !== null) {
            $query->whereIn('id', $branches ?: [0]);
        }
        return $query->orderBy('archived_at')->orderBy('name')->orderBy('id')->get()->getResultArray();
    }

    public function facts(array $scope, int|array $branch, string $start, string $end, bool $includeRequests, ?array $employees = null): Generator
    {
        $sessions = $this->period('hr_attendance_sessions', 's', $scope, $branch, $start, $end, $employees)
            ->select("'session' AS kind, s.id AS ref_id, s.work_date, COALESCE(c.in_utc, s.in_utc) AS started,"
                . " COALESCE(c.out_utc, s.out_utc) AS ended, COALESCE(c.id, 0) AS detail, COALESCE(c.timezone, s.timezone) AS time_zone", false)
            ->join('hr_attendance_corrections c', 'c.session_id = s.id AND c.tenant_id = s.tenant_id AND c.company_id = s.company_id'
                . ' AND c.employee_id = s.employee_id AND c.branch_id = s.branch_id AND c.approved_slot = 1', 'left');
        $breaks = $this->period('hr_attendance_sessions', 's', $scope, $branch, $start, $end, $employees)
            ->select("'break' AS kind, b.id AS ref_id, s.work_date, b.start_utc AS started, b.end_utc AS ended, b.session_id AS detail, NULL AS time_zone", false)
            ->join('hr_attendance_breaks b', 'b.session_id = s.id AND b.tenant_id = s.tenant_id AND b.company_id = s.company_id'
                . ' AND b.employee_id = s.employee_id');
        $corrections = $this->period('hr_attendance_corrections', 'c', $scope, $branch, $start, $end, $employees)
            ->select("'correction' AS kind, c.id AS ref_id, c.work_date, c.in_utc AS started, c.out_utc AS ended, c.status AS detail, c.timezone AS time_zone", false)
            ->groupStart()->where('c.status', 'pending')
                ->orGroupStart()->where(['c.approved_slot' => 1, 'c.session_id' => null])->groupEnd()->groupEnd();
        $leave = $this->period('hr_attendance_leave_days', 'l', $scope, $branch, $start, $end, $employees)
            ->select("'leave' AS kind, l.id AS ref_id, l.work_date, NULL AS started, NULL AS ended, l.portion AS detail, NULL AS time_zone", false)
            ->where(['l.revoked_at' => null, 'l.active_slot' => 1]);
        $emergency = $this->period('hr_emergency_checkouts', 'x', $scope, $branch, $start, $end, $employees)
            ->select("'emergency' AS kind, x.session_id AS ref_id, x.work_date, x.checked_out_at AS started,"
                . " x.report_submitted_at AS ended, x.report_due_at AS detail, NULL AS time_zone", false);
        $sessions->unionAll($breaks)->unionAll($corrections)->unionAll($leave)->unionAll($emergency);

        if ($includeRequests) {
            $pending = $this->db->table('hr_leave_request_days d')
                ->select('e.id AS employee_id, e.user_id, e.name AS employee_name, r.branch_id')
                ->select("'leave_request' AS kind, r.id AS ref_id, d.work_date, NULL AS started, NULL AS ended, r.status AS detail, NULL AS time_zone", false)
                ->join('hr_leave_requests r', 'r.id = d.request_id AND r.tenant_id = d.tenant_id AND r.company_id = d.company_id'
                    . ' AND r.employee_id = d.employee_id')
                ->join('hr_employees e', 'e.id = d.employee_id AND e.tenant_id = d.tenant_id AND e.company_id = d.company_id')
                ->where([
                    'r.tenant_id' => $scope['tenant_id'], 'r.company_id' => $scope['company_id'],
                    'd.active_slot' => 1, 'd.work_date >=' => $start, 'd.work_date <' => $end,
                ])->whereIn('r.status', ['pending', 'cancel_pending'])->whereIn('r.branch_id', (array) $branch ?: [0]);
            if ($employees !== null) {
                $pending->whereIn('r.employee_id', $employees ?: [0]);
            }
            $sessions->unionAll($pending);
        }

        // One statement gives the review a consistent set of source facts. Recorded branches are retained across transfers.
        $result = $this->db->newQuery()->fromSubquery($sessions, 'month_facts')
            ->orderBy('work_date')->orderBy('employee_id')->orderBy('kind')->orderBy('ref_id')->get();
        try {
            while ($row = $result->getUnbufferedRow('array')) {
                yield $row;
            }
        } finally {
            $result->freeResult();
        }
    }

    private function period(string $table, string $alias, array $scope, int|array $branch, string $start, string $end, ?array $employees): BaseBuilder
    {
        $query = $this->db->table("$table $alias")
            ->select("e.id AS employee_id, e.user_id, e.name AS employee_name, $alias.branch_id")
            ->join('hr_employees e', "e.id = $alias.employee_id AND e.tenant_id = $alias.tenant_id AND e.company_id = $alias.company_id")
            ->where([
                "$alias.tenant_id" => $scope['tenant_id'], "$alias.company_id" => $scope['company_id'],
                "$alias.work_date >=" => $start, "$alias.work_date <" => $end,
            ])->whereIn("$alias.branch_id", (array) $branch ?: [0]);
        if ($employees !== null) {
            $query->whereIn("$alias.employee_id", $employees ?: [0]);
        }
        return $query;
    }
}
