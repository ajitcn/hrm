<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;

final class SalaryCorrectionModel extends OrganizationScopedModel
{
    protected $table = 'hr_salary_corrections';

    public function ready(): bool
    {
        return $this->db->tableExists($this->table);
    }

    public function revision(array $employee, int $profileId): int
    {
        $row = $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'profile_id' => $profileId])
            ->selectMax('revision')->get()->getRowArray();
        return (int) ($row['revision'] ?? 0);
    }

    public function apply(array $employee, array $profile, array $values, array $record): void
    {
        $scope = [
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'], 'employee_id' => $employee['id'],
        ];
        $this->db->table($this->table)->insert($scope + ['profile_id' => $profile['id']] + $record);
        $this->db->table('hr_employee_salary_details')->where($scope + ['id' => $profile['salary_id']])
            ->update(['monthly_minor' => $values['monthly_minor']]);
        $this->db->table('hr_employee_payroll_profiles')->where($scope + ['id' => $profile['id'], 'salary_id' => $profile['salary_id']])
            ->update(['components' => json_encode($values['components'], JSON_THROW_ON_ERROR), 'annual_ctc_minor' => $values['annual_ctc_minor']]);
    }
}
