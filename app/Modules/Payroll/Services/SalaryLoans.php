<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\LoanInstallmentModel;
use App\Modules\Payroll\Models\LoanCorrectionModel;
use App\Modules\Payroll\Models\SalaryLoanModel;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class SalaryLoans
{
    public const MAX_INSTALLMENTS = 120;

    private Administration $admin;
    private SalaryLoanModel $loans;
    private LoanInstallmentModel $installments;

    public function __construct(private BaseConnection $db)
    {
        $this->admin = new Administration($db);
        $this->loans = new SalaryLoanModel($db);
        $this->installments = new LoanInstallmentModel($db);
    }

    public function record(array $scope, array $company, int $actor, array $form): int
    {
        $employee = WorkInput::id($form['employee_id'] ?? null, 'Select an employee.');
        $reference = strtoupper(WorkInput::text($form['reference'] ?? null, 3, 60, 'Enter the approved loan agreement reference.'));
        if (str_starts_with($reference, 'HRM-RESCHEDULE-') || preg_match('~\A[A-Z0-9][A-Z0-9._/-]*\z~', $reference) !== 1) {
            throw new DomainException('Use letters, numbers, dots, slashes, underscores or hyphens in the agreement reference.');
        }
        $reason = WorkInput::text($form['reason'] ?? null, 3, 160, 'Enter a note on the approved loan terms.');
        $principal = self::minor($form['principal'] ?? null);
        $recoverable = self::minor($form['recoverable'] ?? null);
        $regular = self::minor($form['regular'] ?? null);
        $date = $form['disbursed_on'] ?? '';
        $zone = new DateTimeZone($company['timezone']);
        $month = PayrollPreparation::month($form['starts_month'] ?? null, $zone);
        $count = intdiv($recoverable + $regular - 1, $regular);
        if (! is_string($date) || ! AttendanceDates::validDate($date) || $date < '1000-01-01'
            || $date > (new DateTimeImmutable('now', $zone))->format('Y-m-d') || $month === null
            || $month->format('Y-m') < substr($date, 0, 7) || $recoverable < $principal || $regular > $recoverable
            || $count > self::MAX_INSTALLMENTS || (int) $month->modify('+' . ($count - 1) . ' months')->format('Y') > 9999
            || ! in_array($company['currency'], ['INR', 'BDT'], true)) {
            throw new DomainException('Use an already disbursed loan, a first recovery month on or after disbursement, and approved positive terms of up to 120 installments.');
        }
        return $this->admin->write(function () use ($scope, $company, $actor, $employee, $reference, $reason, $date, $month, $principal, $recoverable, $regular): int {
            $subject = $this->lock($scope, $employee, $actor);
            if (! $subject['active']) {
                throw new DomainException('Record new loans for active employees.');
            }
            $fields = [
                'currency' => $company['currency'], 'disbursed_on' => $date, 'principal_minor' => $principal, 'recoverable_minor' => $recoverable,
                'regular_minor' => $regular, 'starts_month' => $month->format('Y-m-d'), 'reason' => $reason,
            ];
            $existing = $this->loans->reference($scope, $employee, $reference);
            if ($existing !== null) {
                if ((int) $existing['recorded_by'] === $actor && array_intersect_key($existing, $fields) == $fields) {
                    return (int) $existing['id'];
                }
                throw new DomainException('This employee already has a loan using that agreement reference.');
            }
            $loan = $this->loans->append($scope + $fields + [
                'employee_id' => $employee, 'branch_id' => $subject['branch_id'], 'reference' => $reference,
                'recorded_by' => $actor, 'recorded_at' => Administration::now(),
            ]);
            $plan = self::plan($scope, $loan, $month, $recoverable, $regular);
            $this->installments->append($plan);
            $this->admin->record($actor, 'salary_loan.recorded', $loan, $scope + ['branch_id' => $subject['branch_id']], null,
                ['installments' => count($plan), 'first_month' => $fields['starts_month']]);
            return $loan;
        });
    }

    public function draft(array $scope, int $loanId, int $installment, int $actor, mixed $month): int
    {
        return $this->admin->write(function () use ($scope, $loanId, $installment, $actor, $month): int {
            (new OrganizationReadModel($this->db))->lock($scope);
            $loan = $this->loans->record($scope, $loanId) ?? throw new DomainException('Salary loan unavailable.');
            $this->lock($scope, (int) $loan['employee_id'], $actor);
            if ((new LoanCorrectionModel($this->db))->active($scope, $loanId) !== null) {
                throw new DomainException('An active loan correction prevents new recovery drafts on this schedule.');
            }
            $line = $this->installments->installment($loan, $installment) ?? throw new DomainException('Installment unavailable.');
            if ($line['payroll_input_id'] !== null) {
                return (int) $line['payroll_input_id'];
            }
            if (! is_string($month) || $month < substr($line['due_month'], 0, 7)) {
                throw new DomainException('Choose the scheduled month or a later open payroll month.');
            }
            $company = (new OrganizationReadModel($this->db))->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
            if ($company === null || $company['currency'] !== $loan['currency']) {
                throw new DomainException('The loan currency differs from current payroll currency.');
            }
            $id = (new PayrollInputs($this->db))->create($scope, $actor, [
                'employee_id' => $loan['employee_id'], 'month' => $month, 'category' => 'loan_recovery',
                'amount' => EmployeePayrollProfilePresenter::decimal((int) $line['amount_minor']),
                'input_reason' => 'Approved salary loan installment due ' . substr($line['due_month'], 0, 7),
                'reference' => "HRM-LOAN-$installment", 'request_key' => bin2hex(random_bytes(16)),
            ], source: 'loan');
            if (! $this->installments->link($loan, $installment, $id)) {
                throw new DomainException('The installment already has a payroll input. Reload the agreement.');
            }
            return $id;
        });
    }

    public function draftMonth(array $scope, array $company, int $actor, mixed $month): int
    {
        $period = PayrollPreparation::month($month, new DateTimeZone($company['timezone']));
        if ($period === null) {
            throw new DomainException('Choose an open payroll month.');
        }
        return $this->admin->write(function () use ($scope, $actor, $period): int {
            (new OrganizationReadModel($this->db))->lock($scope);
            $due = $this->installments->dueForPayroll($scope, $period->format('Y-m-d'), $actor);
            foreach ($due as $row) {
                $this->draft($scope, (int) $row['loan_id'], (int) $row['id'], $actor, $period->format('Y-m'));
            }
            return count($due);
        });
    }

    private function lock(array $scope, int $employee, int $actor): array
    {
        (new OrganizationReadModel($this->db))->lock($scope);
        $employees = new EmployeeModel($this->db);
        $employees->lockForChange($scope, $employee);
        $subject = $employees->requireInOrganization($scope, $employee);
        if ((int) $subject['user_id'] === $actor) {
            throw new DomainException('A different payroll administrator must manage the loan.');
        }
        return $subject;
    }

    public static function plan(array $scope, int $loan, DateTimeImmutable $month, int $balance, int $regular): array
    {
        $plan = [];
        while ($balance > 0) {
            $amount = min($balance, $regular);
            $plan[] = $scope + ['loan_id' => $loan, 'due_month' => $month->format('Y-m-d'), 'amount_minor' => $amount];
            $balance -= $amount;
            $month = $month->modify('+1 month');
        }
        return $plan;
    }

    public static function minor(mixed $value): int
    {
        if (! is_string($value) || preg_match('/\A(\d{1,8})(?:\.(\d{1,2}))?\z/', $value, $parts) !== 1) {
            throw new DomainException('Enter positive loan amounts with up to two decimal places.');
        }
        $amount = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($amount === 0) {
            throw new DomainException('Enter positive loan amounts.');
        }
        return $amount;
    }
}
