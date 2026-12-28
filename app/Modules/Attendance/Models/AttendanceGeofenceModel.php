<?php

namespace App\Modules\Attendance\Models;

use App\Models\OrganizationScopedModel;
use DomainException;

final class AttendanceGeofenceModel extends OrganizationScopedModel
{
    protected $table = 'hr_attendance_geofences';
    protected $allowedFields = ['tenant_id', 'company_id', 'branch_id', 'revision', 'enabled', 'latitude', 'longitude', 'radius_m'];

    public function forBranches(array $scope, array $branchIds): array
    {
        if ($branchIds === []) {
            return [];
        }
        $latest = $this->inOrganization($scope)->selectMax('id')
            ->whereIn('branch_id', $branchIds)->groupBy('branch_id');
        $rows = $this->inOrganization($scope)->whereIn('id', $latest)->get()->getResultArray();
        return array_column($rows, null, 'branch_id');
    }

    public function lockBranch(array $scope, int $branchId, bool $changing): void
    {
        $query = $this->db->table('hr_branches')->select('id')->where([
            'tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'], 'id' => $branchId,
        ]);
        if ($changing) {
            $query->where('archived_at', null);
        }

        // The branch row also serializes the first policy revision, when no revision row exists yet.
        if ($this->db->DBDriver === 'MySQLi') {
            $clause = $changing ? ' FOR UPDATE' : ' LOCK IN SHARE MODE';
            $branch = $this->db->query($query->getCompiledSelect() . $clause)->getRowArray();
        } else {
            // SQLite takes its write reservation before reading the current revision.
            if ($changing) {
                $this->db->table('hr_branches')->where([
                    'tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'], 'id' => $branchId, 'archived_at' => null,
                ])->set('id', 'id', false)->update();
            }
            $branch = $query->get()->getRowArray();
        }
        if ($branch === null) {
            throw new DomainException('Select an available branch in this organization.');
        }
    }

    public function current(array $scope, int $branchId): ?array
    {
        $query = $this->inOrganization($scope)->where('branch_id', $branchId)->orderBy('revision', 'DESC')->limit(1);
        // Use a current read even if employee authorization opened a repeatable-read snapshot earlier in the tap.
        if ($this->db->DBDriver === 'MySQLi') {
            return $this->db->query($query->getCompiledSelect() . ' LOCK IN SHARE MODE')->getRowArray();
        }
        return $query->get()->getRowArray();
    }
}
