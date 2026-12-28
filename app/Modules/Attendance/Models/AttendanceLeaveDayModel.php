<?php

namespace App\Modules\Attendance\Models;

use App\Models\OrganizationScopedModel;

final class AttendanceLeaveDayModel extends OrganizationScopedModel
{
    protected $table = 'hr_attendance_leave_days';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'branch_id', 'work_date', 'request_key', 'created_at',
        'portion', 'reference', 'actor_id', 'active_slot', 'revoked_at', 'revoked_by', 'revocation_reason', 'leave_request_id',
    ];

    public function activeOn(array $employee, string $date, ?int $branch = null): ?array
    {
        $query = $this->inOrganization($employee)->where([
            'employee_id' => $employee['id'], 'work_date' => $date, 'active_slot' => 1,
        ]);
        if ($branch !== null) {
            $query->where('branch_id', $branch);
        }
        return $query->get()->getRowArray();
    }

    public function findEntry(array $scope, int $id, ?array $branches): ?array
    {
        $query = $this->inOrganization($scope)->where('id', $id);
        if ($branches !== null) {
            $query->whereIn('branch_id', $branches ?: [0]);
        }
        return $query->get()->getRowArray();
    }

    public function byKey(array $employee, string $key): ?array
    {
        return $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'request_key' => $key])->get()->getRowArray();
    }

    public function activeDates(array $employee, string $start, string $end): array
    {
        return array_column($this->inOrganization($employee)->select('work_date')->where([
            'employee_id' => $employee['id'], 'work_date >=' => $start, 'work_date <=' => $end, 'active_slot' => 1,
        ])->get()->getResultArray(), 'work_date');
    }

    public function revokeManaged(array $employee, int $requestId, array $values): void
    {
        $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'leave_request_id' => $requestId, 'active_slot' => 1])
            ->update($values + ['active_slot' => null]);
    }

    public function revoke(array $employee, int $id, array $values): bool
    {
        $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'id' => $id, 'active_slot' => 1])
            ->update($values + ['active_slot' => null]);
        return $this->db->affectedRows() === 1;
    }
}
