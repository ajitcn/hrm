<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class EmployeeAdvanceModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_advances';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'reference', 'revision', 'paid_on', 'amount_minor', 'currency',
        'reason', 'recorded_by', 'created_at',
    ];

    public function forEmployee(array $employee): array
    {
        return $this->owner($employee)->orderBy('paid_on', 'DESC')->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function versionsForReference(array $employee, string $reference): array
    {
        return $this->owner($employee)->where('reference', $reference)->orderBy('revision', 'DESC')->get()->getResultArray();
    }

    public function forInput(array $employee, int $id): ?array
    {
        return $this->owner($employee)->where('id', $id)->get(1)->getRowArray();
    }

    public function voidRecord(array $employee, int $id, array $values): bool
    {
        $this->owner($employee)->where(['id' => $id, 'voided_at' => null])->update($values);
        return $this->db->affectedRows() === 1;
    }

    private function owner(array $employee): BaseBuilder
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id']);
    }
}
