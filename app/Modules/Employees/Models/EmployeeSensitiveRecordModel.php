<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class EmployeeSensitiveRecordModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_sensitive_records';

    public function photoOwners(array $scope, ?array $employeeIds = null, ?array $draftIds = null): array
    {
        // The directory only needs photo presence. The existing image endpoint authorizes and decrypts each photo.
        $query = $this->inOrganization($scope)
            ->select('owner_type, owner_id')
            ->where(['kind' => 'photo', 'ciphertext !=' => '']);
        if ($employeeIds !== null && $draftIds !== null) {
            $query->groupStart()->groupStart()->where('owner_type', 'employee')->whereIn('owner_id', $employeeIds ?: [0])->groupEnd()
                ->orGroupStart()->where('owner_type', 'onboarding')->whereIn('owner_id', $draftIds ?: [0])->groupEnd()->groupEnd();
        }
        $rows = $query->get()->getResultArray();
        $owners = [];
        foreach ($rows as $row) {
            $owners[$row['owner_type']][(int) $row['owner_id']] = true;
        }

        return $owners;
    }

    public function findForOwner(array $employee, bool $draft, string $kind, bool $lock = false): ?array
    {
        $query = $this->owner($employee, $draft)->where('kind', $kind);
        return ($lock && $this->db->DBDriver === 'MySQLi'
            ? $this->db->query($query->getCompiledSelect() . ' FOR UPDATE') : $query->get())->getRowArray();
    }

    public function saveForOwner(array $employee, bool $draft, string $kind, array $values, bool $exists): void
    {
        if ($exists) {
            $this->owner($employee, $draft)->where('kind', $kind)->update($values);
            return;
        }
        $this->db->table($this->table)->insert($values + [
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'],
            'owner_type' => $draft ? 'onboarding' : 'employee', 'owner_id' => $employee['id'], 'kind' => $kind,
        ]);
    }

    public function transfer(array $scope, int $draftId, int $employeeId): void
    {
        $this->owner($scope + ['id' => $draftId], true)->update(['owner_type' => 'employee', 'owner_id' => $employeeId]);
    }

    private function owner(array $employee, bool $draft): BaseBuilder
    {
        return $this->inOrganization($employee)->where(['owner_type' => $draft ? 'onboarding' : 'employee', 'owner_id' => $employee['id']]);
    }
}
