<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;
use App\Modules\Payroll\Services\PayrollGrossCalculator;

final class PayrollProgressModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_calculation_drafts';

    public function pendingWork(array $scope, string $from, string $until): array
    {
        // Company-wide attendance and leave access is checked by the dashboard before this aggregate.
        $counts = [];
        if ($this->db->tableExists('hr_attendance_corrections')) {
            $counts['Pending attendance corrections'] = $this->db->table('hr_attendance_corrections')
                ->where($scope + ['status' => 'pending', 'work_date >=' => $from, 'work_date <' => $until])->countAllResults();
        }
        if ($this->db->tableExists('hr_leave_request_days') && $this->db->tableExists('hr_leave_requests')) {
            $counts['Pending leave or cancellation'] = $this->db->table('hr_leave_request_days d')
                ->join('hr_leave_requests r', 'r.id = d.request_id AND r.employee_id = d.employee_id AND r.tenant_id = d.tenant_id AND r.company_id = d.company_id')
                ->select('d.request_id')->distinct()
                ->where(['d.tenant_id' => $scope['tenant_id'], 'd.company_id' => $scope['company_id'],
                    'd.active_slot' => 1, 'd.work_date >=' => $from, 'd.work_date <' => $until])
                ->whereIn('r.status', ['pending', 'cancel_pending'])->countAllResults();
        }
        return $counts;
    }

    // A reopened attendance sheet invalidates the old calculation as a continuation target.
    public function calculation(array $scope, int $draft, int $lock): ?int
    {
        if (! $this->db->tableExists($this->table)) {
            return null;
        }
        $row = $this->inOrganization($scope)->select('id')
            ->where(['draft_id' => $draft, 'attendance_event_id' => $lock])
            ->whereIn('formula_version', [PayrollGrossCalculator::VERSION, PayrollGrossCalculator::SCHEDULED_DEDUCTION_VERSION])
            ->orderBy('id', 'DESC')->get(1)->getRowArray();

        return $row === null ? null : (int) $row['id'];
    }
}
