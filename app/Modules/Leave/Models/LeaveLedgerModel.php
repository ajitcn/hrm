<?php

namespace App\Modules\Leave\Models;

use App\Models\OrganizationScopedModel;

final class LeaveLedgerModel extends OrganizationScopedModel
{
    protected $table = 'hr_leave_ledger';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'type_id', 'request_id', 'balance_year', 'units',
        'kind', 'reason', 'request_key', 'actor_id', 'created_at',
        'earned_on', 'expires_on', 'expiry_timezone', 'source_credit_id',
    ];

    public function balance(array $employee, int $typeId, int $year): int
    {
        return (int) ($this->inOrganization($employee)->selectSum('units')->where([
            'employee_id' => $employee['id'], 'type_id' => $typeId, 'balance_year' => $year,
        ])->get()->getRowArray()['units'] ?? 0);
    }

    public function annualAllowance(array $employee, int $year): array
    {
        return array_column($this->inOrganization($employee)
            ->select('type_id')
            ->select("SUM(CASE WHEN kind = 'opening' THEN units ELSE 0 END) AS opening_units", false)
            ->select("SUM(CASE WHEN kind IN ('usage', 'reversal') THEN 0 ELSE units END) AS allowance_units", false)
            ->where(['employee_id' => $employee['id'], 'balance_year' => $year])
            ->groupBy('type_id')->get()->getResultArray(), null, 'type_id');
    }

    public function history(array $employee, int $year): array
    {
        return $this->inOrganization($employee)->select('hr_leave_ledger.*, t.name AS type_name')
            ->join('hr_leave_types t', 't.id = hr_leave_ledger.type_id AND t.tenant_id = hr_leave_ledger.tenant_id AND t.company_id = hr_leave_ledger.company_id')
            ->where(['hr_leave_ledger.employee_id' => $employee['id'], 'balance_year' => $year])
            ->orderBy('hr_leave_ledger.id', 'DESC')->get(50)->getResultArray();
    }

    public function byKey(array $employee, string $key): ?array
    {
        return $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'request_key' => $key])->get()->getRowArray();
    }

    public function hasKind(array $employee, int $type, int $year, array $kinds): bool
    {
        return $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'type_id' => $type, 'balance_year' => $year])
            ->whereIn('kind', $kinds)->countAllResults() !== 0;
    }

    public function hasEntries(array $employee, int $type, int $year): bool
    {
        return $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'type_id' => $type, 'balance_year' => $year])
            ->get(1)->getRowArray() !== null;
    }

    public function rollingCredits(array $employee, int $type, int $year): array
    {
        return $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'type_id' => $type, 'balance_year' => $year])
            ->where('expires_on !=', null)->orderBy('expires_on')->orderBy('id')->get()->getResultArray();
    }

    public function postedExpiries(array $employee, array $credits): array
    {
        return array_column($this->inOrganization($employee)->select('source_credit_id')->selectSum('units')
            ->where('employee_id', $employee['id'])->whereIn('source_credit_id', $credits)
            ->groupBy('source_credit_id')->get()->getResultArray(), 'units', 'source_credit_id');
    }

    public function dueCredits(array $scope, string $latestDate, int $after): array
    {
        $outer = $this->db->escapeIdentifiers($this->db->prefixTable($this->table));
        $expired = $this->db->table('hr_leave_ledger expiry')->select('COALESCE(SUM(expiry.units), 0)', false)
            ->where(['expiry.tenant_id' => $scope['tenant_id'], 'expiry.company_id' => $scope['company_id']])
            ->where("expiry.source_credit_id = $outer.id", null, false)->getCompiledSelect();
        $held = $this->db->table('hr_leave_credit_reservations held')->select('COALESCE(SUM(held.units), 0)', false)
            ->join('hr_leave_requests r', 'r.id = held.request_id AND r.tenant_id = held.tenant_id AND r.company_id = held.company_id AND r.employee_id = held.employee_id')
            ->where(['held.tenant_id' => $scope['tenant_id'], 'held.company_id' => $scope['company_id']])
            ->where("held.credit_id = $outer.id", null, false)->whereIn('r.status', ['pending', 'approved', 'cancel_pending'])->getCompiledSelect();
        return $this->inOrganization($scope)->select('id, employee_id')->where(['expires_on <=' => $latestDate, 'id >' => $after])
            ->where("$outer.units + ($expired) - ($held) > 0", null, false)
            ->orderBy('id')->get(100)->getResultArray();
    }

    public function expiryCredit(array $scope, int $id): ?array
    {
        return $this->inOrganization($scope)->where('id', $id)->where('expires_on !=', null)->get()->getRowArray();
    }
}
