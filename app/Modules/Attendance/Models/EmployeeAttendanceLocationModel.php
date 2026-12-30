<?php

namespace App\Modules\Attendance\Models;

use App\Models\OrganizationScopedModel;
use App\Modules\Attendance\Services\AttendanceLocationPeriod;
use CodeIgniter\Database\BaseBuilder;
use DateTimeImmutable;

final class EmployeeAttendanceLocationModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_attendance_locations';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'location_key', 'revision', 'label', 'enabled', 'centre_ciphertext', 'radius_m',
        'starts_at', 'expires_at', 'period_timezone',
    ];

    public function current(array $employee, bool $enabledOnly = false, ?string $at = null): array
    {
        return $this->currentQuery($employee, $enabledOnly, $at)->orderBy('label')->orderBy('id')->get()->getResultArray();
    }

    public function hasEnabled(array $employee, ?string $at = null): bool
    {
        return $this->currentQuery($employee, true, $at)->countAllResults() > 0;
    }

    public function findCurrent(array $employee, string $key): ?array
    {
        return $this->owner($employee)->where('location_key', $key)
            ->orderBy('revision', 'DESC')->get(1)->getRowArray();
    }

    public function expiring(array $scope, ?array $branchIds, int $actor, string $now, string $deadline): array
    {
        if ($branchIds === []) {
            return [];
        }
        $latest = $this->inOrganization($scope)->selectMax('id')->groupBy(['employee_id', 'location_key']);
        $locations = $this->table;
        $query = $this->inOrganization($scope)
            ->select("$locations.id, $locations.label, $locations.employee_id, $locations.starts_at, $locations.expires_at, $locations.period_timezone, e.name AS employee_name")
            ->join('hr_employees e', "e.id = $locations.employee_id AND e.tenant_id = $locations.tenant_id AND e.company_id = $locations.company_id")
            ->join('hr_branches b', 'b.id = e.branch_id AND b.tenant_id = e.tenant_id AND b.company_id = e.company_id')
            ->whereIn("$locations.id", $latest)
            ->where([
                "$locations.enabled" => 1, "$locations.expires_at >" => $now, "$locations.expires_at <=" => $deadline,
                'e.active' => 1, 'b.archived_at' => null,
            ])->groupStart()->where('e.user_id !=', $actor)->orWhere('e.user_id', null)->groupEnd();
        if ($branchIds !== null) {
            $query->whereIn('e.branch_id', $branchIds);
        }
        return $query->orderBy("$locations.expires_at")->orderBy("$locations.id")->get()->getResultArray();
    }

    private function currentQuery(array $employee, bool $enabledOnly, ?string $at): BaseBuilder
    {
        $latest = $this->owner($employee)->selectMax('id')->groupBy('location_key');
        $query = $this->owner($employee)->whereIn('id', $latest);
        if (! $enabledOnly) {
            return $query;
        }
        $at ??= AttendanceLocationPeriod::utc(new DateTimeImmutable());

        return $query->where('enabled', 1)
            ->groupStart()->where('starts_at', null)->orWhere('starts_at <=', $at)->groupEnd()
            ->groupStart()->where('expires_at', null)->orWhere('expires_at >', $at)->groupEnd();
    }

    private function owner(array $employee): BaseBuilder
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id']);
    }
}
