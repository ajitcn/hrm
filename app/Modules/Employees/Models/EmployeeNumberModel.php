<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;

final class EmployeeNumberModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_numbers';
    protected $allowedFields = ['tenant_id', 'company_id', 'number', 'employee_id', 'onboarding_id'];

    public function forOrganization(array $scope, ?array $employeeIds = null, ?array $draftIds = null): array
    {
        $query = $this->inOrganization($scope)->select('employee_id, onboarding_id, number');
        if ($employeeIds !== null && $draftIds !== null) {
            $query->groupStart()->whereIn('employee_id', $employeeIds ?: [0])->orWhereIn('onboarding_id', $draftIds ?: [0])->groupEnd();
        }
        return $query->get()->getResultArray();
    }

    public function prefixForOrganization(array $scope): string
    {
        return $this->numberingSettings($scope)['employee_number_prefix'];
    }

    public function assignedTo(array $owner): ?array
    {
        return $this->inOrganization($owner)->where($owner)->get()->getRowArray();
    }

    public function taken(array $scope, string $number): bool
    {
        $query = $this->inOrganization($scope)->select('id')->where('number', $number)->limit(1);
        $result = $this->db->DBDriver === 'MySQLi' ? $this->db->query($query->getCompiledSelect() . ' FOR UPDATE') : $query->get();
        return $result->getRowArray() !== null;
    }

    public function nextAvailable(array $scope, string $prefix): string
    {
        $companyScope = ['id' => $scope['company_id'], 'tenant_id' => $scope['tenant_id']];
        $sequence = (int) $this->numberingSettings($scope)['employee_number_sequence'];
        do {
            $number = $prefix . ++$sequence;
        } while ($this->taken($scope, $number));
        $this->db->table('hr_companies')->where($companyScope)->update(['employee_number_sequence' => $sequence]);
        return $number;
    }

    public function change(array $owner, string $number): void
    {
        $this->inOrganization($owner)->where($owner)->update(['number' => $number]);
    }

    public function transfer(array $scope, int $draftId, int $employeeId): void
    {
        $this->inOrganization($scope)->where(['onboarding_id' => $draftId, 'employee_id' => null])
            ->update(['onboarding_id' => null, 'employee_id' => $employeeId]);
    }

    private function numberingSettings(array $scope): array
    {
        $query = $this->db->table('hr_companies')->select('employee_number_prefix, employee_number_sequence')
            ->where(['id' => $scope['company_id'], 'tenant_id' => $scope['tenant_id']])->limit(1);
        // The company lock serializes allocations. Read the current values even if activation already opened a read snapshot.
        $result = $this->db->DBDriver === 'MySQLi' ? $this->db->query($query->getCompiledSelect() . ' FOR UPDATE') : $query->get();
        return $result->getRowArray();
    }
}
