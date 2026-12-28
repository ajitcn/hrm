<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class PayrollStatutoryReconciliationModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_statutory_reconciliations';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'calculation_id', 'revision', 'state',
        'amounts', 'source_reference', 'request_key', 'preparer_id', 'prepared_at',
    ];

    public function ready(): bool
    {
        return $this->db->tableExists($this->table);
    }

    public function latestForCalculation(array $scope, int $calculation): array
    {
        $ids = $this->inCalculation($scope, $calculation)->selectMax('id')->groupBy('employee_id');
        return array_column($this->inCalculation($scope, $calculation)->whereIn('id', $ids)->get()->getResultArray(), null, 'employee_id');
    }

    public function latest(array $scope, int $calculation, int $employee): ?array
    {
        return $this->inCalculation($scope, $calculation)->where('employee_id', $employee)->orderBy('revision', 'DESC')->get(1)->getRowArray();
    }

    public function history(array $scope, int $calculation, int $employee): array
    {
        return $this->inCalculation($scope, $calculation)->where('employee_id', $employee)->orderBy('revision', 'DESC')->get()->getResultArray();
    }

    public function request(array $scope, int $calculation, int $actor, string $key): ?array
    {
        return $this->inCalculation($scope, $calculation)->where(['preparer_id' => $actor, 'request_key' => $key])->get(1)->getRowArray();
    }

    public function decide(array $scope, int $calculation, array $entry, array $changes): bool
    {
        $this->inCalculation($scope, $calculation)->where([
            'id' => $entry['id'], 'employee_id' => $entry['employee_id'], 'state' => $entry['state'],
        ])->update($changes);
        return $this->db->affectedRows() === 1;
    }

    private function inCalculation(array $scope, int $calculation): BaseBuilder
    {
        return $this->inOrganization($scope)->where('calculation_id', $calculation);
    }
}
