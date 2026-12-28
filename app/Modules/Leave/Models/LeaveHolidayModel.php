<?php

namespace App\Modules\Leave\Models;

use App\Models\OrganizationScopedModel;

final class LeaveHolidayModel extends OrganizationScopedModel
{
    protected $table = 'hr_leave_holidays';
    protected $allowedFields = ['tenant_id', 'company_id', 'branch_key', 'work_date', 'name', 'active_slot', 'created_at', 'archived_at'];

    public function calendar(array $scope, string $start, string $end, ?array $branchIds): array
    {
        $query = $this->inOrganization($scope)->where(['work_date >=' => $start, 'work_date <=' => $end, 'active_slot' => 1]);
        if ($branchIds !== null) {
            $query->whereIn('branch_key', [0, ...$branchIds]);
        }
        return $query->orderBy('work_date')->orderBy('branch_key')->get()->getResultArray();
    }

    public function forBranch(array $scope, int $branch, string $start, string $end): array
    {
        // The branch row is ordered after the company row and overrides its label on the same date.
        return array_column($this->calendar($scope, $start, $end, [$branch]), null, 'work_date');
    }

    public function activeForArea(array $scope, int $branch, string $date): ?array
    {
        return $this->inOrganization($scope)->where(['branch_key' => $branch, 'work_date' => $date, 'active_slot' => 1])->get()->getRowArray();
    }

    public function findScoped(array $scope, int $id, ?array $branches = null): ?array
    {
        return $this->inBranches($this->inOrganization($scope), $branches, 'branch_key')->where('id', $id)->get()->getRowArray();
    }

    public function archive(array $scope, int $id, string $time): void
    {
        $this->inOrganization($scope)->where(['id' => $id, 'active_slot' => 1])
            ->update(['archived_at' => $time, 'active_slot' => null]);
    }
}
