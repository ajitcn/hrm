<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeOffboardingModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\ExitSettlementModel;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class ExitSettlements
{
    public const EARNINGS = ['unpaid_wages' => 'Unpaid earnings outside regular payroll', 'leave' => 'Leave encashment', 'gratuity' => 'Gratuity', 'other' => 'Other approved earnings'];
    public const RECOVERIES = ['notice' => 'Notice shortfall', 'loan' => 'Loan or advance balance', 'statutory' => 'Statutory deductions', 'other_recovery' => 'Other approved recoveries'];
    public const STATES = ['pending' => 'Awaiting review', 'returned' => 'Returned for correction', 'approved' => 'Approved', 'settled' => 'Reconciled'];

    private ExitSettlementModel $model;
    private EmployeeOffboardingModel $offboarding;
    private EmployeeModel $employees;
    private OrganizationReadModel $organizations;
    private Administration $admin;

    public function __construct(private BaseConnection $db)
    {
        $this->model = new ExitSettlementModel($db);
        $this->offboarding = new EmployeeOffboardingModel($db);
        $this->employees = new EmployeeModel($db);
        $this->organizations = new OrganizationReadModel($db);
        $this->admin = new Administration($db);
    }

    public function actions(array $record, array $permissions, int $actor): array
    {
        if ($record['state'] === 'pending' && (int) $record['prepared_by'] !== $actor && in_array('payroll_input_review', $permissions, true)) {
            return ['approved' => 'Approve workpaper', 'returned' => 'Return for correction'];
        }
        if ($record['state'] === 'approved' && ! in_array($actor, [(int) $record['prepared_by'], (int) $record['reviewed_by']], true)
            && in_array(PayrollFinalRuns::SETTLE, $permissions, true)) {
            return ['settled' => 'Record external settlement'];
        }
        return [];
    }

    public function submit(array $scope, int $employeeId, int $actor, array $form): void
    {
        $note = WorkInput::text($form['reason'] ?? null, 3, 160, 'Enter a reason of 3 to 160 characters.');
        $reference = WorkInput::text($form['basis_reference'] ?? null, 3, 80, 'Enter the approved settlement calculation reference.');
        $expected = filter_var($form['version'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($expected === false) {
            throw new DomainException('Reload the workpaper before continuing.');
        }
        $terms = $this->terms($form);
        $this->admin->write(function () use ($scope, $employeeId, $actor, $note, $reference, $expected, $terms): void {
            [$company, $employee, $case] = $this->lock($scope, $employeeId, $actor);
            if ($case['settlement'] === 'closed' || ! in_array($company['currency'], ['INR', 'BDT'], true)) {
                throw new DomainException('Choose an open settlement in a supported currency.');
            }
            $last = $this->model->history($employee, (int) $case['id'])[0] ?? null;
            if (($last['state'] ?? null) === 'pending' && (int) $last['prepared_by'] === $actor && (int) $last['version'] === $expected + 1
                && $last['components'] === $terms['components'] && $last['calculation_evidence'] === $terms['calculation_evidence']
                && $last['basis_reference'] === $reference && $last['reason'] === $note) {
                return;
            }
            if (($last !== null && $last['state'] !== 'returned') || $expected !== (int) ($last['version'] ?? 0)) {
                throw new DomainException('This offboarding case already has a workpaper awaiting review or settlement.');
            }
            $id = $this->model->add($scope + $terms + [
                'employee_id' => $employeeId, 'offboarding_id' => $case['id'], 'branch_id' => $employee['branch_id'],
                'version' => $expected + 1, 'currency' => $company['currency'], 'basis_reference' => $reference, 'reason' => $note,
                'state' => 'pending', 'prepared_by' => $actor, 'prepared_at' => Administration::now(),
            ]);
            if ($case['settlement'] !== 'in_review') {
                $this->offboarding->revise($employee, $case, ['settlement' => 'in_review']);
            }
            $this->admin->record($actor, 'exit_settlement.submitted', $id, $scope + ['branch_id' => $employee['branch_id']], null,
                ['offboarding_id' => $case['id'], 'version' => $expected + 1]);
        });
    }

    public function change(array $scope, int $employeeId, int $actor, array $permissions, array $form): void
    {
        $id = WorkInput::id($form['workpaper'] ?? null, 'Select the current workpaper.');
        $action = WorkInput::text($form['action'] ?? null, 1, 16, 'Select an available settlement action.');
        $note = WorkInput::text($form['reason'] ?? null, 3, 160, 'Enter a reason of 3 to 160 characters.');
        $this->admin->write(function () use ($scope, $employeeId, $actor, $permissions, $form, $id, $action, $note): void {
            [$company, $employee, $case] = $this->lock($scope, $employeeId, $actor);
            $record = $this->model->history($employee, (int) $case['id'])[0] ?? null;
            if ($record === null || (int) $record['id'] !== $id || $case['settlement'] === 'closed'
                || ! isset($this->actions($record, $permissions, $actor)[$action]) || $company['currency'] !== $record['currency']) {
                throw new DomainException('The current workpaper, role, or currency does not allow this action.');
            }
            $changes = ['state' => $action];
            if ($action === 'settled') {
                $changes += $this->settlement($record, $form, $actor, $note);
                $this->offboarding->revise($employee, $case, ['settlement' => 'closed', 'settlement_reference' => $changes['payment_reference']]);
                $today = (new DateTimeImmutable('now', new DateTimeZone($company['timezone'])))->format('Y-m-d');
                (new EmployeeHistoryModel($this->db))->append($employee, $actor, 'offboarding_settlement', $today, ['reason' => $note]);
            } else {
                $changes += ['reviewed_by' => $actor, 'reviewed_at' => Administration::now(), 'review_reason' => $note];
            }
            if (! $this->model->transition($record, $changes)) {
                throw new DomainException('This workpaper changed. Reload it before continuing.');
            }
            $this->admin->record($actor, 'exit_settlement.' . $action, $id, $scope + ['branch_id' => $record['branch_id']],
                ['state' => $record['state']], ['state' => $action, 'offboarding_id' => $case['id']]);
        });
    }

    private function lock(array $scope, int $employeeId, int $actor): array
    {
        $this->organizations->lock($scope);
        $this->employees->lockForChange($scope, $employeeId);
        $employee = $this->employees->requireInOrganization($scope, $employeeId);
        $company = $this->organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
        $case = $this->offboarding->latest($employee);
        if ($company === null || ($case['state'] ?? '') !== 'exited' || $employee['active'] || (int) $employee['user_id'] === $actor) {
            throw new DomainException('Use a completed exit for another employee in this organization.');
        }
        return [$company, $employee, $case];
    }

    private function settlement(array $record, array $form, int $actor, string $note): array
    {
        $reference = strtoupper(WorkInput::text($form['payment_reference'] ?? null, 3, 80, 'Enter a unique external reconciliation reference.'));
        $balance = (int) $record['balance_minor'];
        $expectedDirection = $balance > 0 ? 'paid' : ($balance < 0 ? 'recovered' : 'zero');
        if ($this->minor($form['confirmed_amount'] ?? '') !== abs($balance) || ($form['direction'] ?? null) !== $expectedDirection
            || preg_match('~\A[A-Z0-9][A-Z0-9._/-]*\z~', $reference) !== 1 || $this->model->referenceUsed($record, $reference)) {
            throw new DomainException('Confirm the exact workpaper amount and direction using a unique external reference.');
        }
        return ['settled_by' => $actor, 'settled_at' => Administration::now(), 'settlement_reason' => $note, 'payment_reference' => $reference];
    }

    private function terms(array $form): array
    {
        $components = [];
        foreach (self::EARNINGS + self::RECOVERIES as $key => $label) {
            $components[$key] = $this->minor($form[$key] ?? '');
        }
        $calculation = (new ExitComponentCalculator())->calculate($form['calculation'] ?? []);
        foreach ($calculation as $key => $result) {
            if ($components[$key] !== 0) {
                throw new DomainException('Clear the fixed amount for each component calculated from approved units and rates.');
            }
            $components[$key] = $result['amount_minor'];
        }
        $earnings = array_sum(array_intersect_key($components, self::EARNINGS));
        $recoveries = array_sum(array_intersect_key($components, self::RECOVERIES));
        return [
            'components' => json_encode($components, JSON_THROW_ON_ERROR), 'earnings_minor' => $earnings,
            'recoveries_minor' => $recoveries, 'balance_minor' => $earnings - $recoveries,
            'calculation_evidence' => $calculation === [] ? null : json_encode([
                'method' => ExitComponentCalculator::METHOD, 'lines' => $calculation,
            ], JSON_THROW_ON_ERROR),
        ];
    }

    private function minor(mixed $amount): int
    {
        if ($amount === '') {
            return 0;
        }
        if (! is_string($amount) || preg_match('/\A(\d{1,10})(?:\.(\d{1,2}))?\z/', $amount, $parts) !== 1) {
            throw new DomainException('Enter amounts with up to two decimal places.');
        }
        return (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
    }
}
