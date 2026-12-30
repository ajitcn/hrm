<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;

final class EmployeePayrollProfileModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_payroll_profiles';

    public function forEmployee(array $employee, ?string $asOf = null): array
    {
        $profiles = $this->inOrganization($employee)->select($this->table . '.*, s.monthly_minor, s.currency')
            ->join('hr_employee_salary_details s', 's.id = ' . $this->table . '.salary_id AND s.employee_id = ' . $this->table . '.employee_id'
                . ' AND s.tenant_id = ' . $this->table . '.tenant_id AND s.company_id = ' . $this->table . '.company_id')
            ->where($this->table . '.employee_id', $employee['id'])->orderBy($this->table . '.effective_month', 'DESC')->get()->getResultArray();
        if ($asOf !== null) {
            $changes = (new PayrollApplicabilityModel($this->db))->effective($employee, array_column($profiles, 'id'), $asOf);
            foreach ($profiles as $i => $profile) {
                $change = $changes[$employee['id']][$profile['id']] ?? null;
                if ($change !== null) {
                    $profiles[$i]['applicability'] = $change['applicability'];
                    $profiles[$i]['settings_month'] = $change['effective_month'];
                }
            }
        }
        return $profiles;
    }

    public function latest(array $employee): ?array
    {
        return $this->inOrganization($employee)->select('effective_month')->where('employee_id', $employee['id'])
            ->orderBy('effective_month', 'DESC')->get(1)->getRowArray();
    }

    public function forSalary(array $employee, int $salaryId): ?array
    {
        return $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'salary_id' => $salaryId])
            ->get(1)->getRowArray();
    }

    public function add(array $employee, array $record): int
    {
        $this->db->table($this->table)->insert([
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'], 'employee_id' => $employee['id'],
        ] + $record);
        return (int) $this->db->insertID();
    }
}
