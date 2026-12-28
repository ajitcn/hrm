<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class PayrollDraftRunModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_draft_runs';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'month_start', 'revision', 'prepared_by', 'request_key',
        'source_hash', 'snapshot', 'reason', 'recorded_at',
    ];

    public function latest(array $scope, string $month): ?array
    {
        return $this->versions($scope, $month)->select('id, revision, source_hash')
            ->orderBy('revision', 'DESC')->get(1)->getRowArray();
    }

    public function history(array $scope, string $month, int $offset): array
    {
        return $this->versions($scope, $month)->select('id, revision, prepared_by, reason, recorded_at')
            ->orderBy('revision', 'DESC')->get(26, $offset)->getResultArray();
    }

    public function record(array $scope, int $id): ?array
    {
        return $this->inOrganization($scope)->where('id', $id)->get(1)->getRowArray();
    }

    public function previous(array $scope, string $month, int $revision): ?array
    {
        return $this->versions($scope, $month)->where('revision <', $revision)->orderBy('revision', 'DESC')->get(1)->getRowArray();
    }

    public function byRequest(array $scope, int $actor, string $key): ?array
    {
        return $this->inOrganization($scope)->select('id, month_start, source_hash, reason')
            ->where(['prepared_by' => $actor, 'request_key' => $key])->get(1)->getRowArray();
    }

    private function versions(array $scope, string $month): BaseBuilder
    {
        return $this->inOrganization($scope)->where('month_start', $month);
    }
}
