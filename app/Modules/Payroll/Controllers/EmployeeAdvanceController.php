<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Employees\Controllers\EmployeeRecordController;
use App\Modules\Payroll\Services\EmployeeAdvances;
use DomainException;

final class EmployeeAdvanceController extends EmployeeRecordController
{
    public function save(int $companyId, int $employeeId)
    {
        try {
            $data = $this->record($companyId, $employeeId, 'payroll_inputs');
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$companyId/employees/$employeeId/employment";
        $employee = $data['employee'];
        $actor = (int) auth()->id();
        $advances = new EmployeeAdvances(db_connect());

        return match ($this->input('action')) {
            'record' => $this->employeeChange($path, fn () => $advances->record(
                $employee, $actor, $data['org']['currency'], $this->input('paid_on'), $this->input('reference'),
                $this->input('amount'), $this->input('reason'),
            ), 'Advance payment record saved.'),
            'void' => $this->employeeChange($path, fn () => $advances->void(
                $employee, $actor, $this->number('advance_id'), $this->input('reason'),
            ), 'Advance record marked as void.'),
            default => redirect()->to(site_url($path))->with('admin_error', 'Select an advance record action.'),
        };
    }
}
