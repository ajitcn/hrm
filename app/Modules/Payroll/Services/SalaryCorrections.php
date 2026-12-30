<?php

declare(strict_types=1);

namespace App\Modules\Payroll\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeSalaryModel;
use App\Modules\Employees\Services\EmployeeSalary;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\EmployeePayrollProfileModel;
use App\Modules\Payroll\Models\EmployeePayslipModel;
use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use App\Modules\Payroll\Models\SalaryCorrectionModel;
use App\Modules\Performance\Models\PerformanceReviewModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class SalaryCorrections
{
    private SalaryCorrectionModel $records;

    public function __construct(private BaseConnection $db)
    {
        $this->records = new SalaryCorrectionModel($db);
    }

    public function restriction(array $employee, array $profile): string
    {
        if (! $this->records->ready()) {
            return 'Run the salary corrections migration to enable editing.';
        }
        $month = $profile['effective_month'];
        if ((new EmployeeSalaryModel($this->db))->latestMonth($employee) !== $month) {
            return 'Only the latest salary can be corrected. Check Salary structure history.';
        }
        if ($month <= max((new EmployeePayslipModel($this->db))->lastFiledMonth($employee) ?? '',
            (new PayrollFinalEmployeeModel($this->db))->lastLockedMonth($employee) ?? '')) {
            return 'This salary is protected by a payslip or payroll lock. Add a structure for a later open month.';
        }
        if ((new PerformanceReviewModel($this->db))->protectsSalary($employee, (int) $profile['salary_id'])) {
            return 'This salary is linked to a pending or approved performance review. Add a later structure for a new salary.';
        }
        return '';
    }

    public function save(array $employee, int $actor, array $input): void
    {
        $reason = is_string($input['reason'] ?? null) ? trim($input['reason']) : '';
        if ($reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Enter a reason of up to 200 characters.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($employee, $actor, $input, $reason, $admin): void {
            // Match payroll lock order and recheck authority after any concurrent branch transfer.
            $orgs = new OrganizationReadModel($this->db);
            $orgs->lock($employee);
            $org = $orgs->activeCompany((int) $employee['company_id'], (int) $employee['tenant_id']);
            $person = (new EmployeeModel($this->db))->lockAtExpectedBranch($employee, (int) $employee['id'], true);
            if (! $org || EmployeePayrollProfiles::readOnlyReason($person) !== ''
                || array_diff(['employees', 'payroll_inputs'], AdminAccess::permissionsForBranch(
                    AdminAccess::organizationAccess($actor, $org), (int) $person['branch_id'],
                ))) {
                throw new DomainException('You cannot edit this salary.');
            }
            $salary = EmployeeSalary::details($org['currency'], $input);
            $existing = (new EmployeeSalaryModel($this->db))->findForMonth(
                $person + ['employee_id' => $person['id']], $salary['effective_month'],
            );
            $profile = $existing ? (new EmployeePayrollProfileModel($this->db))->forSalary($person, (int) $existing['id']) : null;
            if (! $profile || (string) $profile['id'] !== ($input['correction_profile'] ?? null)
                || $existing['currency'] !== $salary['currency'] || $profile['effective_month'] !== $salary['effective_month']) {
                throw new DomainException('Reopen the salary structure for this employee.');
            }
            if ($message = $this->restriction($person, $profile)) {
                throw new DomainException($message);
            }
            $id = (int) $profile['id'];
            $revision = $this->records->revision($person, $id);
            if ((string) $revision !== ($input['salary_revision'] ?? null)) {
                throw new DomainException('Salary already changed. Refresh before editing.');
            }
            $before = [
                'monthly_minor' => (int) $existing['monthly_minor'],
                'components' => json_decode($profile['components'], true, flags: JSON_THROW_ON_ERROR),
                'annual_ctc_minor' => isset($profile['annual_ctc_minor']) ? (int) $profile['annual_ctc_minor'] : null,
            ];
            $after = [
                'monthly_minor' => $salary['monthly_minor'],
                'components' => EmployeePayrollProfiles::fixedComponents($input, $salary['monthly_minor']),
                'annual_ctc_minor' => ($input['annual_ctc'] ?? '') === '' ? null : EmployeePayrollProfiles::minor($input['annual_ctc']),
            ];
            if ($before == $after) {
                throw new DomainException('Change at least one salary amount.');
            }
            $this->records->apply($person, $profile, $after, [
                'revision' => $revision + 1, 'actor_id' => $actor, 'created_at' => Administration::now(),
                'reason' => $reason, 'changes' => json_encode(compact('before', 'after'), JSON_THROW_ON_ERROR),
            ]);
            $admin->record($actor, 'employee_payroll_profile.corrected', $id, $person, ['revision' => $revision], [
                'revision' => $revision + 1, 'employee_id' => $person['id'], 'effective_month' => $salary['effective_month'],
                'self_edit' => (int) $person['user_id'] === $actor,
            ]);
        });
    }
}
