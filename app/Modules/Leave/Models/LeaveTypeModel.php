<?php

namespace App\Modules\Leave\Models;

use App\Models\OrganizationScopedModel;

final class LeaveTypeModel extends OrganizationScopedModel
{
    protected $table = 'hr_leave_types';
    protected $allowedFields = ['tenant_id', 'company_id', 'name', 'balance_required', 'opening_units', 'created_at', 'archived_at'];

    public function tracked(array $scope, bool $current = false): array
    {
        $query = $this->inOrganization($scope)->where(['archived_at' => null, 'balance_required' => 1])->orderBy('name');
        // Activation may have opened a repeatable-read snapshot before taking the organization lock.
        $rows = $current && $this->db->DBDriver === 'MySQLi'
            ? $this->db->query($query->getCompiledSelect() . ' LOCK IN SHARE MODE')
            : $query->get();
        return array_column($rows->getResultArray(), null, 'id');
    }

    public function setOpeningUnits(array $scope, int $id, ?int $units): void
    {
        $this->inOrganization($scope)->where('id', $id)->update(['opening_units' => $units]);
    }

    public function listForOrganization(array $scope, bool $activeOnly = false): array
    {
        $query = $this->inOrganization($scope);
        if ($activeOnly) {
            $query->where('archived_at', null);
        }
        return $query->orderBy('name')->get()->getResultArray();
    }

    public function findScoped(array $scope, int $id): ?array
    {
        return $this->inOrganization($scope)->where('id', $id)->get()->getRowArray();
    }

    public function named(array $scope, string $name): ?array
    {
        return $this->inOrganization($scope)->where('name', $name)->get()->getRowArray();
    }

    public function archive(array $scope, int $id, ?string $time): void
    {
        $this->inOrganization($scope)->where('id', $id)->update(['archived_at' => $time]);
    }
}
