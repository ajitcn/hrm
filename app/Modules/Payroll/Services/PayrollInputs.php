<?php

namespace App\Modules\Payroll\Services;

use App\Libraries\RecordQuery;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Models\OvertimeRequestModel;
use App\Modules\Attendance\Services\AttendanceRecords;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Expenses\Models\ExpenseClaimModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\EmployeePayslipModel;
use App\Modules\Payroll\Models\PayrollInputEventModel;
use App\Modules\Payroll\Models\PayrollInputModel;
use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Models\PayrollArrearsModel;
use App\Modules\Payroll\Models\LoanInstallmentModel;
use App\Modules\Payroll\Models\PayrollDeductionPlanInputModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeZone;
use DomainException;

final class PayrollInputs
{
    public const CATEGORIES = [
        'bonus' => 'Bonus', 'incentive' => 'Incentive', 'arrears' => 'Arrears', 'reimbursement' => 'Reimbursement',
        'deduction' => 'Authorized deduction', 'advance_recovery' => 'Advance recovery', 'overtime' => 'Overtime',
        'loan_recovery' => 'Salary loan recovery',
    ];
    public const STATES = [
        'draft' => 'Draft', 'pending' => 'Awaiting review', 'returned' => 'Returned',
        'approved' => 'Approved', 'withdrawn' => 'Withdrawn', 'voided' => 'Voided',
    ];
    public const DEDUCTION_CATEGORIES = ['deduction', 'advance_recovery', 'loan_recovery'];
    public const DEDUCTION_PLAN_PREFIX = 'HRM-PLAN-';

    private const TRANSITIONS = [
        'edit' => ['draft', ['draft', 'returned'], false],
        'submit' => ['pending', ['draft', 'returned'], false],
        'withdraw' => ['withdrawn', ['draft', 'pending', 'returned'], false],
        'approve' => ['approved', ['pending'], true],
        'return' => ['returned', ['pending'], true],
        'void' => ['voided', ['approved'], true],
    ];

    private const INPUT_FIELDS = ['month_start', 'category', 'amount_minor', 'currency', 'input_reason', 'advance_id', 'adjusted_run_id'];

    private PayrollInputModel $inputs;
    private PayrollInputEventModel $events;

    public function __construct(private BaseConnection $db)
    {
        $this->inputs = new PayrollInputModel($db);
        $this->events = new PayrollInputEventModel($db);
    }

    public static function isDeduction(string $category): bool
    {
        return in_array($category, self::DEDUCTION_CATEGORIES, true);
    }

    public function create(array $scope, int $actor, array $input, ?string $source = null): int
    {
        $employeeId = RecordQuery::positiveId($input['employee_id'] ?? null);
        $key = $this->text($input['request_key'] ?? null);
        $reference = strtoupper($this->text($input['reference'] ?? null));
        $expectedSource = match (true) {
            str_starts_with($reference, 'HRM-EXPENSE-') => 'expense',
            str_starts_with($reference, 'HRM-OVERTIME-') => 'overtime',
            str_starts_with($reference, 'HRM-ARREARS-') => 'arrears',
            str_starts_with($reference, 'HRM-LOAN-') => 'loan',
            default => null,
        };
        if ($expectedSource !== $source || str_starts_with($reference, self::DEDUCTION_PLAN_PREFIX)
            || (($input['category'] ?? null) === 'overtime') !== ($source === 'overtime')
            || (($input['category'] ?? null) === 'loan_recovery') !== ($source === 'loan')) {
            throw new DomainException('Start this payroll input from its approved source record.');
        }
        if ($employeeId === null || preg_match('/\A[0-9a-f]{32}\z/', $key) !== 1
            || preg_match('/\A[A-Z0-9][A-Z0-9._\/-]{0,59}\z/', $reference) !== 1) {
            throw new DomainException('Select an employee and enter a unique reference using letters, numbers, dots, slashes, underscores or hyphens.');
        }
        $admin = new Administration($this->db);
        return $admin->write(function () use ($scope, $actor, $employeeId, $key, $reference, $input, $admin, $source): int {
            [$company, $employee, $permissions] = $this->lockScope($scope, $employeeId, $actor);
            $fields = $this->fields($company, $input);
            // Automated imports and adjustments keep their own source approval rules.
            $choice = PayrollSubmission::choice($input, $source === null && empty($fields['adjusted_run_id'])
                && PayrollSubmission::allowed($scope, $actor, $permissions, 'payroll_input_review'), true);
            $existing = $this->inputs->byRequest($scope, $actor, $key);
            if ($existing !== null) {
                if ($choice['state'] === 'approved' && ($existing['state'] !== 'approved'
                    || ($this->events->version($scope, (int) $existing['id'], 3)['action_reason'] ?? null) !== $choice['reason'])) {
                    throw new DomainException('This payroll input already exists. Open it to review its status.');
                }
                $original = $this->events->version($scope, (int) $existing['id'], 1);
                if ((int) $existing['employee_id'] === $employeeId && $existing['reference'] === $reference
                    && $original !== null && $this->sameFields($original, $fields)) {
                    return (int) $existing['id'];
                }
                throw new DomainException('This form has already been submitted. Open a new form for a different input.');
            }
            $this->requireOpenMonth($employee, $fields['month_start']);
            $this->requireAdjustment($employee, $fields, $permissions);
            (new AdvanceRecoveries($this->db))->validate($employee, $fields);
            if ($this->inputs->referenceExists($scope, $employeeId, $reference)) {
                throw new DomainException('This employee already has a payroll input with that source reference.');
            }

            $record = $scope + $fields + [
                'employee_id' => $employeeId, 'branch_id' => (int) $employee['branch_id'], 'reference' => $reference,
                'preparer_id' => $actor, 'request_key' => $key, 'state' => 'draft', 'revision' => 1,
            ];
            $record['id'] = (int) $this->inputs->insert($record);
            $this->remember($admin, $scope, $record, 'create', $actor, null, null);
            if ($choice['state'] !== 'draft') {
                $this->change($scope, $actor, $record['id'], ['action' => 'submit', 'revision' => '1']);
            }
            if ($choice['state'] === 'approved') {
                $this->transition($scope, $actor, $record['id'], [
                    'action' => 'approve', 'revision' => '2', 'action_reason' => $choice['reason'],
                ], true);
            }
            return $record['id'];
        });
    }

    public function change(array $scope, int $actor, int $id, array $form): void
    {
        $this->transition($scope, $actor, $id, $form, false);
    }

    private function transition(array $scope, int $actor, int $id, array $form, bool $immediate): void
    {
        $action = $this->text($form['action'] ?? null);
        $revision = RecordQuery::positiveId($form['revision'] ?? null);
        $note = $this->text($form['action_reason'] ?? null) ?: null;
        $target = $this->inputs->record($scope, $id);
        if ($target === null || $revision === null || ! isset(self::TRANSITIONS[$action])) {
            throw new DomainException('Select an available payroll input and action.');
        }
        if (! in_array($action, ['edit', 'submit'], true) && ($note === null || mb_strlen($note) > 250)) {
            throw new DomainException('Enter an action reason of up to 250 characters.');
        }
        if (in_array($action, ['edit', 'submit'], true)) {
            $note = null;
        }

        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $actor, $id, $form, $target, $action, $revision, $note, $admin, $immediate): void {
            [$company, $employee, $permissions] = $this->lockScope($scope, (int) $target['employee_id'], $actor);
            $record = $this->inputs->record($scope, $id);
            if ($record === null) {
                throw new DomainException('Select an available payroll input.');
            }
            $canReview = in_array('payroll_input_review', $permissions, true);
            [, , $reviewAction] = self::TRANSITIONS[$action];
            $preparer = (int) $record['preparer_id'] === $actor;
            if (($reviewAction && (! $canReview || ($preparer && ! $immediate))) || (! $reviewAction && ! $preparer)) {
                throw new DomainException('This action requires the preparer or a separate authorized payroll reviewer.');
            }

            $fields = $action === 'edit' ? $this->fields($company, $form, $record) : [];
            if ((int) $record['revision'] !== $revision) {
                $latest = $this->events->version($scope, $id, (int) $record['revision']);
                if ((int) $record['revision'] === $revision + 1 && $latest !== null && $latest['action'] === $action
                    && (int) $latest['actor_id'] === $actor && $latest['action_reason'] === $note && $this->sameFields($latest, $fields)) {
                    return;
                }
                throw new DomainException('This payroll input changed. Reload it before continuing.');
            }

            $locked = $this->periodLocked($employee, $record['month_start']);
            $currencyMatches = $record['currency'] === $company['currency'];
            if (! in_array($action, $this->available($record, $actor, $canReview, $locked, $currencyMatches, $immediate), true)) {
                throw new DomainException('This action is unavailable for the current state, currency or payslip status.');
            }
            if ($action === 'edit') {
                $this->requireOpenMonth($employee, $fields['month_start']);
            }
            if (in_array($action, ['edit', 'submit', 'approve'], true)) {
                $this->requireLinkedSource($employee, $fields + $record);
                $this->requireAdjustment($employee, $fields + $record, $permissions);
                (new AdvanceRecoveries($this->db))->validate($employee, $fields + $record);
            }
            $changes = $fields + ['state' => self::TRANSITIONS[$action][0], 'revision' => $revision + 1];
            if (! $this->inputs->revise($scope, $record, $changes)) {
                throw new DomainException('This payroll input changed. Reload it before continuing.');
            }
            $updated = $changes + $record;
            $this->remember($admin, $scope, $updated, $action, $actor, $note, $record);
        });
    }

    private function requireLinkedSource(array $employee, array $input): void
    {
        $id = (int) $input['id'];
        if (str_starts_with($input['reference'], self::DEDUCTION_PLAN_PREFIX)) {
            $plan = (new PayrollDeductionPlanInputModel($this->db))->forInput($employee, $id);
            if ($plan === null || $input['category'] !== 'deduction' || $input['month_start'] !== $plan['month_start']
                || $input['currency'] !== $plan['currency'] || (int) $input['amount_minor'] !== (int) $plan['amount_minor']) {
                throw new DomainException('The linked deduction plan fixes the amount, currency, category, and payroll month.');
            }
        }
        if (str_starts_with($input['reference'], 'HRM-EXPENSE-')) {
            $claim = (new ExpenseClaimModel($this->db))->linkedInput($employee, $id);
            if ($claim === null || $input['category'] !== 'reimbursement' || $input['currency'] !== $claim['currency']
                || (int) $input['amount_minor'] !== (int) $claim['total_minor']) {
                throw new DomainException('The linked expense claim fixes this reimbursement amount, currency, and category.');
            }
        }
        if (str_starts_with($input['reference'], 'HRM-OVERTIME-') || $input['category'] === 'overtime') {
            $overtime = (new OvertimeRequestModel($this->db))->linkedInput($employee, $id);
            if ($overtime === null || $input['category'] !== 'overtime' || $input['currency'] !== $overtime['currency']
                || (int) $input['amount_minor'] !== (int) $overtime['amount_minor']
                || substr($input['month_start'], 0, 7) < substr($overtime['work_date'], 0, 7)) {
                throw new DomainException('The linked overtime request fixes this amount, currency, category and earliest payroll month.');
            }
            $recorded = (new AttendanceRecords($this->db))->completedMinutesOn($employee, $overtime['work_date'], (int) $overtime['branch_id']);
            if ($recorded !== (int) $overtime['recorded_minutes']) {
                throw new DomainException('Recorded attendance changed after the linked overtime was approved.');
            }
        }
        if (str_starts_with($input['reference'], 'HRM-ARREARS-')) {
            $workpaper = (new PayrollArrearsModel($this->db))->linkedInput($employee, $id);
            if ($workpaper === null || $input['category'] !== 'arrears' || $input['currency'] !== $workpaper['currency']
                || (int) $input['amount_minor'] !== (int) $workpaper['amount_minor']) {
                throw new DomainException('The linked arrears workpaper fixes the amount, currency and category.');
            }
        }
        if (str_starts_with($input['reference'], 'HRM-LOAN-') || $input['category'] === 'loan_recovery') {
            $loan = (new LoanInstallmentModel($this->db))->linkedInput($employee, $id);
            if ($loan === null || $input['category'] !== 'loan_recovery' || $input['currency'] !== $loan['currency']
                || (int) $input['employee_id'] !== (int) $loan['employee_id'] || (int) $input['amount_minor'] !== (int) $loan['amount_minor']
                || $input['month_start'] < $loan['due_month']) {
                throw new DomainException('The installment sets the recovery amount, currency and earliest payroll month.');
            }
        }
    }

    public function periodLocked(array $employee, string $month): bool
    {
        if ((new PayrollFinalRunModel($this->db))->locked($employee, $month)) {
            return true;
        }
        $payslip = (new EmployeePayslipModel($this->db))->latestForMonth($employee, $month);
        return in_array($payslip['state'] ?? '', ['pending', 'published'], true);
    }

    public function available(array $record, int $actor, bool $canReview, bool $locked, bool $currencyMatches, bool $immediate = false): array
    {
        if ((int) $record['employee_user_id'] === $actor) {
            return [];
        }
        $preparer = (int) $record['preparer_id'] === $actor;
        $actions = [];
        foreach (self::TRANSITIONS as $action => [, $from, $reviewAction]) {
            $rightActor = $reviewAction ? $canReview && (! $preparer || ($immediate && $action === 'approve')) : $preparer;
            $canChangeTerms = ! $locked && ($currencyMatches || $action === 'void');
            if ($rightActor && in_array($record['state'], $from, true)
                && ($canChangeTerms || in_array($action, ['withdraw', 'return'], true))) {
                $actions[] = $action;
            }
        }
        return $actions;
    }

    private function lockScope(array $scope, int $employeeId, int $actor): array
    {
        // Match the payroll payslip writer's employee lock and serialize organization currency and scope checks.
        $organizations = new OrganizationReadModel($this->db);
        $organizations->lock($scope);
        $employees = new EmployeeModel($this->db);
        $employees->lockForChange($scope, $employeeId);
        $company = $organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
        $employee = $employees->requireInOrganization($scope, $employeeId);
        $permissions = $company === null ? [] : AdminAccess::organizationAccess($actor, $company)['company'];
        if (array_diff(['employees', 'payroll_inputs'], $permissions) !== [] || (int) $employee['user_id'] === $actor) {
            throw new DomainException('A payroll administrator must manage inputs for a different employee.');
        }
        return [$company, $employee, $permissions];
    }

    private function fields(array $company, array $input, ?array $existing = null): array
    {
        $period = PayrollPreparation::month($input['month'] ?? null, new DateTimeZone($company['timezone']));
        $category = $this->text($input['category'] ?? null);
        $reason = $this->text($input['input_reason'] ?? null);
        $currency = $company['currency'];
        if ($period === null || ! isset(self::CATEGORIES[$category]) || $reason === '' || mb_strlen($reason) > 250
            || ! in_array($currency, ['INR', 'BDT'], true)) {
            throw new DomainException('Choose a month and input type, and enter a reason of up to 250 characters. This form supports INR and BDT.');
        }
        if (preg_match('/\A(\d{1,8})(?:\.(\d{1,2}))?\z/', $this->text($input['amount'] ?? null), $parts) !== 1) {
            throw new DomainException('Enter a positive amount with up to two decimal places.');
        }
        $minor = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($minor === 0) {
            throw new DomainException('Enter a positive amount with up to two decimal places.');
        }
        $rawAdvance = $input['advance_id'] ?? $existing['advance_id'] ?? null;
        $advance = RecordQuery::positiveId($rawAdvance);
        if ($existing !== null
            && (($category === 'advance_recovery') !== ($existing['category'] === 'advance_recovery')
                || $advance !== RecordQuery::positiveId($existing['advance_id']))) {
            throw new DomainException('The advance payment linked to this input cannot be changed.');
        }
        if (($category === 'advance_recovery' && $advance === null)
            || ($category !== 'advance_recovery' && $rawAdvance !== null && $rawAdvance !== '')) {
            throw new DomainException('Start an advance recovery from the employee’s recorded advance payment.');
        }
        $rawRun = $input['adjusted_run_id'] ?? $existing['adjusted_run_id'] ?? null;
        $adjusted = RecordQuery::positiveId($rawRun);
        if (($rawRun !== null && $adjusted === null)
            || ($existing !== null && $adjusted !== RecordQuery::positiveId($existing['adjusted_run_id']))
            || ($adjusted !== null && ! in_array($category, ['arrears', 'deduction'], true))) {
            throw new DomainException('A linked payroll adjustment must retain its original run and use arrears or authorized deduction.');
        }
        return [
            'month_start' => $period->format('Y-m-d'), 'category' => $category, 'amount_minor' => $minor,
            'currency' => $currency, 'input_reason' => $reason, 'advance_id' => $advance, 'adjusted_run_id' => $adjusted,
        ];
    }

    private function requireOpenMonth(array $employee, string $month): void
    {
        if ($this->periodLocked($employee, $month)) {
            throw new DomainException('This payroll month has a final lock or a payslip under review or published.');
        }
    }

    private function requireAdjustment(array $employee, array $fields, array $permissions): void
    {
        if ($fields['adjusted_run_id'] === null) {
            return;
        }
        if (array_diff(PayrollAttendanceReconciliation::PERMISSIONS, $permissions) !== []) {
            throw new DomainException('A linked adjustment requires company-wide payroll reconciliation access.');
        }
        $id = (int) $fields['adjusted_run_id'];
        $run = (new PayrollFinalRunModel($this->db))->record($employee, $id);
        if ($run === null || $run['state'] !== 'locked' || $fields['month_start'] <= $run['month_start']
            || $fields['currency'] !== 'INR' || ! (new PayrollFinalEmployeeModel($this->db))->contains($employee, $id, (int) $employee['id'])) {
            throw new DomainException('Choose a later payroll month and an employee included in the locked source run.');
        }
    }

    private function sameFields(array $row, array $fields): bool
    {
        foreach ($fields as $key => $value) {
            if ((string) $row[$key] !== (string) $value) {
                return false;
            }
        }
        return true;
    }

    private function remember(
        Administration $admin, array $scope, array $row, string $action, int $actor, ?string $note, ?array $before,
    ): void {
        $events = array_intersect_key($row, array_flip([...self::INPUT_FIELDS, 'revision', 'state']));
        $this->events->insert($scope + $events + [
            'input_id' => $row['id'], 'action' => $action, 'actor_id' => $actor, 'action_reason' => $note, 'recorded_at' => Administration::now(),
        ]);
        // Keep amounts, source references and free text in the restricted event history.
        $auditFields = array_flip(['state', 'revision', 'month_start', 'category']);
        $admin->record(
            $actor, 'payroll_input.' . $action, (int) $row['id'], $scope + ['branch_id' => $row['branch_id']],
            $before === null ? null : array_intersect_key($before, $auditFields),
            array_intersect_key($row, $auditFields) + ['self_approved' => $action === 'approve' && (int) $row['preparer_id'] === $actor],
        );
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
