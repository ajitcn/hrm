<?php

namespace App\Modules\Approvals\Models;

use App\Models\OrganizationScopedModel;
use App\Modules\Approvals\Services\EmployeeRequestStatus;
use App\Modules\Attendance\Models\AttendanceCorrectionModel;
use App\Modules\Attendance\Models\AttendanceLocationRequestModel;
use App\Modules\Attendance\Models\OvertimeRequestModel;
use App\Modules\Attendance\Models\WorkFromHomeModel;
use App\Modules\Duties\Models\FieldDutyModel;
use App\Modules\Employees\Models\ProfileRequestModel;
use App\Modules\Expenses\Models\ExpenseClaimModel;
use App\Modules\Leave\Models\LeaveRequestModel;
use App\Modules\Work\Models\TimesheetModel;
use App\Modules\Work\Models\WorkTaskModel;
use CodeIgniter\Database\BaseBuilder;

final class ApprovalInboxModel extends OrganizationScopedModel
{
    public const PERMISSIONS = [
        'leave' => 'leave',
        'correction' => 'attendance',
        'location' => 'attendance_location',
        'profile' => 'employees',
        'task' => 'tasks',
        'wfh' => 'attendance',
        'overtime' => 'attendance',
        'field-duty' => 'duties',
        'timesheet' => 'tasks',
        'expense' => 'expenses',
    ];

    private const PLAN_MODULES = ['task' => 'work', 'timesheet' => 'work', 'field-duty' => 'duties', 'expense' => 'expenses'];

    private const SOURCES = [
        'leave' => ['hr_leave_requests', 'created_at'],
        'correction' => ['hr_attendance_corrections', 'created_at'],
        'location' => ['hr_attendance_location_requests', 'submitted_at'],
        'profile' => ['hr_employee_profile_requests', 'created_at'],
        'task' => ['hr_work_tasks', 'recorded_at'],
        'wfh' => ['hr_wfh_requests', 'requested_at'],
        'overtime' => ['hr_overtime_requests', 'submitted_at'],
        'field-duty' => ['hr_field_duties', null],
        'timesheet' => ['hr_timesheets', 'submitted_at'],
        'expense' => ['hr_expense_claims', null],
    ];

    private const EVENT_TIMES = [
        'field-duty' => ['hr_field_duty_events', 'duty_id', 'recorded_at'],
        'expense' => ['hr_expense_events', 'claim_id', 'created_at'],
    ];

    public function availableKinds(array $modules): array
    {
        $kinds = [];
        foreach (self::SOURCES as $kind => [$table]) {
            if (isset(self::PLAN_MODULES[$kind]) && ! in_array(self::PLAN_MODULES[$kind], $modules, true)) {
                continue;
            }
            if ($this->db->tableExists($table)
                && (! isset(self::EVENT_TIMES[$kind]) || $this->db->tableExists(self::EVENT_TIMES[$kind][0]))) {
                $kinds[] = $kind;
            }
        }
        return $kinds;
    }

    public function pending(array $scope, array $sources, int $actor, array $filters, int $page): array
    {
        $queries = [];
        foreach ($sources as $kind => $access) {
            if ($filters['type'] !== '' && $kind !== $filters['type']) {
                continue;
            }
            $query = $this->reviewQuery($scope, $kind, $access, $actor);
            $queries[] = $this->summary($query, $kind, true);
            if ($kind === 'correction' && ! empty($access['trackingIds'])) {
                $queries[] = $this->summary($this->trackedCorrections($scope, $actor, $access['trackingIds']), $kind, true, true);
            }
        }
        $query = $this->requestQuery($queries, $filters);
        return $query === null ? [] : $this->requestPage($query, $page);
    }

    public function pendingCounts(array $scope, array $sources, int $actor): array
    {
        $counts = [];
        foreach ($sources as $kind => $access) {
            $counts[$kind] = $this->reviewQuery($scope, $kind, $access, $actor)->countAllResults();
            if ($kind === 'correction' && ! empty($access['trackingIds'])) {
                $counts[$kind] += $this->trackedCorrections($scope, $actor, $access['trackingIds'])->countAllResults();
            }
        }
        return $counts;
    }

    private function trackedCorrections(array $scope, int $actor, array $ids): BaseBuilder
    {
        return $this->db->table('hr_attendance_corrections')
            ->join('hr_employees e', 'e.id = hr_attendance_corrections.employee_id AND e.tenant_id = hr_attendance_corrections.tenant_id AND e.company_id = hr_attendance_corrections.company_id')
            ->where([
                'e.tenant_id' => $scope['tenant_id'], 'e.company_id' => $scope['company_id'],
                'e.user_id' => $actor, 'e.active' => 1, 'hr_attendance_corrections.status' => 'pending',
            ])->whereIn('hr_attendance_corrections.id', $ids);
    }

    private function reviewQuery(array $scope, string $kind, array $access, int $actor): BaseBuilder
    {
        $branches = $access['branches'];
        $table = self::SOURCES[$kind][0];
        return match ($kind) {
            'leave' => (new LeaveRequestModel($this->db))->reviewQueue($scope, $branches, $access['reviewBranches'], $actor),
            'correction' => (new AttendanceCorrectionModel($this->db))->reviewQueue(
                $scope, $branches, $access['reviewBranches'], $actor, selfCorrectionBranches: $access['selfCorrectionBranches'],
            ),
            'location' => (new AttendanceLocationRequestModel($this->db))->reviewQueue($scope, $branches, $actor),
            'profile' => (new ProfileRequestModel($this->db))->reviewQueue($scope, $branches, $actor),
            'task' => (new WorkTaskModel($this->db))->completionSubmissions($scope, $branches, $actor),
            'wfh', 'overtime' => $this->attendanceReviewQuery($scope, $kind, $access, $actor),
            'field-duty' => (new FieldDutyModel($this->db))->scopedRequests($scope, $branches)
                ->where(["$table.status" => 'pending', "$table.created_by !=" => $actor, 'e.user_id !=' => $actor, 'e.active' => 1]),
            'timesheet' => (new TimesheetModel($this->db))->scopedRequests($scope, $branches)
                ->where(["$table.status" => 'pending', 'e.user_id !=' => $actor]),
            'expense' => (new ExpenseClaimModel($this->db))->scopedRequests($scope, branches: $branches)
                ->where(["$table.status" => 'pending', 'e.user_id !=' => $actor]),
        };
    }

    private function attendanceReviewQuery(array $scope, string $kind, array $access, int $actor): BaseBuilder
    {
        $table = self::SOURCES[$kind][0];
        $model = $kind === 'wfh' ? new WorkFromHomeModel($this->db) : new OvertimeRequestModel($this->db);
        $query = $model->scopedRequests($scope, $access['branches'])
            ->where(["$table.status" => 'pending', 'e.user_id !=' => $actor]);
        $reviewBranches = $access['reviewBranches'];
        if ($reviewBranches !== null) {
            // AttendanceReviewAccess allows scoped direct reports or grants covering both branch assignments.
            $query->join('hr_employees m', 'm.id = e.manager_id AND m.tenant_id = e.tenant_id AND m.company_id = e.company_id AND m.active = 1', 'left')
                ->groupStart()->where('m.user_id', $actor);
            if ($reviewBranches !== []) {
                $query->orGroupStart()->whereIn("$table.branch_id", $reviewBranches)->whereIn('e.branch_id', $reviewBranches)->groupEnd();
            }
            $query->groupEnd();
        }
        return $query;
    }

    public function own(array $employee, array $kinds, int $actor, array $filters, int $page): array
    {
        $queries = [];
        foreach ($kinds as $kind) {
            if ($filters['type'] !== '' && $kind !== $filters['type']) {
                continue;
            }
            $table = self::SOURCES[$kind][0];
            $owner = (int) $employee['id'];
            $query = match ($kind) {
                'task' => (new WorkTaskModel($this->db))->completionSubmissions($employee, null, $actor, $owner),
                'expense' => (new ExpenseClaimModel($this->db))->scopedRequests($employee, $owner)->where("$table.status !=", 'draft'),
                default => $this->db->table($table)->where([
                    "$table.tenant_id" => $employee['tenant_id'], "$table.company_id" => $employee['company_id'],
                    "$table.employee_id" => $owner,
                ]),
            };
            $queries[] = $this->summary($query, $kind, false);
        }
        $query = $this->requestQuery($queries, $filters);
        if ($query === null) {
            return ['rows' => [], 'counts' => []];
        }

        $query->select('*', false)->select($this->statusGroupExpression() . ' AS status_group', false);
        $requests = $this->db->newQuery()->fromSubquery($query, 'requests');
        // Count the same authorized, filtered requests before applying the selected status or page.
        $totals = (clone $requests)->select('status_group')->selectCount('status_group', 'total')
            ->groupBy('status_group')->get()->getResultArray();
        $counts = array_map('intval', array_column($totals, 'total', 'status_group'));
        if ($filters['status'] !== '') {
            $requests->where('status_group', $filters['status']);
        }
        return ['rows' => $this->requestPage($requests, $page), 'counts' => $counts];
    }

    private function statusGroupExpression(): string
    {
        $conditions = [];
        foreach (EmployeeRequestStatus::GROUPS as $group => $definition) {
            $matches = [];
            if (isset($definition['states'])) {
                $matches[] = 'status IN (' . implode(', ', $this->db->escape($definition['states'])) . ')';
            }
            foreach ($definition['byType'] ?? [] as $kind => $states) {
                $matches[] = '(kind = ' . $this->db->escape($kind) . ' AND status IN (' . implode(', ', $this->db->escape($states)) . '))';
            }
            if ($matches !== []) {
                $conditions[] = 'WHEN ' . implode(' OR ', $matches) . ' THEN ' . $this->db->escape($group);
            }
        }
        return 'CASE ' . implode(' ', $conditions) . ' ELSE ' . $this->db->escape(EmployeeRequestStatus::DEFAULT_GROUP) . ' END';
    }

    private function summary(BaseBuilder $query, string $kind, bool $reviewer, bool $tracking = false): BaseBuilder
    {
        [$table, $created] = self::SOURCES[$kind];
        $qualified = $this->db->prefixTable($table);
        $type = $this->db->escape($kind);
        $submitted = match ($kind) {
            'leave' => "COALESCE($qualified.cancel_requested_at, $qualified.$created)",
            'task' => "submitted.$created",
            'field-duty', 'expense' => $this->eventTime($kind, $qualified),
            default => "$qualified.$created",
        };
        $status = $tracking ? "'tracking'" : "$qualified.status";
        if ($kind === 'leave') {
            $status = "CASE WHEN $status = 'approved' AND $qualified.cancel_reviewed_at IS NOT NULL THEN 'cancel_rejected'"
                . " WHEN $status = 'pending' AND $qualified.route_stage = 1 THEN 'final_review' ELSE $status END";
        }
        $person = $reviewer ? 'e.name' : "''";
        $title = match ($kind) {
            'correction' => "COALESCE($qualified.request_type, '')",
            'task' => "$qualified.title",
            'wfh', 'overtime', 'timesheet' => "$qualified.work_date",
            'field-duty' => "$qualified.starts_on",
            default => "''",
        };
        $branch = "''";
        if ($reviewer) {
            $branchId = match ($kind) {
                'profile' => 'e.branch_id',
                'field-duty' => "$table.home_branch_id",
                default => "$table.branch_id",
            };
            $query->join('hr_branches inbox_branch', "inbox_branch.id = $branchId AND inbox_branch.tenant_id = $table.tenant_id"
                . " AND inbox_branch.company_id = $table.company_id", 'left');
            $branch = "COALESCE(inbox_branch.name, '')";
        }

        $start = $kind === 'leave' ? "$qualified.start_date" : 'NULL';
        $end = $kind === 'leave' ? "$qualified.end_date" : 'NULL';
        $portion = in_array($kind, ['leave', 'wfh'], true) ? "$qualified.portion" : 'NULL';
        $minutes = in_array($kind, ['overtime', 'timesheet'], true) ? "$qualified.minutes" : 'NULL';
        $revision = $kind === 'overtime' ? "$qualified.revision" : 'NULL';
        $staged = $kind === 'leave' ? "$qualified.route_secondary" : 'NULL';
        // Only summary fields cross into the inbox, including when the source stores encrypted evidence.
        return $query->select("$type AS kind, $qualified.id AS request_id, $qualified.employee_id, $person AS person, $title AS title,"
            . " $branch AS branch, $submitted AS submitted_at, $status AS status, $start AS begins, $end AS finishes,"
            . " $portion AS review_portion, $minutes AS review_minutes, $revision AS review_revision, $staged AS staged", false);
    }

    private function eventTime(string $kind, string $table): string
    {
        [$events, $parent, $timestamp] = self::EVENT_TIMES[$kind];
        $events = $this->db->prefixTable($events);
        return "(SELECT MAX(event_time.$timestamp) FROM $events event_time WHERE event_time.$parent = $table.id"
            . " AND event_time.tenant_id = $table.tenant_id AND event_time.company_id = $table.company_id AND event_time.action = 'submit')";
    }

    private function requestQuery(array $queries, array $filters): ?BaseBuilder
    {
        $union = array_shift($queries);
        if ($union === null) {
            return null;
        }
        foreach ($queries as $query) {
            $union->unionAll($query);
        }
        $query = $this->db->newQuery()->fromSubquery($union, 'inbox');
        if ($filters['q'] !== '') {
            $query->groupStart()->like('person', $filters['q'])->orLike('branch', $filters['q'])
                ->orLike('title', $filters['q']);
            if (isset($filters['workDate'])) {
                $query->orWhere('title', $filters['workDate']);
            }
            if (isset($filters['reference'])) {
                $query->orWhere('request_id', $filters['reference']);
            }
            $query->groupEnd();
        }
        if ($filters['fromUtc'] !== null) {
            $query->where('submitted_at >=', $filters['fromUtc']);
        }
        if ($filters['untilUtc'] !== null) {
            $query->where('submitted_at <', $filters['untilUtc']);
        }
        return $query;
    }

    private function requestPage(BaseBuilder $query, int $page): array
    {
        return $query->orderBy('submitted_at', 'DESC')->orderBy('kind')->orderBy('request_id', 'DESC')
            ->get(26, ($page - 1) * 25)->getResultArray();
    }
}
