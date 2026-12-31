<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;

final class EmployeeNumberModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_numbers';
    protected $allowedFields = ['tenant_id', 'company_id', 'number', 'employee_id', 'onboarding_id'];

    public function reportingRoster(array $scope, ?array $branches, bool $draft): array
    {
        $table = $draft ? 'hr_employee_onboarding' : 'hr_employees';
        $owner = $draft ? 'onboarding_id' : 'employee_id';
        $query = $this->inOrganization($scope)
            ->select('hr_employee_numbers.number, e.id, e.name, e.branch_id, e.manager_id')
            ->join("$table e", "e.id = hr_employee_numbers.$owner AND e.company_id = hr_employee_numbers.company_id"
                . ' AND e.tenant_id = hr_employee_numbers.tenant_id')
            ->join('hr_branches b', 'b.id = e.branch_id AND b.company_id = e.company_id AND b.tenant_id = e.tenant_id')
            ->where('b.archived_at', null)
            ->where($draft ? ['e.employee_id' => null] : ['e.active' => 1]);
        return $this->inBranches($query, $branches, 'e.branch_id')->get()->getResultArray();
    }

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
        // MySQL's configured case-insensitive index handles mixed-case imports. Match it in SQLite.
        $column = $this->db->DBDriver === 'SQLite3' ? 'UPPER(number)' : 'number';
        $query = $this->inOrganization($scope)->select('id')->where($column, strtoupper($number))->limit(1);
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
