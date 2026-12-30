<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;

final class EmployeeOnboardingSalaryModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_onboarding_salary';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'onboarding_id', 'effective_month', 'monthly_minor', 'currency', 'starting_profile',
    ];

    public function listForOrganization(array $scope): array
    {
        return $this->inOrganization($scope)->get()->getResultArray();
    }

    public function findForDraft(array $scope, int $draftId, bool $forTransfer = false): ?array
    {
        $query = $this->inOrganization($scope)->where('onboarding_id', $draftId);
        return ($forTransfer && $this->db->DBDriver === 'MySQLi'
            ? $this->db->query($query->getCompiledSelect() . ' FOR UPDATE')
            : $query->get())->getRowArray();
    }

    public function updateForDraft(array $scope, int $draftId, array $salary): void
    {
        $this->inOrganization($scope)->where('onboarding_id', $draftId)->update($salary);
    }

    public function removeForDraft(array $scope, int $draftId): void
    {
        $this->inOrganization($scope)->where('onboarding_id', $draftId)->delete();
    }
}
