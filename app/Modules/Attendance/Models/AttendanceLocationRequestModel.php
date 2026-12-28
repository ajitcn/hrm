<?php

namespace App\Modules\Attendance\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class AttendanceLocationRequestModel extends OrganizationScopedModel
{
    protected $table = 'hr_attendance_location_requests';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'branch_id', 'request_key', 'label', 'centre_ciphertext',
        'starts_on', 'ends_on', 'status', 'submitted_at', 'reviewed_at', 'reviewed_by', 'review_ciphertext', 'location_id',
    ];

    public function own(array $employee, ?int $requestId = null): array
    {
        $requests = $this->table;
        $query = $this->owner($employee);
        if ($requestId !== null) {
            $query->where("$requests.id", $requestId);
        }

        // Read the stable key from the approved revision. The employee view can then show its current availability.
        return $query->join('hr_employee_attendance_locations approved_location', "approved_location.id = $requests.location_id"
            . " AND approved_location.employee_id = $requests.employee_id AND approved_location.tenant_id = $requests.tenant_id"
            . " AND approved_location.company_id = $requests.company_id", 'left')
            ->select("$requests.id, $requests.label, $requests.starts_on, $requests.ends_on, $requests.status, $requests.submitted_at,"
                . " $requests.reviewed_at, $requests.review_ciphertext, approved_location.location_key AS approved_location_key")
            ->orderBy("$requests.id", 'DESC')->get(50)->getResultArray();
    }

    public function withKey(array $employee, string $key): ?array
    {
        return $this->owner($employee)->where('request_key', $key)->get(1)->getRowArray();
    }

    public function requestFor(array $employee, int $id): ?array
    {
        return $this->owner($employee)->where('id', $id)->get(1)->getRowArray();
    }

    public function pending(array $scope, ?array $branchIds, int $actor, ?int $employeeId = null): array
    {
        $requests = $this->table;
        $query = $this->reviewQueue($scope, $branchIds, $actor)
            ->select("$requests.id, $requests.employee_id, $requests.label, $requests.submitted_at, e.name AS employee_name");
        if ($employeeId !== null) {
            $query->where('e.id', $employeeId)->select("$requests.centre_ciphertext, $requests.starts_on, $requests.ends_on");
        }

        return $query->orderBy("$requests.id")->get()->getResultArray();
    }

    public function reviewQueue(array $scope, ?array $branches, int $actor): BaseBuilder
    {
        $requests = $this->table;
        $query = $this->inOrganization($scope)
            ->join('hr_employees e', "e.id = $requests.employee_id AND e.tenant_id = $requests.tenant_id AND e.company_id = $requests.company_id")
            ->join('hr_branches b', 'b.id = e.branch_id AND b.tenant_id = e.tenant_id AND b.company_id = e.company_id')
            ->where(["$requests.status" => 'pending', 'e.active' => 1, 'e.user_id !=' => $actor, 'b.archived_at' => null]);
        if ($branches !== null) {
            $query->whereIn("$requests.branch_id", $branches ?: [0])->whereIn('e.branch_id', $branches ?: [0]);
        }
        return $query;
    }

    public function decide(array $employee, int $id, array $values): bool
    {
        $this->owner($employee)->where(['id' => $id, 'status' => 'pending'])->update($values);
        return $this->db->affectedRows() === 1;
    }

    private function owner(array $employee): BaseBuilder
    {
        return $this->inOrganization($employee)->where("{$this->table}.employee_id", $employee['id']);
    }
}
