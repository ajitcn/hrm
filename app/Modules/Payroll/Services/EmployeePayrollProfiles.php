<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeSalaryModel;
use App\Modules\Employees\Services\EmployeeSalary;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\EmployeePayrollProfileModel;
use App\Modules\Payroll\Models\EmployeePayslipModel;
use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class EmployeePayrollProfiles
{
    public const APPLICABILITY = ['pf' => 'Provident fund', 'esi' => 'Employees’ State Insurance', 'pt' => 'Professional tax'];
    public const COMPONENTS = ['basic' => 'Basic pay', 'housing' => 'Housing allowance', 'other' => 'Other fixed earnings'];

    public function __construct(private BaseConnection $db)
    {
    }

    public static function readOnlyReason(array $employee): string
    {
        if (! $employee['active']) {
            return 'Salary history is read-only because this employee is inactive.';
        }
        return '';
    }

    public function save(array $employee, int $actor, string $currency, array $input): void
    {
        $reason = $input['reason'] ?? '';
        if (! is_string($reason) || trim($reason) === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Enter a reason for this payroll profile.');
        }
        $salary = EmployeeSalary::details($currency, $input);
        $components = self::fixedComponents($input, $salary['monthly_minor']);
        $ctc = $input['annual_ctc'] ?? '';
        $ctc = $ctc === '' ? null : self::minor($ctc);
        $applicability = [];
        foreach (self::APPLICABILITY as $key => $label) {
            $value = $input[$key] ?? '';
            if (! in_array($value, ['', 'yes', 'no'], true)) {
                throw new DomainException('Select a valid statutory applicability value.');
            }
            $applicability[$key] = $value;
        }

        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $actor, $employee, $salary, $components, $ctc, $applicability, $reason): void {
            $organizations = new OrganizationReadModel($this->db);
            $organizations->lock($employee);
            $org = $organizations->activeCompany((int) $employee['company_id'], (int) $employee['tenant_id']);
            $employees = new EmployeeModel($this->db);
            $current = $employees->lockAtExpectedBranch($employee, (int) $employee['id'], true);
            if (! $org || $org['currency'] !== $salary['currency']
                || array_diff(['employees', 'payroll_inputs'], AdminAccess::permissionsForBranch(
                    AdminAccess::organizationAccess($actor, $org), (int) $current['branch_id'],
                ))) {
                throw new DomainException('You cannot manage salary structures for this employee.');
            }
            $model = new EmployeePayrollProfileModel($this->db);
            $latest = $model->latest($current);
            if (($latest['effective_month'] ?? '') >= $salary['effective_month']) {
                throw new DomainException('Choose an effective month after the latest payroll profile.');
            }
            $filedMonth = (new EmployeePayslipModel($this->db))->lastFiledMonth($current);
            if ($filedMonth !== null && $salary['effective_month'] <= $filedMonth) {
                throw new DomainException('Choose an effective month after the most recent payslip under review or published.');
            }
            $lastLocked = (new PayrollFinalEmployeeModel($this->db))->lastLockedMonth($current);
            if ($lastLocked !== null && $salary['effective_month'] <= $lastLocked) {
                throw new DomainException('Choose an effective month after the employee’s latest final payroll lock.');
            }

            $context = $current + ['employee_id' => $current['id']];
            $salaries = new EmployeeSalaryModel($this->db);
            $existing = $salaries->findForMonth($context, $salary['effective_month']);
            if ($existing === null) {
                (new EmployeeSalary($this->db))->insertVersion($admin, $actor, $context, $salary);
                $existing = $salaries->findForMonth($context, $salary['effective_month']);
            }
            if ((int) $existing['monthly_minor'] !== $salary['monthly_minor'] || $existing['currency'] !== $salary['currency']) {
                throw new DomainException('Use the recorded salary and currency for this month.');
            }
            $id = $model->add($current, [
                'salary_id' => $existing['id'], 'effective_month' => $salary['effective_month'],
                'components' => json_encode($components, JSON_THROW_ON_ERROR),
                'annual_ctc_minor' => $ctc, 'applicability' => json_encode($applicability, JSON_THROW_ON_ERROR),
                'created_at' => Administration::now(),
            ]);
            $admin->record($actor, 'employee_payroll_profile.recorded', $id, $current, null,
                ['effective_month' => $salary['effective_month'], 'reason' => trim($reason),
                    'employee_id' => (int) $current['id'], 'self_edit' => (int) $current['user_id'] === $actor]);
        });
    }

    public static function fixedComponents(array $input, int $total): array
    {
        $components = [];
        foreach (array_keys(self::COMPONENTS) as $key) {
            $components[$key] = self::minor($input[$key] ?? '');
        }
        if (array_sum($components) !== $total) {
            throw new DomainException('The fixed components must add up to the fixed monthly salary.');
        }
        return $components;
    }

    public static function minor(mixed $amount): int
    {
        if (! is_string($amount) || ! preg_match('/\A(\d{1,10})(?:\.(\d{1,2}))?\z/', $amount, $parts)) {
            throw new DomainException('Enter amounts with up to two decimal places.');
        }
        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }
}
