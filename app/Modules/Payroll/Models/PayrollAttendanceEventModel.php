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

    public function lockedVersion(array $scope, int $sheet, int $version): ?array
    {
        return $this->inOrganization($scope)->where(['sheet_id' => $sheet, 'version' => $version, 'action' => 'locked'])->get(1)->getRowArray();
    }
}
