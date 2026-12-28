<?php

namespace App\Modules\Expenses\Services;

use App\Modules\Access\Services\ModuleActionAccess;
use App\Libraries\RecordQuery;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Duties\Models\FieldDutyModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Expenses\Models\ExpenseClaimModel;
use App\Modules\Expenses\Models\ExpenseEventModel;
use App\Modules\Expenses\Models\ExpenseItemModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Services\PayrollInputs;
use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class ExpenseClaims
{
    public const CATEGORIES = [
        'travel' => 'Travel', 'lodging' => 'Lodging', 'meals' => 'Meals', 'supplies' => 'Supplies', 'other' => 'Other',
    ];
    public const STATUSES = [
        'draft' => 'Draft', 'pending' => 'Awaiting review', 'returned' => 'Changes requested', 'approved' => 'Approved',
        'declined' => 'Declined', 'withdrawn' => 'Withdrawn', 'paid' => 'Paid outside payroll', 'payroll' => 'Sent to payroll',
    ];
    public const LABELS = [
        'create' => 'Draft opened', 'add_item' => 'Expense item added', 'remove_item' => 'Expense item removed',
        'submit' => 'Submitted for review', 'withdraw' => 'Withdrawn', 'approve' => 'Approved', 'return' => 'Returned for changes',
        'decline' => 'Declined', 'pay' => 'External payment recorded', 'payroll' => 'Payroll reimbursement drafted',
    ];
    private const MAX_LINES = 30;

    private ExpenseClaimModel $claims;
    private ExpenseItemModel $items;
    private ExpenseEventModel $events;
    private OrganizationReadModel $organizations;
    private EmployeeModel $employees;
    private Administration $admin;

    public function __construct(private BaseConnection $db)
    {
        $this->claims = new ExpenseClaimModel($db);
        $this->items = new ExpenseItemModel($db);
        $this->events = new ExpenseEventModel($db);
        $this->organizations = new OrganizationReadModel($db);
        $this->employees = new EmployeeModel($db);
        $this->admin = new Administration($db);
    }

    public function create(array $employee, int $actor, array $form): int
    {
        $scope = $this->scope($employee);
        $id = (int) $employee['id'];
        $title = WorkInput::text($form['title'] ?? null, 3, 120, 'Enter a claim title of 3 to 120 characters.');
        $key = $form['request_key'] ?? null;
        $duty = $form['duty_id'] ?? '';
        $duty = $duty === '' ? null : WorkInput::id($duty, 'Select an available field duty.');
        if (! is_string($key) || preg_match('/\A[a-f0-9]{32}\z/', $key) !== 1) {
            throw new DomainException('Reload the claim form before submitting.');
        }

        return $this->admin->write(function () use ($scope, $id, $actor, $title, $key, $duty): int {
            $company = $this->lock($scope, $id);
            $current = $this->activeOwner($scope, $id, $actor);
            $existing = $this->claims->byRequest($scope, $id, $key);
            if ($existing !== null) {
                if ($existing['title'] === $title && RecordQuery::positiveId($existing['duty_id']) === $duty) {
                    return (int) $existing['id'];
                }
                throw new DomainException('Open a new form to submit a different claim.');
            }
            if ($duty !== null) {
                $linked = (new FieldDutyModel($this->db))->record($scope, $duty, null, $id);
                if ($linked === null || ! in_array($linked['status'], ['completed', 'returned'], true)) {
                    throw new DomainException('Select one of your completed field duties.');
                }
            }
            if (! in_array($company['currency'], ['INR', 'BDT'], true)) {
                throw new DomainException('Configure an organization currency supported for expense claims.');
            }
            $claim = $scope + [
                'employee_id' => $id, 'branch_id' => $current['branch_id'], 'duty_id' => $duty, 'title' => $title,
                'timezone' => $current['timezone'], 'currency' => $company['currency'], 'request_key' => $key,
                'status' => 'draft', 'revision' => 1, 'total_minor' => 0,
            ];
            $claim['id'] = $this->claims->add($claim);
            $this->remember($claim, $actor, 'create', '');
            return $claim['id'];
        });
    }

    public function actions(array $claim, int $actor, ?int $owner, array $permissions): array
    {
        if ($owner !== null && (int) $claim['employee_user_id'] === $actor) {
            return match ($claim['status']) {
                'draft', 'returned' => ['add_item', 'remove_item', 'submit', 'withdraw'],
                'pending' => ['withdraw'],
                default => [],
            };
        }
        if ($owner !== null || $actor === (int) $claim['employee_user_id'] || ! ModuleActionAccess::allows($permissions, 'expense_claims', 'view')) {
            return [];
        }
        if ($claim['status'] === 'pending' && ModuleActionAccess::allows($permissions, 'expense_claims', 'review')) {
            return ['approve', 'return', 'decline'];
        }
        if ($claim['status'] === 'approved' && $actor !== (int) $claim['reviewed_by'] && in_array('expense_settle', $permissions, true)) {
            return array_diff(['employees', 'payroll_inputs'], $permissions) === [] ? ['pay', 'payroll'] : ['pay'];
        }
        return [];
    }

    public function change(array $claim, int $actor, ?int $owner, array $permissions, array $form, ?string $receipt = null, ?array $branches = null): void
    {
        $scope = $this->scope($claim);
        $id = (int) $claim['id'];
        $employeeId = (int) $claim['employee_id'];
        $revision = WorkInput::id($form['revision'] ?? null, 'Reload this claim before continuing.');
        $action = WorkInput::text($form['action'] ?? null, 1, 20, 'Select an expense action.');
        if (! in_array($action, $this->actions($claim, $actor, $owner, $permissions), true)) {
            throw new DomainException('This action is unavailable for the current claim.');
        }
        $minReason = in_array($action, ['approve', 'return', 'decline', 'withdraw', 'pay', 'payroll'], true) ? 3 : 0;
        $reason = WorkInput::text($form['reason'] ?? '', $minReason, 120, 'Enter a reason of 3 to 120 characters for this action.');
        $line = $action === 'add_item' ? $this->line($claim, $form, $receipt) : [];

        $this->admin->write(function () use ($scope, $id, $employeeId, $actor, $owner, $permissions, $revision, $action, $form, $reason, $line, $branches): void {
            $company = $this->lock($scope, $employeeId);
            if ($owner !== null) {
                $this->activeOwner($scope, $employeeId, $actor);
            }
            $claim = $this->claims->record($scope, $id, $owner, $branches);
            if ($claim === null || (int) $claim['revision'] !== $revision
                || ! in_array($action, $this->actions($claim, $actor, $owner, $permissions), true)) {
                throw new DomainException('The expense claim changed. Reload it before continuing.');
            }
            $item = null;
            $changes = match ($action) {
                'add_item' => $this->addItem($claim, $line, $item),
                'remove_item' => $this->removeItem($claim, $form, $item),
                'submit' => $this->submit($claim),
                'withdraw' => ['status' => 'withdrawn'],
                'approve' => ['status' => 'approved', 'reviewed_by' => $actor],
                'return' => ['status' => 'returned'],
                'decline' => ['status' => 'declined'],
                'pay' => $this->externalPayment($claim, $form),
                'payroll' => $this->payroll($company, $claim, $form, $actor),
            };
            $changes['revision'] = $revision + 1;
            if (! $this->claims->revise($scope, $id, $revision, $changes)) {
                throw new DomainException('The expense claim changed. Reload it before continuing.');
            }
            $this->remember($changes + $claim, $actor, $action, $reason, $claim, $item);
        });
    }

    private function line(array $claim, array $form, ?string $receipt): array
    {
        $category = WorkInput::text($form['category'] ?? null, 1, 20, 'Select an expense category.');
        if (! isset(self::CATEGORIES[$category])) {
            throw new DomainException('Select an expense category.');
        }
        $amount = WorkInput::text($form['amount'] ?? null, 1, 11, 'Enter a positive amount with up to two decimal places.');
        if (preg_match('/\A(\d{1,8})(?:\.(\d{1,2}))?\z/', $amount, $parts) !== 1) {
            throw new DomainException('Enter a positive amount with up to two decimal places.');
        }
        $minor = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($minor === 0) {
            throw new DomainException('Enter a positive amount.');
        }
        return [
            'spent_on' => $this->pastDate($claim, $form['spent_on'] ?? null), 'category' => $category,
            'description' => WorkInput::text($form['description'] ?? null, 3, 120, 'Describe the expense in 3 to 120 characters.'),
            'amount_minor' => $minor,
        ] + ($receipt === null ? ['receipt' => null, 'receipt_type' => null] : (new ExpenseReceipt())->protect($receipt));
    }

    private function addItem(array $claim, array $line, ?int &$item): array
    {
        $total = (int) $claim['total_minor'] + $line['amount_minor'];
        if ($total > 9_999_999_999 || count($this->items->lines($claim)) >= self::MAX_LINES) {
            throw new DomainException('Use a separate claim if you reach the amount limit or 30 items.');
        }
        $item = $this->items->add($this->scope($claim) + $line + ['claim_id' => $claim['id']]);
        return ['total_minor' => $total];
    }

    private function removeItem(array $claim, array $form, ?int &$item): array
    {
        $item = WorkInput::id($form['item_id'] ?? null, 'Select an available expense item.');
        $line = $this->items->item($claim, $item);
        if ($line === null || ! $this->items->remove($claim, $item, (int) $claim['revision'] + 1)) {
            throw new DomainException('Select an available expense item.');
        }
        return ['total_minor' => (int) $claim['total_minor'] - (int) $line['amount_minor']];
    }

    private function submit(array $claim): array
    {
        if ((int) $claim['total_minor'] < 1) {
            throw new DomainException('Add an expense item before submitting the claim.');
        }
        return ['status' => 'pending', 'reviewed_by' => null];
    }

    private function externalPayment(array $claim, array $form): array
    {
        $reference = strtoupper(WorkInput::text($form['payment_reference'] ?? null, 3, 60, 'Enter the confirmed external payment reference.'));
        if (preg_match('~\A[A-Z0-9][A-Z0-9._/-]+\z~', $reference) !== 1 || $this->claims->paymentReferenceUsed($claim, $reference)) {
            throw new DomainException('Enter a unique payment reference using letters, numbers, dots, underscores, slashes or hyphens.');
        }
        return [
            'status' => 'paid', 'payment_reference' => $reference, 'paid_on' => $this->pastDate($claim, $form['paid_on'] ?? null),
        ];
    }

    private function payroll(array $company, array $claim, array $form, int $actor): array
    {
        if ($claim['currency'] !== $company['currency']) {
            throw new DomainException('The claim currency differs from the current payroll currency.');
        }
        $payroll = new PayrollInputs($this->db);
        $input = $payroll->create($this->scope($claim), $actor, [
            'employee_id' => $claim['employee_id'], 'month' => $form['month'] ?? null, 'category' => 'reimbursement',
            'amount' => EmployeePayrollProfilePresenter::decimal((int) $claim['total_minor']), 'input_reason' => 'Approved expense claim #' . $claim['id'],
            'reference' => 'HRM-EXPENSE-' . $claim['id'], 'request_key' => bin2hex(random_bytes(16)),
        ], source: 'expense');
        return ['status' => 'payroll', 'payroll_input_id' => $input];
    }

    private function lock(array $scope, int $employee): array
    {
        // This is the payroll input lock order, including when creating the linked draft.
        $this->organizations->lock($scope);
        $this->employees->lockForChange($scope, $employee);
        return $this->organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id'])
            ?? throw new DomainException('Organization access denied.');
    }

    private function activeOwner(array $scope, int $id, int $actor): array
    {
        $employee = $this->employees->activeForAccount($actor);
        if ($employee === null || (int) $employee['id'] !== $id || $this->scope($employee) != $scope) {
            throw new DomainException('Employee access denied.');
        }
        return $employee;
    }

    private function pastDate(array $claim, mixed $date): string
    {
        $today = (new DateTimeImmutable('now', new DateTimeZone($claim['timezone'])))->format('Y-m-d');
        if (! is_string($date) || ! AttendanceDates::validDate($date) || $date < '1000-01-01' || $date > $today) {
            throw new DomainException('Enter today’s date or an earlier date.');
        }
        return $date;
    }

    private function scope(array $record): array
    {
        return array_intersect_key($record, array_flip(['tenant_id', 'company_id']));
    }

    private function remember(array $claim, int $actor, string $action, string $reason, ?array $before = null, ?int $item = null): void
    {
        $scope = $this->scope($claim);
        $this->events->append($scope + [
            'claim_id' => $claim['id'], 'actor_id' => $actor, 'status' => $claim['status'], 'revision' => $claim['revision'],
            'action' => $action, 'reason' => $reason, 'item_id' => $item, 'created_at' => Administration::now(),
        ]);
        $safe = array_flip(['status', 'revision', 'employee_id', 'payroll_input_id']);
        $this->admin->record($actor, 'expense_claim.' . $action, (int) $claim['id'], $scope + ['branch_id' => $claim['branch_id']],
            $before === null ? null : array_intersect_key($before, $safe), array_intersect_key($claim, $safe));
    }
}
