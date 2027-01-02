<?php

namespace App\Modules\Attendance\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class AttendanceCorrectionModel extends OrganizationScopedModel
{
    protected $table = 'hr_attendance_corrections';
    protected $allowedFields = [
        'staff_submitted_by',
        'tenant_id', 'company_id', 'employee_id', 'branch_id', 'work_date', 'request_key', 'created_at',
        'session_id', 'original_out_utc', 'timezone', 'in_utc', 'out_utc', 'reason', 'request_type', 'status',
        'pending_slot', 'approved_slot', 'reviewer_id', 'decided_at', 'decision_reason', 'offboarding_submitted_by',
    ];

    public function own(array $employee, ?int $requestId = null): array
    {
        $query = $this->employee($employee);
        if ($requestId !== null) {
            $query->where('hr_attendance_corrections.id', $requestId);
        }
        return $query->select('hr_attendance_corrections.*, s.in_utc AS recorded_in_utc')
            ->join('hr_attendance_sessions s', 's.id = hr_attendance_corrections.session_id AND s.employee_id = hr_attendance_corrections.employee_id'
                . ' AND s.tenant_id = hr_attendance_corrections.tenant_id AND s.company_id = hr_attendance_corrections.company_id', 'left')
            ->orderBy('hr_attendance_corrections.id', 'DESC')->get(30)->getResultArray();
    }

    public function findRequest(array $scope, int $id, ?array $branches = null): ?array
    {
        return $this->withinBranches($scope, $branches)->where('id', $id)->get()->getRowArray();
    }

    public function queue(
        array $scope, ?array $branches, ?array $reviewBranches, int $actor, int $offset, bool $reviewed = false,
        ?int $requestId = null, string $search = '', string $requestType = '', ?array $selfCorrectionBranches = [],
        ?array $ownReviewIds = null,
    ): array {
        $query = $this->reviewQueue($scope, $branches, $reviewBranches, $actor, $reviewed, $selfCorrectionBranches, true, $requestId);
        if ($ownReviewIds !== null) {
            $query->where('e.user_id', $actor)->whereIn('hr_attendance_corrections.id', $ownReviewIds ?: [0]);
        }
        if ($search !== '') {
            $query->like('e.name', $search);
        }
        if ($requestType !== '') {
            $query->where('hr_attendance_corrections.request_type', $requestType);
        }
        return $query->select('hr_attendance_corrections.*, e.name AS employee_name, e.user_id, e.active AS employee_active, e.branch_id AS current_branch, m.user_id AS manager_user_id, s.in_utc AS recorded_in_utc, s.out_utc AS recorded_out_utc, b.name AS branch_name')
            ->join('hr_branches b', 'b.id = hr_attendance_corrections.branch_id AND b.tenant_id = hr_attendance_corrections.tenant_id AND b.company_id = hr_attendance_corrections.company_id', 'left')
            ->join('hr_attendance_sessions s', 's.id = hr_attendance_corrections.session_id AND s.employee_id = hr_attendance_corrections.employee_id'
                . ' AND s.tenant_id = hr_attendance_corrections.tenant_id AND s.company_id = hr_attendance_corrections.company_id', 'left')
            ->orderBy('hr_attendance_corrections.id', $reviewed ? 'DESC' : 'ASC')->get(51, $offset)->getResultArray();
    }

    public function reviewQueue(
        array $scope, ?array $branches, ?array $reviewBranches, int $actor, bool $reviewed = false,
        ?array $selfCorrectionBranches = [], bool $includeSubmitted = false, ?int $requestId = null,
    ): BaseBuilder {
        $query = $this->withinBranches($scope, $branches)
            ->join('hr_employees e', 'e.id = hr_attendance_corrections.employee_id AND e.tenant_id = hr_attendance_corrections.tenant_id AND e.company_id = hr_attendance_corrections.company_id')
            ->join('hr_employees m', 'm.id = e.manager_id AND m.tenant_id = e.tenant_id AND m.company_id = e.company_id AND m.active = 1', 'left');
        // A saved link can outlive the pending queue. Keep all reviewer and branch checks below.
        if ($requestId !== null) {
            $query->where('hr_attendance_corrections.id', $requestId);
        } else {
            $query->whereIn('hr_attendance_corrections.status', $reviewed ? ['approved', 'rejected', 'superseded'] : ['pending']);
        }
        // Previously submitted staff proposals are actionable only within the actor's active HR scope.
        if (! $includeSubmitted && $selfCorrectionBranches !== null) {
            $query->groupStart()->groupStart();
            foreach (['staff_submitted_by', 'offboarding_submitted_by'] as $field) {
                $query->groupStart()->where("hr_attendance_corrections.$field", null)
                    ->orWhere("hr_attendance_corrections.$field !=", $actor)->groupEnd();
            }
            $query->groupEnd();
            if ($selfCorrectionBranches !== []) {
                $query->orGroupStart()->whereIn('hr_attendance_corrections.branch_id', $selfCorrectionBranches)
                    ->whereIn('e.branch_id', $selfCorrectionBranches)->groupEnd();
            }
            $query->groupEnd();
        }
        $query->groupStart()->where('e.user_id !=', $actor);
        if ($selfCorrectionBranches !== []) {
            $query->orGroupStart()
                ->where(['e.user_id' => $actor, 'e.active' => 1, 'hr_attendance_corrections.offboarding_submitted_by' => null,
                    'hr_attendance_corrections.staff_submitted_by' => null]);
            if ($selfCorrectionBranches !== null) {
                $query->whereIn('hr_attendance_corrections.branch_id', $selfCorrectionBranches)
                    ->whereIn('e.branch_id', $selfCorrectionBranches);
            }
            $query->groupEnd();
        }
        $query->groupEnd();
        if ($branches !== null) {
            $query->whereIn('e.branch_id', $branches ?: [0]);
        }
        if ($reviewBranches !== null) {
            $query->groupStart()->where('m.user_id', $actor);
            if ($reviewBranches !== []) {
                $query->orGroupStart()->whereIn('hr_attendance_corrections.branch_id', $reviewBranches)
                    ->whereIn('e.branch_id', $reviewBranches)->groupEnd();
            }
            $query->groupEnd();
        }
        return $query;
    }

    public function pendingCountForOwner(array $employee): int
    {
        return $this->employee($employee)->where('status', 'pending')->countAllResults();
    }

    public function pendingForOwner(array $employee): array
    {
        // Ownership allows tracking a request even if it needs a different reviewer.
        return $this->employee($employee)
            ->where('status', 'pending')
            ->select('id, branch_id, work_date, request_type, session_id, offboarding_submitted_by, staff_submitted_by')
            ->orderBy('id', 'DESC')
            ->get()->getResultArray();
    }

    public function pendingPreview(array $scope, array $access, int $actor, int $limit = 3, int $offset = 0): array
    {
        // Match the inbox scope without loading private notes.
        return $this->reviewQueue($scope, $access['branches'], $access['reviewBranches'], $actor,
            selfCorrectionBranches: array_key_exists('selfCorrectionBranches', $access) ? $access['selfCorrectionBranches'] : [])
            ->select('hr_attendance_corrections.id, hr_attendance_corrections.work_date, e.name AS employee_name, b.name AS branch_name')
            ->select('hr_attendance_corrections.request_type, hr_attendance_corrections.session_id, hr_attendance_corrections.offboarding_submitted_by')
            ->join('hr_branches b', 'b.id = hr_attendance_corrections.branch_id AND b.tenant_id = hr_attendance_corrections.tenant_id AND b.company_id = hr_attendance_corrections.company_id', 'left')
            ->orderBy('hr_attendance_corrections.id', 'DESC')
            ->get($limit, $offset)->getResultArray();
    }

    public function period(array $employee, string $start, string $end, ?int $branch = null): array
    {
        $query = $this->employee($employee)->where('work_date >=', $start)->where('work_date <=', $end);
        if ($branch !== null) {
            $query->where('branch_id', $branch);
        }
        return $query
            ->whereIn('status', ['pending', 'approved'])->get()->getResultArray();
    }

    public function replay(array $employee, string $key): ?array
    {
        return $this->employee($employee)->where('request_key', $key)->get()->getRowArray();
    }

    public function pendingOn(array $employee, string $date): bool
    {
        return $this->employee($employee)->where(['work_date' => $date, 'pending_slot' => 1])->countAllResults() > 0;
    }

    public function pendingForSession(array $employee, int $sessionId): ?array
    {
        return $this->employee($employee)->where(['session_id' => $sessionId, 'pending_slot' => 1])->get()->getRowArray();
    }

    public function approvedForSession(array $employee, int $sessionId): bool
    {
        return $this->employee($employee)->where(['session_id' => $sessionId, 'approved_slot' => 1])->countAllResults() > 0;
    }

    public function decide(array $employee, int $id, array $values): bool
    {
        $this->employee($employee)->where(['id' => $id, 'pending_slot' => 1])->update($values);
        return $this->db->affectedRows() === 1;
    }

    public function latestCheckout(array $employee): ?string
    {
        return $this->employee($employee)->select('out_utc')->where('status', 'approved')
            ->orderBy('out_utc', 'DESC')->get(1)->getRowArray()['out_utc'] ?? null;
    }

    public function missedSessionOverlaps(array $employee, string $start, string $end): bool
    {
        return $this->employee($employee)->where([
            'status' => 'approved', 'session_id' => null, 'in_utc <' => $end, 'out_utc >' => $start,
        ])->countAllResults() > 0;
    }

    private function employee(array $scope): BaseBuilder
    {
        return $this->inOrganization($scope)->where($this->table . '.employee_id', $scope['id']);
    }

    private function withinBranches(array $scope, ?array $branches): BaseBuilder
    {
        $query = $this->inOrganization($scope);
        if ($branches !== null) {
            $query->whereIn('hr_attendance_corrections.branch_id', $branches ?: [0]);
        }
        return $query;
    }
}
