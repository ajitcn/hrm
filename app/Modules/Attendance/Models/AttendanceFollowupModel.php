<?php

namespace App\Modules\Attendance\Models;

use App\Models\OrganizationScopedModel;

final class AttendanceFollowupModel extends OrganizationScopedModel
{
    protected $table = 'hr_attendance_followups';

    public function forDay(array $scope, int $branch, string $date): ?array
    {
        return $this->inOrganization($scope)->where(['branch_id' => $branch, 'work_date' => $date])->get()->getRowArray();
    }

    public function forBranches(array $scope, array $branches, string $date): array
    {
        if ($branches === []) {
            return [];
        }

        $rows = $this->inOrganization($scope)->where('work_date', $date)
            ->whereIn('branch_id', $branches)->get()->getResultArray();

        return array_column($rows, null, 'branch_id');
    }

    public function capture(array $scope, int $branch, string $date, array $snapshot): bool
    {
        $this->db->table($this->table)->ignore(true)->insert([
            'tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'],
            'branch_id' => $branch, 'work_date' => $date,
        ] + $snapshot);
        return $this->db->affectedRows() === 1;
    }
}
