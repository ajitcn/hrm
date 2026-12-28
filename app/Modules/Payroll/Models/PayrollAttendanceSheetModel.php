<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;

final class PayrollAttendanceSheetModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_attendance_sheets';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'draft_id', 'month_start', 'cycle', 'version', 'active_slot', 'evidence_json',
    ];

    public function forDraft(array $scope, int $draft): ?array
    {
        return $this->inOrganization($scope)->where('draft_id', $draft)->get(1)->getRowArray();
    }

    public function lockedForMonth(array $scope, string $month): ?array
    {
        return $this->inOrganization($scope)->where(['month_start' => $month, 'active_slot' => 1])->get(1)->getRowArray();
    }

    public function revise(array $scope, array $sheet, array $changes): bool
    {
        $this->inOrganization($scope)->where(['id' => $sheet['id'], 'version' => $sheet['version']])->update($changes);
        return $this->db->affectedRows() === 1;
    }

    public function hasFiledPayslip(array $scope, string $month): bool
    {
        return (new PayrollFinalRunModel($this->db))->locked($scope, $month)
            || $this->db->table('hr_employee_payslips')->where($scope + ['effective_month' => $month])
            ->whereIn('state', ['pending', 'published'])->countAllResults() > 0;
    }
}
