<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\EmployeeOnboardingSalaryModel;
use App\Modules\Employees\Models\EmployeeOnboardingModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;
use App\Modules\Payroll\Services\StartingPayroll;

/** Stores payroll inputs separately from the personal profile and invitation. */
final class EmployeeOnboardingSalary
{
    private EmployeeOnboardingSalaryModel $drafts;

    public function __construct(private BaseConnection $db)
    {
        $this->drafts = new EmployeeOnboardingSalaryModel($db);
    }

    public static function version(?array $salary): string
    {
        return $salary === null ? 'new' : hash('sha256', implode('|', [
            $salary['starting_profile'] ?? '', $salary['currency'], $salary['monthly_minor'], $salary['effective_month'],
        ]));
    }

    public function updatePending(Administration $admin, int $actor, array $scope, array $draft, array $input): void
    {
        $admin->write(function () use ($admin, $actor, $scope, $draft, $input): void {
            $organizations = new OrganizationReadModel($this->db);
            $organizations->lock($scope);
            $draftId = (int) $draft['id'];
            $current = (new EmployeeOnboardingModel($this->db))->lockPending($scope, $draftId);
            if ((int) $current['branch_id'] !== (int) $draft['branch_id']) {
                throw new DomainException('The employee changed branches. Refresh the page before saving.');
            }
            $company = $organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id'])
                ?? throw new DomainException('Select an active organization.');
            $saved = $this->drafts->findForDraft($scope, $draftId, forTransfer: true);
            if (($input['salary_version'] ?? null) !== self::version($saved)) {
                throw new DomainException('The starting salary changed. Refresh the employee record and try again.');
            }
            $context = $scope + ['branch_id' => $current['branch_id']];
            $salary = EmployeeSalary::details($company['currency'], $input);
            if ($company['country'] === 'IN' && $company['currency'] === 'INR' && StartingPayroll::requested($input)) {
                $salary = (new StartingPayroll($this->db))->prepare($context, $salary, $input);
            }
            $this->save($admin, $actor, $context, $draftId, $salary);
        });
    }

    /** The caller has inserted or locked the pending onboarding row in this transaction. */
    public function save(Administration $admin, int $actor, array $scope, int $draftId, array $salary): void
    {
        $existing = $this->drafts->findForDraft($scope, $draftId);
        if (isset($existing['starting_profile']) && ! isset($salary['starting_profile'])) {
            $salary['starting_profile'] = $existing['starting_profile'];
            StartingPayroll::validateTotal($salary);
        }
        if ($existing === null) {
            $this->drafts->insert([
                'tenant_id' => $scope['tenant_id'],
                'company_id' => $scope['company_id'],
                'onboarding_id' => $draftId,
            ] + $salary);
        } else {
            if (($existing['starting_profile'] ?? null) === ($salary['starting_profile'] ?? null)
                && $existing['effective_month'] === $salary['effective_month']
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
        $salary = array_intersect_key($staged, array_flip(['effective_month', 'monthly_minor', 'currency', 'starting_profile']));
        (new EmployeeSalary($this->db))->insertVersion($admin, $actor, $scope + ['employee_id' => $employeeId], $salary);
        $this->drafts->removeForDraft($scope, $draftId);
    }
}
