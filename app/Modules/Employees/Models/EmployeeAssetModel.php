<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;
use DomainException;

final class EmployeeAssetModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_assets';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'asset_tag', 'active_tag', 'asset_name', 'request_key',
        'assigned_by', 'assigned_at', 'assigned_on', 'assignment_reason',
        'returned_by', 'returned_at', 'returned_on', 'return_reason',
    ];

    public function forEmployee(array $employee): array
    {
        return $this->forCustodian($employee)->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function hasOutstanding(array $employee): bool
    {
        return $this->forCustodian($employee)->select('id')->where('returned_at', null)->get(1)->getRowArray() !== null;
    }

    public function tagInUse(array $scope, string $tag): bool
    {
        return $this->inOrganization($scope)->select('id')->where('active_tag', $tag)->get(1)->getRowArray() !== null;
    }

    public function byRequest(array $employee, string $key): ?array
    {
        return $this->forCustodian($employee)->where('request_key', $key)->get()->getRowArray();
    }

    public function findAssignment(array $employee, int $id): array
    {
        return $this->forCustodian($employee)->where('id', $id)->get()->getRowArray()
            ?? throw new DomainException('Choose an asset assigned to this employee.');
    }

    public function recordReturn(array $employee, int $id, array $details): void
    {
        $this->forCustodian($employee)->where(['id' => $id, 'returned_at' => null])
            ->update($details + ['active_tag' => null]);
        if ($this->db->affectedRows() !== 1) {
            throw new DomainException('This asset assignment changed. Reload the page before recording a return.');
        }
    }

    private function forCustodian(array $employee): BaseBuilder
    {
        return $this->inOrganization($employee)->where('employee_id', (int) $employee['id']);
    }
}
