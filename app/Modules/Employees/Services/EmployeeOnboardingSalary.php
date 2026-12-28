<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\EmployeeOnboardingSalaryModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;

/** Stores payroll inputs separately from the personal profile and invitation. */
final class EmployeeOnboardingSalary
{
    private EmployeeOnboardingSalaryModel $drafts;

    public function __construct(private BaseConnection $db)
    {
        $this->drafts = new EmployeeOnboardingSalaryModel($db);
    }

    /** The caller has inserted or updated the pending onboarding row in this transaction. */
    public function save(Administration $admin, int $actor, array $scope, int $draftId, array $salary): void
    {
        $existing = $this->drafts->findForDraft($scope, $draftId);
        if ($existing === null) {
            $this->drafts->insert([
                'tenant_id' => $scope['tenant_id'],
                'company_id' => $scope['company_id'],
                'onboarding_id' => $draftId,
            ] + $salary);
        } else {
            if ($existing['effective_month'] === $salary['effective_month']
                && (int) $existing['monthly_minor'] === $salary['monthly_minor']
                && $existing['currency'] === $salary['currency']) {
                return;
            }
            $this->drafts->updateForDraft($scope, $draftId, $salary);
        }

        $before = $existing === null ? null : ['effective_month' => $existing['effective_month']];
        $admin->record($actor, 'employee_onboarding.salary_saved', $draftId, $scope, $before, [
            'effective_month' => $salary['effective_month'],
        ]);
    }

    /** Transfer the existing input as part of invitation acceptance. */
    public function transfer(Administration $admin, int $actor, array $scope, int $draftId, int $employeeId): void
    {
        $staged = $this->drafts->findForDraft($scope, $draftId, forTransfer: true);
        if ($staged === null) {
            return;
        }
        $salary = array_intersect_key($staged, array_flip(['effective_month', 'monthly_minor', 'currency']));
        (new EmployeeSalary($this->db))->insertVersion($admin, $actor, $scope + ['employee_id' => $employeeId], $salary);
        $this->drafts->removeForDraft($scope, $draftId);
    }
}
