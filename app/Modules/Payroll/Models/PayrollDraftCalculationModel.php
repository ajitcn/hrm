<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class PayrollDraftCalculationModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_calculation_drafts';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'draft_id', 'attendance_event_id', 'formula_version',
        'source_hash', 'snapshot', 'prepared_by', 'reason', 'recorded_at',
    ];

    public function forSources(array $scope, int $draftId, int $lockId, string $formula): ?array
    {
        return $this->inDraft($scope, $draftId)->select('id, source_hash')
            ->where(['attendance_event_id' => $lockId, 'formula_version' => $formula])->get(1)->getRowArray();
    }

    public function record(array $scope, int $draftId, int $id): ?array
    {
        return $this->inDraft($scope, $draftId)->where('id', $id)->get(1)->getRowArray();
    }

    public function history(array $scope, int $draftId, int $offset): array
    {
        return $this->inDraft($scope, $draftId)->select('id, attendance_event_id, prepared_by, reason, recorded_at')
            ->orderBy('id', 'DESC')->get(26, $offset)->getResultArray();
    }

    private function inDraft(array $scope, int $draftId): BaseBuilder
    {
        return $this->inOrganization($scope)->where('draft_id', $draftId);
    }
}
