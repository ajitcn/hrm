<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;

final class PayrollArrearsModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_arrears_workpapers';

    public function linkedInput(array $scope, int $input): ?array
    {
        return $this->inOrganization($scope)->where('input_id', $input)->get()->getRowArray();
    }

    public function source(array $scope, int $run, int $employee): ?array
    {
        return $this->inOrganization($scope)->where(['run_id' => $run, 'employee_id' => $employee])->get()->getRowArray();
    }

    public function append(array $record): void
    {
        $this->db->table($this->table)->insert($record);
    }
}
