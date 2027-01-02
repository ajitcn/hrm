<?php

namespace App\Modules\Leave\Models;

use App\Models\OrganizationScopedModel;

final class LeaveRequestModel extends OrganizationScopedModel
{
    protected $table = 'hr_leave_requests';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'branch_id', 'type_id', 'start_date', 'end_date', 'units', 'timezone',
        'portion', 'status', 'reason', 'request_key', 'created_at', 'reviewer_id', 'reviewed_at', 'review_reason',
        'cancel_reason', 'cancel_requested_at', 'cancel_reviewer_id', 'cancel_reviewed_at', 'cancel_review_reason',
        'route_primary', 'route_secondary', 'route_stage', 'first_reviewed_at', 'first_review_reason',
        'escalation_user_id', 'escalation_hours', 'escalation_due_at', 'staff_submitted_by',
    ];

    public function own(array $employee, ?int $requestId = null): array
    {
        $query = $this->withType($employee)->where('hr_leave_requests.employee_id', $employee['id']);
        if ($requestId !== null) {
            $query->where('hr_leave_requests.id', $requestId);
        }
        return $query->orderBy('hr_leave_requests.id', 'DESC')->get(50)->getResultArray();
    }

    public function byKey(array $employee, string $key): ?array
    {
        return $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'request_key' => $key])->get()->getRowArray();
    }

    public function selfServiceSummary(array $employee, string $today): array
    {
        $owner = ['employee_id' => $employee['id']];
        $pending = $this->inOrganization($employee)->where($owner)
            ->whereIn('status', ['pending', 'cancel_pending'])->countAllResults();
        $next = $this->withType($employee, 'hr_leave_requests.start_date, hr_leave_requests.end_date, t.name AS type_name')
            ->where(['hr_leave_requests.employee_id' => $employee['id'], 'hr_leave_requests.start_date >' => $today])
            ->whereIn('hr_leave_requests.status', ['approved', 'cancel_pending'])
            ->orderBy('hr_leave_requests.start_date')->orderBy('hr_leave_requests.id')->get(1)->getRowArray();

        return ['pending' => $pending, 'next' => $next];
    }

    public function recentDecisions(array $employee, string $since): array
    {
        return $this->inOrganization($employee)->select('status, start_date, end_date')
            ->where('employee_id', $employee['id'])
            ->whereIn('status', ['approved', 'rejected', 'cancelled'])
            ->groupStart()->where('reviewed_at >=', $since)->orWhere('cancel_reviewed_at >=', $since)->groupEnd()
            ->orderBy('id', 'DESC')->get(10)->getResultArray();
    }

    public function findScoped(array $scope, int $id): ?array
    {
        return $this->inOrganization($scope)->where('id', $id)->get()->getRowArray();
    }

    public function blocksBranchTransfer(array $employee, string $date): bool
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id'])->groupStart()
            ->whereIn('status', ['pending', 'cancel_pending'])
            ->orGroupStart()->where(['status' => 'approved', 'end_date >=' => $date])->groupEnd()
            ->groupEnd()->countAllResults() > 0;
    }

    public function updateStatus(array $scope, int $id, string $status, array $changes): bool
    {
        $this->inOrganization($scope)->where(['id' => $id, 'status' => $status])->update($changes);
        return $this->db->affectedRows() === 1;
    }

    public function pendingUnits(array $employee, int $type, int $year): int
    {
        return (int) ($this->inOrganization($employee)->selectSum('units')
            ->where(['employee_id' => $employee['id'], 'type_id' => $type, 'status' => 'pending',
                'start_date >=' => "$year-01-01", 'start_date <=' => "$year-12-31"])
            ->get()->getRowArray()['units'] ?? 0);
    }

    public function unsettledYear(array $employee, int $type, int $year): bool
    {
        return $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'type_id' => $type,
            'start_date >=' => "$year-01-01", 'start_date <=' => "$year-12-31"])
            ->whereIn('status', ['pending', 'cancel_pending'])->countAllResults() > 0;
    }

    public function routedPending(array $scope): array
    {
        return $this->withType($scope)->select('e.name AS employee_name, e.branch_id AS current_branch_id, e.user_id AS employee_account')
            ->join('hr_employees e', 'e.id = hr_leave_requests.employee_id AND e.tenant_id = hr_leave_requests.tenant_id AND e.company_id = hr_leave_requests.company_id')
            ->where('hr_leave_requests.route_primary !=', null)
            ->whereIn('hr_leave_requests.status', ['pending', 'cancel_pending'])
            ->orderBy('hr_leave_requests.id')->get(100)->getResultArray();
    }

    public function dueEscalations(array $scope, string $utc, int $after): array
    {
        return $this->inOrganization($scope)->select('id, employee_id')
            ->where(['id >' => $after, 'escalation_due_at <=' => $utc])
            ->whereIn('status', ['pending', 'cancel_pending'])->orderBy('id')->get(100)->getResultArray();
    }

    public function approvedAcross(array $scope, int $branch, string $date): bool
    {
        $query = $this->inOrganization($scope)->where(['start_date <=' => $date, 'end_date >=' => $date])
            ->whereIn('status', ['approved', 'cancel_pending']);
        if ($branch !== 0) {
            $query->where('branch_id', $branch);
        }
        return $query->countAllResults() > 0;
    }

    public function inbox(array $scope, ?array $branches, ?array $reviewBranches, int $actor, bool $reviewed, int $offset, ?int $requestId = null, string $search = '', ?int $branch = null): array
    {
        $query = $this->reviewQueue($scope, $branches, $reviewBranches, $actor, $reviewed);
        if ($requestId !== null) {
            $query->where('hr_leave_requests.id', $requestId);
        }
        if ($branch !== null) {
            $query->where('hr_leave_requests.branch_id', $branch);
        }
        if ($search !== '') {
            $query->groupStart()->like('e.name', $search)->orLike('t.name', $search)->orLike('n.number', $search)->groupEnd();
        }
        return $query->select('hr_leave_requests.*, t.name AS type_name, e.name AS employee_name, b.name AS branch_name, n.number AS employee_number')
            ->join('hr_branches b', 'b.id = hr_leave_requests.branch_id AND b.tenant_id = hr_leave_requests.tenant_id AND b.company_id = hr_leave_requests.company_id', 'left')
            ->join('hr_employee_numbers n', 'n.employee_id = e.id AND n.tenant_id = e.tenant_id AND n.company_id = e.company_id', 'left')
            ->orderBy('hr_leave_requests.id', $reviewed ? 'DESC' : 'ASC')->get(26, $offset)->getResultArray();
    }

    public function reviewQueue(array $scope, ?array $branches, ?array $reviewBranches, int $actor, bool $reviewed = false): \CodeIgniter\Database\BaseBuilder
    {
        $query = $this->inOrganization($scope)
            ->join('hr_leave_types t', 't.id = hr_leave_requests.type_id AND t.tenant_id = hr_leave_requests.tenant_id AND t.company_id = hr_leave_requests.company_id')
            ->join('hr_employees e', 'e.id = hr_leave_requests.employee_id AND e.tenant_id = hr_leave_requests.tenant_id AND e.company_id = hr_leave_requests.company_id')
            ->join('hr_employees m', 'm.id = e.manager_id AND m.tenant_id = e.tenant_id AND m.company_id = e.company_id AND m.active = 1', 'left')
            ->where('e.user_id !=', $actor)
            ->groupStart()->where('hr_leave_requests.staff_submitted_by', null)
                ->orWhere('hr_leave_requests.staff_submitted_by !=', $actor)->groupEnd()
            ->whereIn('hr_leave_requests.status', $reviewed ? ['approved', 'rejected', 'cancelled'] : ['pending', 'cancel_pending']);
        if ($branches !== null) {
            $query->whereIn('hr_leave_requests.branch_id', $branches ?: [0])->whereIn('e.branch_id', $branches ?: [0]);
        }
        if ($reviewBranches !== null) {
            $query->groupStart()->where('m.user_id', $actor);
            if ($reviewBranches !== []) {
                $query->orGroupStart()->whereIn('hr_leave_requests.branch_id', $reviewBranches)->whereIn('e.branch_id', $reviewBranches)->groupEnd();
            }
            $query->groupEnd();
        }
        $query->groupStart()->where('hr_leave_requests.route_primary', null);
        if ($reviewed) {
            $query->orWhere('hr_leave_requests.route_primary', $actor)->orWhere('hr_leave_requests.route_secondary', $actor);
        } else {
            $query->orGroupStart()->where('hr_leave_requests.status', 'pending')
                ->where('hr_leave_requests.route_stage', 0)->where('hr_leave_requests.route_primary', $actor)->groupEnd();
            $query->orGroupStart()->where('hr_leave_requests.route_secondary', $actor)->groupStart()
                ->where('hr_leave_requests.route_stage', 1)->orWhere('hr_leave_requests.status', 'cancel_pending')->groupEnd()->groupEnd();
            $query->orGroupStart()->where('hr_leave_requests.status', 'cancel_pending')
                ->where('hr_leave_requests.route_secondary', null)->where('hr_leave_requests.route_primary', $actor)->groupEnd();
        }
        return $query->groupEnd();
    }

    private function withType(array $scope, string $fields = 'hr_leave_requests.*, t.name AS type_name'): \CodeIgniter\Database\BaseBuilder
    {
        return $this->inOrganization($scope)->select($fields)
            ->join('hr_leave_types t', 't.id = hr_leave_requests.type_id AND t.tenant_id = hr_leave_requests.tenant_id AND t.company_id = hr_leave_requests.company_id');
    }
}
