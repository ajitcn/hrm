<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;

final class EmployeeSalaryModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_salary_details';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'effective_month', 'monthly_minor', 'currency', 'created_at',
    ];

    public function listForOrganization(array $scope, string $currency, ?int $employeeId = null): array
    {
        $query = $this->inOrganization($scope)->where('currency', $currency);
        if ($employeeId !== null) {
            $query->where('employee_id', $employeeId);
        }
        return $query
            ->orderBy('effective_month', 'DESC')
            ->get()->getResultArray();
    }

    public function effectiveForEmployee(array $scope, string $month, string $currency): ?array
    {
        return $this->inOrganization($scope)
            ->where(['employee_id' => $scope['employee_id'], 'currency' => $currency, 'effective_month <=' => $month])
            ->orderBy('effective_month', 'DESC')
            ->get(1)->getRowArray();
    }

    public function historyForEmployee(array $employee): array
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id'])
            ->orderBy('effective_month')->get()->getResultArray();
    }

    public function findForMonth(array $scope, string $month): ?array
    {
        return $this->inOrganization($scope)
            ->where(['employee_id' => $scope['employee_id'], 'effective_month' => $month])
            ->get()->getRowArray();
    }

    public function latestMonth(array $employee): ?string
    {
        return $this->inOrganization($employee)->select('effective_month')->where('employee_id', $employee['id'])
            ->orderBy('effective_month', 'DESC')->get(1)->getRowArray()['effective_month'] ?? null;
    }
}
