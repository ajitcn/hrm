<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;

final class PayrollBankLayoutModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_bank_layouts';
    protected $allowedFields = ['tenant_id', 'company_id', 'name', 'reference', 'layout', 'state', 'prepared_by', 'prepared_at', 'request_key'];

    public function ready(): bool
    {
        return $this->db->tableExists($this->table);
    }

    public function listing(array $scope, ?string $state = null): array
    {
        $query = $this->inOrganization($scope)->select('id, name, reference, state, prepared_by, reviewed_at, decision_reason');
        if ($state !== null) {
            $query->where('state', $state);
        }
        return $query->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function scopedRecord(array $scope, int $id): ?array
    {
        return $this->inOrganization($scope)->where('id', $id)->get(1)->getRowArray();
    }

    public function byRequest(array $scope, int $actor, string $key): ?array
    {
        return $this->inOrganization($scope)->where(['prepared_by' => $actor, 'request_key' => $key])->get(1)->getRowArray();
    }

    public function decide(array $scope, int $id, array $values): bool
    {
        $this->inOrganization($scope)->where(['id' => $id, 'state' => 'pending'])->update($values);
        return $this->db->affectedRows() === 1;
    }
}
