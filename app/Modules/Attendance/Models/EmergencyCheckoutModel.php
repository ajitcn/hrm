<?php

namespace App\Modules\Attendance\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class EmergencyCheckoutModel extends OrganizationScopedModel
{
    protected $table = 'hr_emergency_checkouts';

    public function record(array $employee, int $session): ?array
    {
        return $this->own($employee)->where('session_id', $session)->get()->getRowArray();
    }

    public function pending(array $employee): array
    {
        return $this->own($employee)->where('report_submitted_at', null)->orderBy('checked_out_at', 'DESC')->get(50)->getResultArray();
    }

    public function pendingOn(array $employee, int $branch, string $date): bool
    {
        return $this->deadline($employee, $branch, $date) !== null;
    }

    public function deadline(array $employee, int $branch, string $date): ?string
    {
        return $this->own($employee)->selectMin('report_due_at')->where([
            'report_submitted_at' => null, 'branch_id' => $branch, 'work_date' => $date,
        ])->get()->getRowArray()['report_due_at'] ?? null;
    }

    public function recordReport(array $employee, int $session, string $time): bool
    {
        $this->own($employee)->where(['session_id' => $session, 'report_submitted_at' => null])->update(['report_submitted_at' => $time]);
        return $this->db->affectedRows() === 1;
    }

    private function own(array $employee): BaseBuilder
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id']);
    }
}
