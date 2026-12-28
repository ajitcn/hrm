<?php

namespace App\Modules\Attendance\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class AttendanceMonthReviewModel extends OrganizationScopedModel
{
    protected $table = 'hr_attendance_month_reviews';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'branch_id', 'month_start', 'revision', 'state', 'timezone',
        'source_hash', 'totals', 'actor_id', 'reason', 'recorded_at',
    ];

    public function latest(array $scope, int $branch, string $start): ?array
    {
        return $this->timeline($scope, $branch, $start)->get(1)->getRowArray();
    }

    public function history(array $scope, int $branch, string $start, int $page): array
    {
        return $this->timeline($scope, $branch, $start)->get(11, ($page - 1) * 10)->getResultArray();
    }

    public function latestForBranches(array $scope, array $branches, string $month): array
    {
        if ($branches === []) {
            return [];
        }
        $latest = $this->inOrganization($scope)->selectMax('id')->where('month_start', $month)
            ->whereIn('branch_id', $branches)->groupBy('branch_id');
        $rows = $this->inOrganization($scope)->select('id, branch_id, state, revision, source_hash, timezone, recorded_at')
            ->whereIn('id', $latest)->get()->getResultArray();
        return array_column($rows, null, 'branch_id');
    }

    private function timeline(array $scope, int $branch, string $start): BaseBuilder
    {
        return $this->inOrganization($scope)->where(['branch_id' => $branch, 'month_start' => $start])
            ->orderBy('revision', 'DESC');
    }
}
