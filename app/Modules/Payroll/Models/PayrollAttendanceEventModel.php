<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;

final class PayrollAttendanceEventModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_attendance_events';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'sheet_id', 'version', 'cycle', 'actor_id', 'reason', 'recorded_at', 'action', 'payload',
    ];

    public function latest(array $scope, int $sheet): ?array
    {
        return $this->inOrganization($scope)->where('sheet_id', $sheet)->orderBy('version', 'DESC')->get(1)->getRowArray();
    }

    public function history(array $scope, int $sheet): array
    {
        return $this->inOrganization($scope)->select('version, cycle, actor_id, reason, recorded_at, action')
            ->where('sheet_id', $sheet)->orderBy('version', 'DESC')->get()->getResultArray();
    }

    public function lockById(array $scope, int $id): ?array
    {
        return $this->inOrganization($scope)->select('payload')->where(['id' => $id, 'action' => 'locked'])
            ->get(1)->getRowArray();
    }

    public function wasLocked(array $scope, int $sheet): bool
    {
        return $this->inOrganization($scope)->where(['sheet_id' => $sheet, 'action' => 'locked'])->countAllResults() > 0;
    }

    public function lockedVersion(array $scope, int $sheet, int $version): ?array
    {
        return $this->inOrganization($scope)->where(['sheet_id' => $sheet, 'version' => $version, 'action' => 'locked'])->get(1)->getRowArray();
    }
}
