<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class EmployeePayslipModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_payslips';

    public function forEmployee(array $employee, bool $publishedOnly = false): array
    {
        $query = $this->owner($employee)->select('id, effective_month, reference, version, state, preparer_id, reviewed_at');
        if ($publishedOnly) {
            $query->where('state', 'published');
        }
        return $query->orderBy('effective_month', 'DESC')->orderBy('version', 'DESC')->get()->getResultArray();
    }

    public function record(array $employee, int $id, bool $publishedOnly = false): ?array
    {
        $query = $this->owner($employee)->where('id', $id);
        if ($publishedOnly) {
            $query->where('state', 'published');
        }
        return $query->get()->getRowArray();
    }

    public function publishedSince(array $employee, string $since): int
    {
        return $this->owner($employee)->where(['state' => 'published', 'reviewed_at >=' => $since])->countAllResults();
    }

    public function latestForMonth(array $employee, string $month): ?array
    {
        return $this->owner($employee)->select('state, version')->where('effective_month', $month)
            ->orderBy('version', 'DESC')->get(1)->getRowArray();
    }

    public function lastFiledMonth(array $employee): ?string
    {
        return $this->owner($employee)->select('effective_month')->whereIn('state', ['pending', 'published'])
            ->orderBy('effective_month', 'DESC')->get(1)->getRowArray()['effective_month'] ?? null;
    }

    public function add(array $employee, array $record): int
    {
        $this->db->table($this->table)->insert([
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'], 'employee_id' => $employee['id'],
        ] + $record);
        return (int) $this->db->insertID();
    }

    public function review(array $employee, int $id, array $changes): bool
    {
        $this->owner($employee)->where(['id' => $id, 'state' => 'pending'])->update($changes);
        return $this->db->affectedRows() === 1;
    }

    private function owner(array $employee): BaseBuilder
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id']);
    }
}
