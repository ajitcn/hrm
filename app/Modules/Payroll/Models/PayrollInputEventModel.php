<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;

final class PayrollInputEventModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_input_events';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'input_id', 'revision', 'month_start', 'category', 'amount_minor', 'currency',
        'state', 'input_reason', 'action', 'actor_id', 'action_reason', 'recorded_at', 'advance_id', 'adjusted_run_id',
    ];

    public function version(array $scope, int $input, int $revision): ?array
    {
        return $this->inOrganization($scope)->where(['input_id' => $input, 'revision' => $revision])->get(1)->getRowArray();
    }

    public function history(array $scope, int $input): array
    {
        return $this->inOrganization($scope)->where('input_id', $input)->orderBy('revision', 'DESC')->get()->getResultArray();
    }
}
