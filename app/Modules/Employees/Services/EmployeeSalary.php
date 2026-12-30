<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeSalaryModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;
use App\Modules\Payroll\Services\StartingPayroll;

final class EmployeeSalary
{
    public function __construct(private BaseConnection $db)
    {
    }

    public static function details(string $currency, array $input): array
    {
        $month = $input['salary_month'] ?? '';
        $amount = $input['monthly_salary'] ?? '';
        if (! is_string($month) || ! preg_match('/\A[2-9]\d{3}-(?:0[1-9]|1[0-2])\z/', $month)
            || ! is_string($amount) || ! preg_match('/\A(\d{1,8})(?:\.(\d{1,2}))?\z/', $amount, $parts)) {
            throw new DomainException('Enter an effective month and a monthly salary with up to two decimal places.');
        }
        $minor = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($minor === 0 || ! in_array($currency, ['INR', 'BDT'], true)) {
            throw new DomainException('Enter a positive monthly salary in INR or BDT.');
        }

        return ['effective_month' => $month . '-01', 'monthly_minor' => $minor, 'currency' => $currency];
    }

    public function record(Administration $admin, int $actor, array $context, string $currency, array $input): void
    {
        $salary = self::details($currency, $input);
        $admin->write(function () use ($admin, $actor, $context, $salary): void {
            $employeeId = (int) $context['employee_id'];
            $employees = new EmployeeModel($this->db);
            $employees->lockAtExpectedBranch($context, $employeeId, true);

            $existing = (new EmployeeSalaryModel($this->db))->findForMonth($context, $salary['effective_month']);
            if ($existing !== null) {
                if ((int) $existing['monthly_minor'] === $salary['monthly_minor'] && $existing['currency'] === $salary['currency']) {
                    return;
                }
                throw new DomainException('A salary is already recorded for this effective month. Choose a different effective month.');
            }

            $this->insertVersion($admin, $actor, $context, $salary);
        });
    }

    /** The caller owns the transaction and has either inserted or locked the employee. */
    public function insertVersion(Administration $admin, int $actor, array $context, array $salary): void
    {
        $lastLocked = (new PayrollFinalEmployeeModel($this->db))->lastLockedMonth(['id' => $context['employee_id']] + $context);
        if ($lastLocked !== null && $salary['effective_month'] <= $lastLocked) {
            throw new DomainException('Choose a salary effective month after the employee’s latest final payroll lock.');
        }
        $profile = $salary['starting_profile'] ?? null;
        unset($salary['starting_profile']);
        $id = (int) (new EmployeeSalaryModel($this->db))->insert([
            'tenant_id' => $context['tenant_id'],
            'company_id' => $context['company_id'],
            'employee_id' => $context['employee_id'],
            'created_at' => Administration::now(),
        ] + $salary);

        if ($profile !== null) {
            (new StartingPayroll($this->db))->attach($admin, $actor, $context, $id, $salary, $profile);
        }

        // Shared audit entries record the change without disclosing compensation.
        $admin->record($actor, 'employee_salary.recorded', $id, $context, null, [
            'employee_id' => $context['employee_id'],
            'effective_month' => $salary['effective_month'],
        ]);
    }
}
