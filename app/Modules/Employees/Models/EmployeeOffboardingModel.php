<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;
use DomainException;

final class EmployeeOffboardingModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_offboarding';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'resigned_on', 'last_working_day',
        'clearance', 'state', 'settlement', 'settlement_reference', 'revision',
    ];

    public function latest(array $employee): ?array
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id'])
            ->orderBy('id', 'DESC')->get(1)->getRowArray();
    }

    public function notices(array $scope, ?array $employeeIds = null): array
    {
        $query = $this->inOrganization($scope)->select('employee_id, last_working_day')->where('state', 'notice');
        if ($employeeIds !== null) {
            $query->whereIn('employee_id', $employeeIds ?: [0]);
        }
        $rows = $query->get()->getResultArray();
        return array_column($rows, 'last_working_day', 'employee_id');
    }

    public function createNotice(array $employee, array $dates): int
    {
        return (int) $this->insert([
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'],
            'employee_id' => $employee['id'], 'state' => 'notice',
        ] + $dates);
    }

    public function revise(array $employee, array $case, array $changes): void
    {
        $this->inOrganization($employee)->where([
            'employee_id' => $employee['id'], 'id' => $case['id'], 'revision' => $case['revision'],
        ])->update($changes + ['revision' => (int) $case['revision'] + 1]);
        if ($this->db->affectedRows() !== 1) {
            throw new DomainException('The offboarding record changed. Reopen it before saving.');
        }
    }
}
