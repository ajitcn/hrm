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
        // Removing the newest version must not silently reactivate an older snapshot.
        $row = $this->inOrganization($scope)->where('month_start', $month)
            ->select($this->supportsRemoval() ? 'id, revision, source_hash, removed_at' : 'id, revision, source_hash')
            ->orderBy('revision', 'DESC')->get(1)->getRowArray();
        return isset($row['removed_at']) ? null : $row;
    }

    public function nextRevision(array $scope, string $month): int
    {
        $row = $this->inOrganization($scope)->where('month_start', $month)->selectMax('revision')->get()->getRowArray();
        return (int) $row['revision'] + 1;
    }

    public function supportsRemoval(): bool
    {
        return $this->db->fieldExists('removed_at', $this->table);
    }

    public function archive(array $scope, int $id, int $actor, string $reason, string $now): bool
    {
        $this->inOrganization($scope)->where(['id' => $id, 'removed_at' => null])->update([
            'removed_by' => $actor, 'removal_reason' => $reason, 'removed_at' => $now,
        ]);
        return $this->db->affectedRows() === 1;
    }

    public function history(array $scope, string $month, int $offset): array
    {
        return $this->versions($scope, $month)->select('id, revision, prepared_by, reason, recorded_at')
            ->orderBy('revision', 'DESC')->get(26, $offset)->getResultArray();
    }

    public function record(array $scope, int $id): ?array
    {
        $row = $this->includingRemoved($scope, $id);
        return isset($row['removed_at']) ? null : $row;
    }

    public function includingRemoved(array $scope, int $id): ?array
    {
        return $this->inOrganization($scope)->where('id', $id)->get(1)->getRowArray();
    }

    public function previous(array $scope, string $month, int $revision): ?array
    {
        return $this->versions($scope, $month)->where('revision <', $revision)->orderBy('revision', 'DESC')->get(1)->getRowArray();
    }

    public function byRequest(array $scope, int $actor, string $key): ?array
    {
        $fields = 'id, month_start, source_hash, reason';
        return $this->inOrganization($scope)->select($fields . ($this->supportsRemoval() ? ', removed_at' : ''))
            ->where(['prepared_by' => $actor, 'request_key' => $key])->get(1)->getRowArray();
    }

    private function versions(array $scope, string $month): BaseBuilder
    {
        $query = $this->inOrganization($scope)->where('month_start', $month);
        return $this->supportsRemoval() ? $query->where('removed_at', null) : $query;
    }
}
