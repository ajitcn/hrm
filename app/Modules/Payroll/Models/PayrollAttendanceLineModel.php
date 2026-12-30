<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class PayrollAttendanceLineModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_attendance_lines';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'sheet_id', 'cycle', 'candidate_key', 'revision', 'state', 'day_codes',
        'eligible_units', 'leave_units', 'absence_units', 'payable_units', 'prepared_by', 'actor_id', 'reason', 'recorded_at',
    ];

    public function latest(array $scope, array $sheet, string $candidate): ?array
    {
        return $this->cycle($scope, $sheet)->where('candidate_key', $candidate)->orderBy('revision', 'DESC')->get(1)->getRowArray();
    }

    public function lastChange(array $scope, array $sheet): int
    {
        return (int) $this->cycle($scope, $sheet)->selectMax('id')->get()->getRowArray()['id'];
    }

    public function current(array $scope, array $sheet): array
    {
        $ids = $this->cycle($scope, $sheet)->selectMax('id')->groupBy('candidate_key');
        return array_column($this->cycle($scope, $sheet)->whereIn('id', $ids)->orderBy('candidate_key')->get()->getResultArray(), null, 'candidate_key');
    }

    public function history(array $scope, array $sheet, string $candidate): array
    {
        return $this->inOrganization($scope)->where(['sheet_id' => $sheet['id'], 'candidate_key' => $candidate])
            ->orderBy('cycle', 'DESC')->orderBy('revision', 'DESC')->get()->getResultArray();
    }

    private function cycle(array $scope, array $sheet): BaseBuilder
    {
        return $this->inOrganization($scope)->where(['sheet_id' => $sheet['id'], 'cycle' => $sheet['cycle']]);
    }
}
