<?php

namespace App\Modules\Attendance\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class AttendanceBreakModel extends OrganizationScopedModel
{
    protected $table = 'hr_attendance_breaks';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'session_id', 'start_utc', 'end_utc',
        'start_key', 'end_key', 'open_slot',
    ];

    public function forSessions(array $employee, array $sessionIds): array
    {
        if ($sessionIds === []) {
            return [];
        }

        return $this->forEmployee($employee)->whereIn('session_id', $sessionIds)
            ->orderBy('start_utc')->orderBy('id')->get()->getResultArray();
    }

    public function latestForSession(array $employee, int $sessionId): ?array
    {
        return $this->forEmployee($employee)->where('session_id', $sessionId)
            ->orderBy('id', 'DESC')->get(1)->getRowArray();
    }

    public function openForSession(array $employee, int $sessionId): ?array
    {
        return $this->forEmployee($employee)->where(['session_id' => $sessionId, 'open_slot' => 1])->get()->getRowArray();
    }

    public function close(array $employee, int $sessionId, int $breakId, string $key, string $time): bool
    {
        $this->forEmployee($employee)->where(['session_id' => $sessionId, 'id' => $breakId, 'open_slot' => 1])
            ->update(['end_key' => $key, 'end_utc' => $time, 'open_slot' => null]);
        return $this->db->affectedRows() === 1;
    }

    private function forEmployee(array $employee): BaseBuilder
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id']);
    }
}
