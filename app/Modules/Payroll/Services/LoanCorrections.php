<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\LoanCorrectionModel;
use App\Modules\Payroll\Models\LoanInstallmentModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Models\SalaryLoanModel;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class LoanCorrections
{
    public const ACTIONS = [
        'payoff' => 'Record confirmed early payoff',
        'write_off' => 'Write off outstanding balance',
        'reschedule' => 'Revise the remaining schedule',
    ];

    private Administration $admin;
    private LoanCorrectionModel $corrections;
    private LoanInstallmentModel $installments;
    private SalaryLoanModel $loans;

    public function __construct(private BaseConnection $db)
    {
        $this->admin = new Administration($db);
        $this->corrections = new LoanCorrectionModel($db);
        $this->installments = new LoanInstallmentModel($db);
        $this->loans = new SalaryLoanModel($db);
    }

    public function submit(array $scope, int $loanId, int $actor, array $form): int
    {
        $action = WorkInput::text($form['correction'] ?? null, 1, 16, 'Select a correction.');
        $reference = $this->reference($form);
        $note = WorkInput::text($form['reason'] ?? null, 3, 160, 'Enter a correction reason of 3 to 160 characters.');
        $key = $form['request_key'] ?? null;
        if (! isset(self::ACTIONS[$action]) || ! is_string($key) || preg_match('/\A[a-f0-9]{32}\z/', $key) !== 1) {
            throw new DomainException('Select a correction and reload the form if needed.');
        }
        return $this->admin->write(function () use ($scope, $loanId, $actor, $form, $action, $reference, $note, $key): int {
            [$company, $loan] = $this->lock($scope, $loanId, $actor);
            $zone = new DateTimeZone($company['timezone']);
            $date = $this->date($action, $form, $zone, $loan['disbursed_on']);
            $regular = $action === 'reschedule' ? SalaryLoans::minor($form['installment'] ?? null) : null;
            $confirmed = $action === 'payoff' ? SalaryLoans::minor($form['confirmed_amount'] ?? null) : null;
            $replay = $this->corrections->forRequest($scope, $loanId, $key);
            if ($replay !== null) {
                if ($replay['action'] !== $action || $replay['reference'] !== $reference || (int) $replay['prepared_by'] !== $actor
                    || $replay['reason'] !== $note || $replay['effective_on'] !== $date
                    || ($regular !== null && (int) $replay['installment_minor'] !== $regular)
                    || ($confirmed !== null && (int) $replay['outstanding_minor'] !== $confirmed)) {
                    throw new DomainException('This request key already belongs to a different correction.');
                }
                return (int) $replay['id'];
            }
            if ($this->corrections->active($scope, $loanId) !== null || $this->corrections->referenceExists($scope, $reference)) {
                throw new DomainException('Use a unique approval reference and resolve the current correction first.');
            }
            [$outstanding, $hash] = $this->evidence($loan);
            if (($confirmed !== null && $outstanding !== $confirmed) || ($regular !== null
                && ($regular > $outstanding || intdiv($outstanding + $regular - 1, $regular) > SalaryLoans::MAX_INSTALLMENTS))) {
                throw new DomainException('Use the exact payoff balance or a revised schedule of up to 120 installments.');
            }
            if ($regular !== null) {
                $this->validateSchedule($scope, $loan, new DateTimeImmutable($date, $zone), $outstanding, $regular);
            }
            $previous = $this->corrections->history($scope, $loanId)[0] ?? null;
            $id = $this->corrections->add($scope + [
                'loan_id' => $loanId, 'open_slot' => 1, 'version' => (int) ($previous['version'] ?? 0) + 1,
                'action' => $action, 'state' => 'pending', 'source_hash' => $hash, 'outstanding_minor' => $outstanding,
                'installment_minor' => $regular, 'effective_on' => $date, 'reference' => $reference, 'reason' => $note,
                'request_key' => $key, 'prepared_by' => $actor, 'prepared_at' => Administration::now(),
            ]);
            $this->audit($scope, $loan, $actor, $id, $note, null, 'pending');
            return $id;
        });
    }

    public function decide(array $scope, int $loanId, int $actor, array $form): void
    {
        $id = WorkInput::id($form['correction_id'] ?? null, 'Select the current correction.');
        $action = WorkInput::text($form['decision'] ?? null, 1, 16, 'Select a review decision.');
        $note = WorkInput::text($form['reason'] ?? null, 3, 160, 'Enter a review reason of 3 to 160 characters.');
        if (! in_array($action, ['approved', 'declined', 'withdrawn'], true)) {
            throw new DomainException('Select a review decision.');
        }
        $this->admin->write(function () use ($scope, $loanId, $actor, $id, $action, $note): void {
            [$company, $loan, $permissions] = $this->lock($scope, $loanId, $actor);
            $history = $this->corrections->history($scope, $loanId);
            $record = $history[0] ?? null;
            $owner = (int) ($record['prepared_by'] ?? 0) === $actor;
            if ($record === null || (int) $record['id'] !== $id
                || ($action === 'withdrawn' ? ! $owner : ($owner || ! in_array('payroll_input_review', $permissions, true)))) {
                throw new DomainException('Use the current correction and an authorized different reviewer.');
            }
            if ($record['state'] === $action && (int) $record['reviewed_by'] === $actor && $record['review_reason'] === $note) {
                return;
            }
            if ($record['state'] !== 'pending') {
                throw new DomainException('The correction already has a decision.');
            }
            $changes = [
                'state' => $action, 'open_slot' => $action === 'approved' ? 1 : null,
                'reviewed_by' => $actor, 'reviewed_at' => Administration::now(), 'review_reason' => $note,
            ];
            if ($action === 'approved') {
                [$outstanding, $hash] = $this->evidence($loan);
                if ($outstanding !== (int) $record['outstanding_minor'] || ! hash_equals($record['source_hash'], $hash)) {
                    throw new DomainException('Loan recoveries changed during review. Decline this correction and calculate it again.');
                }
                if ($record['action'] === 'reschedule') {
                    $zone = new DateTimeZone($company['timezone']);
                    $month = substr($record['effective_on'], 0, 7);
                    $first = new DateTimeImmutable($record['effective_on'], $zone);
                    if ($month < (new DateTimeImmutable('now', $zone))->format('Y-m')) {
                        throw new DomainException('The proposed first recovery month has passed.');
                    }
                    $this->validateSchedule($scope, $loan, $first, $outstanding, (int) $record['installment_minor']);
                    // Only the unpaid balance moves to the successor. The original contract and its payroll links stay recorded.
                    $successor = $this->loans->append($scope + [
                        'employee_id' => $loan['employee_id'], 'branch_id' => $loan['branch_id'], 'disbursed_on' => $loan['disbursed_on'],
                        'principal_minor' => $loan['principal_minor'], 'recoverable_minor' => $outstanding,
                        'regular_minor' => $record['installment_minor'], 'starts_month' => $record['effective_on'], 'currency' => $loan['currency'],
                        'reference' => "HRM-RESCHEDULE-$id", 'reason' => $record['reason'], 'recorded_by' => $actor,
                        'recorded_at' => Administration::now(),
                    ]);
                    $this->installments->append(SalaryLoans::plan($scope, $successor, $first, $outstanding, (int) $record['installment_minor']));
                    $changes['successor_loan_id'] = $successor;
                }
            }
            if (! $this->corrections->decide($scope, $loanId, $id, $changes)) {
                throw new DomainException('The correction changed. Reload and try again.');
            }
            $this->audit($scope, $loan, $actor, $id, $note, 'pending', $action);
        });
    }

    private function validateSchedule(array $scope, array $loan, DateTimeImmutable $first, int $balance, int $regular): void
    {
        $lastOffset = intdiv($balance - 1, $regular);
        if ((int) $first->modify("+$lastOffset months")->format('Y') > 9999
            || (new PayrollInputs($this->db))->periodLocked($scope + ['id' => $loan['employee_id']], $first->format('Y-m-d'))) {
            throw new DomainException('Choose an open recovery month and a schedule within the supported date range.');
        }
    }

    public function evidence(array $loan): array
    {
        $rows = $this->installments->forLoan($loan);
        $entries = [];
        $reconciled = 0;
        foreach ($rows as $row) {
            if ($row['payroll_input_id'] !== null && ! in_array($row['payroll_state'], ['withdrawn', 'voided'], true)) {
                if ($row['payroll_state'] !== 'approved' || $row['settled_at'] === null || ! $this->includedInRun($loan, $row)) {
                    throw new DomainException('Resolve all unreconciled payroll recoveries before requesting a correction.');
                }
                $reconciled += (int) $row['amount_minor'];
            }
            $entries[] = array_intersect_key($row, array_flip([
                'id', 'due_month', 'amount_minor', 'payroll_input_id', 'payroll_state', 'payroll_revision', 'final_run_id', 'settled_at',
            ]));
        }
        $outstanding = (int) $loan['recoverable_minor'] - $reconciled;
        if ($outstanding <= 0) {
            throw new DomainException('There is no remaining balance to correct.');
        }
        return [$outstanding, hash('sha256', json_encode($entries, JSON_THROW_ON_ERROR))];
    }

    private function includedInRun(array $loan, array $installment): bool
    {
        $run = (new PayrollFinalRunModel($this->db))->record($loan, (int) $installment['final_run_id']);
        if ($run === null || $run['state'] !== 'locked') {
            return false;
        }
        $snapshot = (new PayrollRunSnapshot($this->db))->read($run);
        foreach ($snapshot['people'][$loan['employee_id']]['lines'] ?? [] as $line) {
            if ($line['kind'] === 'deduction' && ($line['sourceType'] ?? 'payroll_input') === 'payroll_input'
                && (int) $line['sourceId'] === (int) $installment['payroll_input_id']
                && (int) $line['sourceRevision'] === (int) $installment['payroll_revision']
                && (int) $line['amount'] === (int) $installment['amount_minor']) {
                return true;
            }
        }
        return false;
    }

    private function lock(array $scope, int $id, int $actor): array
    {
        $organizations = new OrganizationReadModel($this->db);
        $organizations->lock($scope);
        $company = $organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
        $loan = $this->loans->record($scope, $id);
        $permissions = $company === null ? [] : AdminAccess::organizationAccess($actor, $company)['company'];
        if ($loan === null || array_diff(['employees', 'payroll_inputs'], $permissions) !== []
            || $loan['currency'] !== $company['currency'] || (int) $loan['employee_user_id'] === $actor) {
            throw new DomainException('Use a loan in your assigned payroll workspace.');
        }
        (new EmployeeModel($this->db))->lockForChange($scope, (int) $loan['employee_id']);
        return [$company, $loan, $permissions];
    }

    private function date(string $action, array $form, DateTimeZone $zone, string $disbursed): string
    {
        $today = new DateTimeImmutable('today', $zone);
        if ($action === 'reschedule') {
            $month = PayrollPreparation::month($form['first_month'] ?? null, $zone);
            if ($month === null || $month->format('Y-m') < $today->format('Y-m')) {
                throw new DomainException('Choose this month or a later first recovery month.');
            }
            return $month->format('Y-m-d');
        }
        $date = $form['effective_on'] ?? null;
        if (! is_string($date) || ! AttendanceDates::validDate($date) || $date < $disbursed || $date > $today->format('Y-m-d')) {
            throw new DomainException('Enter a confirmed date between disbursement and today.');
        }
        return $date;
    }

    private function reference(array $form): string
    {
        $reference = strtoupper(WorkInput::text($form['reference'] ?? null, 3, 60, 'Enter the approval or external payment reference.'));
        if (preg_match('~\A[A-Z0-9][A-Z0-9._/-]*\z~', $reference) !== 1) {
            throw new DomainException('Use letters, numbers, dots, slashes, underscores or hyphens in the reference.');
        }
        return $reference;
    }

    private function audit(array $scope, array $loan, int $actor, int $id, string $reason, ?string $before, string $state): void
    {
        $this->admin->record($actor, 'salary_loan.correction.' . $state, $id, $scope + ['branch_id' => $loan['branch_id']],
            $before === null ? null : ['state' => $before], ['state' => $state, 'loan_id' => $loan['id'], 'reason' => $reason]);
    }
}
