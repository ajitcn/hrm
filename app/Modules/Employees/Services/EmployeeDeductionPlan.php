<?php

namespace App\Modules\Employees\Services;

use App\Modules\Employees\Models\EmployeeDeductionPlanModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeSalaryModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmployeeDeductionPlan
{
    private EmployeeDeductionPlanModel $plans;

    public function __construct(private BaseConnection $db)
    {
        $this->plans = new EmployeeDeductionPlanModel($db);
    }

    public function create(Administration $admin, int $actor, array $context, array $company, array $input): void
    {
        $month = $input['first_month'] ?? '';
        $months = filter_var($input['months'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 120]]);
        $percentage = $input['percentage'] ?? '';
        $label = is_string($input['label'] ?? null) ? trim($input['label']) : '';
        $status = $input['plan_status'] ?? 'draft';
        $currentMonth = new DateTimeImmutable('now', new DateTimeZone($company['timezone']));
        if (! is_string($month) || ! preg_match('/\A[2-9]\d{3}-(?:0[1-9]|1[0-2])\z/', $month)
            || $month < $currentMonth->format('Y-m') || $months === false) {
            throw new DomainException('Choose the current or a future month and a duration from 1 to 120 months.');
        }
        if (! in_array($company['currency'], ['INR', 'BDT'], true)) {
            throw new DomainException('Deduction drafts currently support INR and BDT.');
        }
        if (! is_string($percentage) || ! preg_match('/\A(\d{1,3})(?:\.(\d{1,2}))?\z/', $percentage, $parts)
            || $label === '' || mb_strlen($label) > 120) {
            throw new DomainException('Enter a reason and a percentage with up to two decimal places.');
        }
        $basisPoints = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($basisPoints < 1 || $basisPoints > 10000) {
            throw new DomainException('Enter a percentage between 0.01 and 100.');
        }
        if (! in_array($status, ['draft', 'approved'], true)) {
            throw new DomainException('Select Draft or Approved for this deduction plan.');
        }
        if ($status === 'approved' && ! $this->plans->lifecycleAvailable()) {
            throw new DomainException('Apply the deduction plan status migration before saving an approved plan.');
        }
        $scope = array_intersect_key($context, array_flip(['tenant_id', 'company_id', 'employee_id']));
        $key = $scope + ['label' => $label, 'first_month' => $month . '-01'];
        $previewVersion = $input['salary_preview_version'] ?? '';
        $currency = $company['currency'];
        $admin->write(function () use ($admin, $actor, $key, $context, $months, $basisPoints, $currency, $previewVersion, $status): void {
            // Match payroll capture's lock order before reading the salary or writing a plan.
            (new OrganizationReadModel($this->db))->lock($context);
            $employees = new EmployeeModel($this->db);
            $employeeId = (int) $context['employee_id'];
            $employee = $employees->lockAtExpectedBranch($context, $employeeId, true);
            if ($status === 'approved' && (int) $employee['user_id'] === $actor) {
                throw new DomainException('A different payroll administrator must set your deduction plan to Approved.');
            }
            $existing = $this->plans->findByReference($context, $key['label'], $key['first_month']);
            if ($existing !== null) {
                if ($existing['cancelled_at'] === null && (int) $existing['months'] === $months
                    && $existing['percentage_basis_points'] !== null
                    && (int) $existing['percentage_basis_points'] === $basisPoints
                    && $existing['currency'] === $currency && empty($existing['closed_at'])
                    && (! empty($existing['approved_at'])) === ($status === 'approved')) {
                    return;
                }
                throw new DomainException('This deduction reference already exists for the selected start month. Use a distinct reference for a new draft.');
            }
            $salary = (new EmployeeSalaryModel($this->db))->effectiveForEmployee($context, $key['first_month'], $currency);
            if ($salary === null) {
                throw new DomainException('Record a monthly salary effective on or before the first payroll month.');
            }
            if ($previewVersion !== '' && $previewVersion !== (string) $salary['id']) {
                throw new DomainException('The salary used for the preview has changed. Reopen the draft and review the new estimate.');
            }

            $salaryMinor = (int) $salary['monthly_minor'];
            // Round each monthly estimate to the nearest minor unit before summing the months.
            $monthlyMinor = intdiv($salaryMinor * $basisPoints + 5000, 10000);
            $values = $key + [
                'months' => $months,
                'amount_minor' => $monthlyMinor,
                'percentage_basis_points' => $basisPoints,
                'salary_basis_minor' => $salaryMinor,
                'currency' => $currency,
                'created_at' => Administration::now(),
            ];
            if ($status === 'approved') {
                $values += $this->approvalFields($values);
            }
            $id = (int) $this->plans->insert($values);
            // The shared audit feed omits monetary amounts and free-text deduction details.
            $admin->record($actor, 'employee_deduction.created', $id, $context, null,
                ['employee_id' => $context['employee_id'], 'first_month' => $key['first_month'], 'months' => $months, 'status' => $status]);
        });
    }

    public function changeStatus(Administration $admin, int $actor, array $context, array $company, ?int $id, string $status): void
    {
        if ($id === null || ! in_array($status, ['approved', 'closed'], true)) {
            throw new DomainException('Select a valid deduction plan and action.');
        }
        if (! $this->plans->lifecycleAvailable()) {
            throw new DomainException('Apply the deduction plan status migration before changing a plan.');
        }
        $admin->write(function () use ($admin, $actor, $context, $company, $id, $status): void {
            (new OrganizationReadModel($this->db))->lock($context);
            $employees = new EmployeeModel($this->db);
            $employeeId = (int) $context['employee_id'];
            $employee = $employees->lockAtExpectedBranch($context, $employeeId);
            $plan = $this->plans->findForEmployee($context, $id);
            if ($plan === null || $plan['cancelled_at'] !== null || (int) $employee['user_id'] === $actor) {
                throw new DomainException('Select an available deduction plan for another employee.');
            }
            if ($status === 'approved') {
                if ($plan['closed_at'] !== null) {
                    throw new DomainException('The deduction plan is already closed.');
                }
                if ($plan['approved_at'] !== null) {
                    return;
                }
                $changes = $this->approvalFields($plan);
                $previous = 'draft';
            } else {
                if ($plan['closed_at'] !== null) {
                    return;
                }
                $month = new DateTimeImmutable('now', new DateTimeZone($company['timezone']));
                if ($plan['approved_at'] === null || $plan['final_month'] === null || $plan['final_month'] >= $month->format('Y-m-01')) {
                    throw new DomainException('Review and close an approved plan after its final payroll month ends.');
                }
                $changes = ['closed_at' => Administration::now()];
                $previous = 'approved';
            }

            $this->plans->updateLifecycle($context, $id, $changes);
            $scope = ['branch_id' => $employee['branch_id']] + $context;
            $admin->record($actor, "employee_deduction.$status", $id, $scope, ['status' => $previous],
                ['employee_id' => $employeeId, 'status' => $status]);
        });
    }

    private function approvalFields(array $plan): array
    {
        $first = new DateTimeImmutable($plan['first_month']);
        $final = $first->modify('+' . ((int) $plan['months'] - 1) . ' months');
        if ((int) $final->format('Y') > 9999 || (int) $plan['amount_minor'] <= 0) {
            throw new DomainException('Approve a plan with a valid end month and a positive monthly amount.');
        }
        return ['approved_at' => Administration::now(), 'final_month' => $final->format('Y-m-01')];
    }

    public function cancel(Administration $admin, int $actor, array $context, ?int $id, string $reason): void
    {
        if ($id === null || $reason === '' || mb_strlen($reason) > 120) {
            throw new DomainException('Select a deduction and enter a cancellation reason up to 120 characters.');
        }
        $admin->write(function () use ($admin, $actor, $context, $id, $reason): void {
            // Serialize cancellation with other deduction plan changes.
            (new OrganizationReadModel($this->db))->lock($context);
            (new EmployeeModel($this->db))->lockAtExpectedBranch($context, (int) $context['employee_id']);
            $before = $this->plans->findForEmployee($context, $id);
            if ($before === null) {
                throw new DomainException('Select a deduction belonging to this employee.');
            }
            if (! empty($before['closed_at'])) {
                throw new DomainException('The deduction plan is already closed.');
            }
            $changes = ['cancelled_at' => Administration::now()];
            if ($this->plans->cancelForEmployee($context, $id, $changes['cancelled_at'], $reason)) {
                $admin->record($actor, 'employee_deduction.cancelled', $id, $context, null,
                    ['employee_id' => $context['employee_id']] + $changes);
            }
        });
    }
}
