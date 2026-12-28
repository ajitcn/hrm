<?php

namespace App\Modules\Leave\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class LeaveCreditReservationModel extends OrganizationScopedModel
{
    protected $table = 'hr_leave_credit_reservations';
    protected $allowedFields = ['tenant_id', 'company_id', 'employee_id', 'request_id', 'credit_id', 'units'];

    public function allocated(array $employee, array $credits): array
    {
        // Requests retain their allocation history after rejection or cancellation.
        return array_column($this->inOrganization($employee)
            ->select('hr_leave_credit_reservations.credit_id')->selectSum('hr_leave_credit_reservations.units')
            ->join('hr_leave_requests r', 'r.id = hr_leave_credit_reservations.request_id AND r.tenant_id = hr_leave_credit_reservations.tenant_id'
                . ' AND r.company_id = hr_leave_credit_reservations.company_id AND r.employee_id = hr_leave_credit_reservations.employee_id')
            ->where('hr_leave_credit_reservations.employee_id', $employee['id'])->whereIn('hr_leave_credit_reservations.credit_id', $credits)
            ->whereIn('r.status', ['pending', 'approved', 'cancel_pending'])->groupBy('hr_leave_credit_reservations.credit_id')
            ->get()->getResultArray(), 'units', 'credit_id');
    }

    public function pendingTransfers(array $employee, int $type, int $year): int
    {
        $pending = fn (): BaseBuilder => $this->withCreditAndRequest($employee)->selectSum('hr_leave_credit_reservations.units')
            ->where(['c.type_id' => $type, 'r.status' => 'pending']);
        $incoming = $pending()->where(['c.balance_year <' => $year, 'r.start_date >=' => "$year-01-01", 'r.start_date <=' => "$year-12-31"])
            ->get()->getRowArray()['units'] ?? 0;
        $outgoing = $pending()->where(['c.balance_year' => $year, 'r.start_date >' => "$year-12-31"])
            ->get()->getRowArray()['units'] ?? 0;
        return (int) $incoming - (int) $outgoing;
    }

    public function sourceYears(array $employee, int $requestId, int $targetYear): array
    {
        return array_column($this->withCreditAndRequest($employee)->select('c.balance_year')->selectSum('hr_leave_credit_reservations.units')
            ->where(['r.id' => $requestId, 'c.balance_year <' => $targetYear])->groupBy('c.balance_year')->get()->getResultArray(),
            'units', 'balance_year');
    }

    public function hasOpenTransfers(array $employee, int $type, int $year, string $today): bool
    {
        return $this->withCreditAndRequest($employee)->where(['c.type_id' => $type, 'c.balance_year' => $year, 'r.start_date >' => "$year-12-31"])
            ->groupStart()->whereIn('r.status', ['pending', 'cancel_pending'])
            ->orGroupStart()->where(['r.status' => 'approved', 'r.start_date >=' => $today, 'r.cancel_reviewed_at' => null])->groupEnd()
            ->groupEnd()->countAllResults() > 0;
    }

    private function withCreditAndRequest(array $employee): BaseBuilder
    {
        return $this->inOrganization($employee)
            ->join('hr_leave_ledger c', 'c.id = hr_leave_credit_reservations.credit_id AND c.tenant_id = hr_leave_credit_reservations.tenant_id'
                . ' AND c.company_id = hr_leave_credit_reservations.company_id AND c.employee_id = hr_leave_credit_reservations.employee_id')
            ->join('hr_leave_requests r', 'r.id = hr_leave_credit_reservations.request_id AND r.tenant_id = hr_leave_credit_reservations.tenant_id'
                . ' AND r.company_id = hr_leave_credit_reservations.company_id AND r.employee_id = hr_leave_credit_reservations.employee_id')
            ->where('hr_leave_credit_reservations.employee_id', $employee['id']);
    }
}
