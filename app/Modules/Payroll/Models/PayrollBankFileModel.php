<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;

final class PayrollBankFileModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_bank_files';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'run_id', 'layout_id', 'generated_by', 'generated_at', 'filename', 'ciphertext',
        'active_slot', 'revision', 'request_key',
    ];

    public function forRun(array $scope, int $run, bool $metadataOnly = false): ?array
    {
        $query = $this->inOrganization($scope)->where(['run_id' => $run, 'active_slot' => 1]);
        if ($metadataOnly) {
            $query->select('id, layout_id, filename, generated_at, generated_by, revision');
        }
        return $query->get(1)->getRowArray();
    }

    public function history(array $scope, int $run): array
    {
        return $this->inOrganization($scope)->select('id, filename, revision, voided_at, void_reason')
            ->where('run_id', $run)->orderBy('revision', 'DESC')->get()->getResultArray();
    }

    public function version(array $scope, int $run, int $id): ?array
    {
        return $this->inOrganization($scope)->where(['run_id' => $run, 'id' => $id])->get(1)->getRowArray();
    }

    public function byRequest(array $scope, int $run, string $key): ?array
    {
        return $this->inOrganization($scope)->where(['run_id' => $run, 'request_key' => $key])->get(1)->getRowArray();
    }

    public function voidFile(array $scope, int $run, int $id, array $changes): bool
    {
        $this->inOrganization($scope)->where(['run_id' => $run, 'id' => $id, 'active_slot' => 1])->update($changes);
        return $this->db->affectedRows() === 1;
    }
}
