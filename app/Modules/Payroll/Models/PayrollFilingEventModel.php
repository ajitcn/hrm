<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;

final class PayrollFilingEventModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_filing_events';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'report_key', 'report_hash', 'state', 'reference', 'note',
        'actor_id', 'recorded_at', 'previous_id', 'ciphertext',
    ];

    public function ready(): bool
    {
        return $this->db->tableExists($this->table);
    }

    public function history(array $scope, string $key): array
    {
        return $this->inOrganization($scope)->select('id, report_key, report_hash, state, reference, note, actor_id, recorded_at, previous_id')
            ->where('report_key', $key)->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function submitted(array $scope, int $id): ?array
    {
        return $this->inOrganization($scope)->where(['id' => $id, 'state' => 'submitted'])->get(1)->getRowArray();
    }
}
