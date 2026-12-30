<?php

namespace App\Modules\Payroll\Services;

use App\Libraries\RecordQuery;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\EmployeePayslipModel;
use App\Modules\Payroll\Models\PayrollDraftCalculationModel;
use App\Modules\Payroll\Models\PayrollDraftRunModel;
use App\Modules\Payroll\Models\PayrollStatutoryReconciliationModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DomainException;

final class PayrollStatutoryReconciliation
{
    public const PREPARE = 'payroll_statutory_reconcile';
    public const REVIEW = 'payroll_statutory_amount_review';
    public const STATES = [
        'missing' => 'Needs amounts', 'blocked' => 'Needs policy review', 'pending' => 'Awaiting review',
        'approved' => 'Approved', 'returned' => 'Returned', 'withdrawn' => 'Withdrawn', 'voided' => 'Voided',
    ];
    public const DECISIONS = [
        'approved' => 'Approve amounts', 'returned' => 'Return for changes', 'withdrawn' => 'Withdraw submission', 'voided' => 'Void approval',
    ];

    private PayrollStatutoryReconciliationModel $entries;
    private PayrollDraftCalculations $calculations;
    private PayrollStatutoryAmounts $amounts;

    public function __construct(private BaseConnection $db)
    {
        $this->entries = new PayrollStatutoryReconciliationModel($db);
        $this->calculations = new PayrollDraftCalculations($db);
        $this->amounts = new PayrollStatutoryAmounts();
    }

    public function context(array $scope, int $draftId, int $calculationId): array
    {
        $draft = (new PayrollDraftRunModel($this->db))->record($scope, $draftId);
        $saved = (new PayrollDraftCalculationModel($this->db))->record($scope, $draftId, $calculationId);
        if ($draft === null || $saved === null) {
            throw new DomainException('This saved payroll calculation is unavailable.');
        }
        $calculation = $this->calculations->read($saved);
        $source = (new PayrollDraftRuns($this->db))->read($draft);
        if (($calculation['draftHash'] ?? null) !== $draft['source_hash'] || $calculation['month'] !== $source['month']
            || $calculation['currency'] !== 'INR' || ! isset($calculation['totals']['beforeStatutory'])) {
            throw new DomainException('Use an INR payroll calculation with a saved balance before statutory deductions.');
        }
        return compact('draft', 'saved', 'calculation', 'source');
    }

    public function requireCurrent(array $scope, array $company, array $context, int $actor, DateTimeImmutable $now): void
    {
        $preview = $this->calculations->preview($scope, $company, $context['draft'], $actor, $now);
        if (! hash_equals($context['saved']['source_hash'], $this->calculations->fingerprint($preview))) {
            throw new DomainException('The payroll calculation has changed. Open a current saved calculation.');
        }
    }

    public function subject(array $context, int $employee): array
    {
        $row = $context['calculation']['rows']["employee:$employee"] ?? [];
        if (($row['state'] ?? null) !== 'calculated' || ! isset($row['totals']['beforeStatutory'])) {
            throw new DomainException('The employee has no calculated balance in this saved payroll draft.');
        }
        return $row;
    }

    public function filed(array $employee, string $month): bool
    {
        $payslip = (new EmployeePayslipModel($this->db))->latestForMonth($employee, $month);
        return in_array($payslip['state'] ?? null, ['pending', 'published'], true);
    }

    public function actions(?array $entry, int $actor, array $permissions, bool $editable): array
    {
        $state = $entry['state'] ?? 'missing';
        $preparer = (int) ($entry['preparer_id'] ?? 0) === $actor;
        $canPrepare = in_array(self::PREPARE, $permissions, true);
        $canReview = in_array(self::REVIEW, $permissions, true)
            && (! $preparer || ($canPrepare && AdminAccess::hasCompanyHrAuthority($actor, $entry)));
        return match (true) {
            $state === 'pending' && $preparer && $canReview && $editable => ['approved', 'withdrawn'],
            $state === 'pending' && $preparer && $canPrepare => ['withdrawn'],
            $state === 'pending' && $canReview => $editable ? ['approved', 'returned'] : ['returned'],
            $state === 'approved' && $canReview && $editable => ['voided'],
            in_array($state, ['missing', 'returned', 'withdrawn', 'voided'], true) && $editable && $canPrepare => ['submit'],
            default => [],
        };
    }

    public function submit(array $scope, int $draftId, int $calculationId, int $employee, int $actor, array $form, DateTimeImmutable $now): int
    {
        $key = $this->text($form['request_key'] ?? null);
        $reference = $this->text($form['reference'] ?? null);
        $values = $form['amounts'] ?? [];
        $automatic = $form['automatic'] ?? [];
        $priorId = $form['previous_id'] ?? null;
        $prior = $priorId === '0' ? 0 : RecordQuery::positiveId($priorId);
        if (! preg_match('/\A[0-9a-f]{32}\z/', $key) || $reference === '' || mb_strlen($reference) > 250 || $prior === null
            || ! is_array($values) || ! is_array($automatic)) {
            throw new DomainException('Review the amounts and provide an external reconciliation reference.');
        }
        $admin = new Administration($this->db);
        return $admin->write(function () use ($scope, $draftId, $calculationId, $employee, $actor, $values, $automatic, $now, $key, $reference, $prior, $admin, $form): int {
            [$company, $subject, $permissions] = $this->lockAccess($scope, $employee, $actor, self::PREPARE);
            $choice = PayrollSubmission::choice($form, PayrollSubmission::allowed($scope, $actor, $permissions, self::REVIEW));
            $context = $this->context($scope, $draftId, $calculationId);
            $row = $this->subject($context, $employee);
            $schemes = $this->amounts->requirements($context['source'], $context['calculation'], $employee);
            $lines = $this->amounts->amounts(
                $schemes, $values, $row['totals']['beforeStatutory'], $automatic, $row['totals']['gross'], $context['calculation']['month'],
            );
            $existing = $this->entries->request($scope, $calculationId, $actor, $key);
            if ($existing !== null) {
                if ($choice['state'] === 'approved' && ($existing['state'] !== 'approved'
                    || (int) $existing['decision_by'] !== $actor || $existing['decision_reason'] !== $choice['reason'])) {
                    throw new DomainException('This reconciliation already exists. Review its current state.');
                }
                if ((int) $existing['employee_id'] === $employee && $existing['source_reference'] === $reference
                    && $this->amounts->lines($existing) === $lines) {
                    return (int) $existing['id'];
                }
                throw new DomainException('This form has already been submitted. Open a new form for different amounts.');
            }
            $latest = $this->entries->latest($scope, $calculationId, $employee);
            if ($prior !== (int) ($latest['id'] ?? 0) || ! in_array('submit', $this->actions($latest, $actor, $permissions, true), true)) {
                throw new DomainException('The reconciliation changed. Reload the employee record before continuing.');
            }
            $this->ensureEditable($scope, $company, $context, $subject, $actor, $now);
            $record = [
                'employee_id' => $employee, 'calculation_id' => $calculationId, 'revision' => (int) ($latest['revision'] ?? 0) + 1,
                'state' => 'pending', 'amounts' => json_encode($lines, JSON_THROW_ON_ERROR), 'source_reference' => $reference,
                'request_key' => $key, 'preparer_id' => $actor, 'prepared_at' => Administration::now(),
            ];
            $id = (int) $this->entries->insert($scope + $record);
            $admin->record($actor, 'payroll_statutory_amounts.submitted', $id, $scope + ['branch_id' => $row['branchId']],
                $latest === null ? null : $this->audit($latest), $this->audit($record));
            if ($choice['state'] === 'approved') {
                $this->decide($scope, $draftId, $calculationId, $employee, $actor, [
                    'entry_id' => (string) $id, 'action' => 'approved', 'reason' => $choice['reason'],
                ], $now);
            }
            return $id;
        });
    }

    public function decide(array $scope, int $draftId, int $calculationId, int $employee, int $actor, array $form, DateTimeImmutable $now): void
    {
        $target = $this->text($form['action'] ?? null);
        $id = RecordQuery::positiveId($form['entry_id'] ?? null);
        $reason = $this->text($form['reason'] ?? null);
        if (! isset(self::DECISIONS[$target]) || $id === null || $reason === '' || mb_strlen($reason) > 250) {
            throw new DomainException('Choose a decision and enter a reason of up to 250 characters.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $draftId, $calculationId, $employee, $actor, $now, $target, $id, $reason, $admin): void {
            [$company, $subject, $permissions] = $this->lockAccess($scope, $employee, $actor, $target === 'withdrawn' ? self::PREPARE : self::REVIEW);
            $context = $this->context($scope, $draftId, $calculationId);
            $row = $this->subject($context, $employee);
            $entry = $this->entries->latest($scope, $calculationId, $employee);
            if ($entry === null || (int) $entry['id'] !== $id) {
                throw new DomainException('Reload the employee record to act on its latest revision.');
            }
            $void = $target === 'voided';
            $actorField = $void ? 'voided_by' : 'decision_by';
            $reasonField = $void ? 'void_reason' : 'decision_reason';
            if ($entry['state'] === $target && (int) $entry[$actorField] === $actor && $entry[$reasonField] === $reason) {
                return;
            }
            if (! in_array($target, $this->actions($entry, $actor, $permissions, true), true)) {
                throw new DomainException('This decision requires statutory reconciliation access for the current revision.');
            }
            if (in_array($target, ['approved', 'voided'], true)) {
                $this->ensureEditable($scope, $company, $context, $subject, $actor, $now);
            }
            $changes = [
                'state' => $target, $actorField => $actor, $reasonField => $reason,
                ($void ? 'voided_at' : 'decision_at') => Administration::now(),
            ];
            if (! $this->entries->decide($scope, $calculationId, $entry, $changes)) {
                throw new DomainException('The reconciliation changed before this decision was saved.');
            }
            $admin->record($actor, 'payroll_statutory_amounts.' . $target, $id, $scope + ['branch_id' => $row['branchId']],
                $this->audit($entry), $this->audit($changes + $entry) + [
                    'self_approved' => $target === 'approved' && (int) $entry['preparer_id'] === $actor,
                ]);
        });
    }

    private function lockAccess(array $scope, int $employee, int $actor, string $permission): array
    {
        // Match draft capture lock order and share the employee locks used by payslip writers.
        $organizations = new OrganizationReadModel($this->db);
        $organizations->lock($scope);
        $employees = new EmployeeModel($this->db);
        $employees->lockOrganizationForPayroll($scope);
        $company = $organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
        $permissions = $company === null ? [] : AdminAccess::organizationAccess($actor, $company)['company'];
        if ($company === null || ! PayrollStatutoryPolicies::supports($company) || ! $this->entries->ready()
            || array_diff([...PayrollAttendanceReconciliation::PERMISSIONS, $permission], $permissions) !== []) {
            throw new DomainException('This action requires company-wide payroll reconciliation access and the latest migrations.');
        }
        $subject = $employees->requireInOrganization($scope, $employee);
        if ((int) $subject['user_id'] === $actor) {
            throw new DomainException('Ask another authorized payroll administrator to manage your reconciliation.');
        }
        return [$company, $subject, $permissions];
    }

    private function ensureEditable(array $scope, array $company, array $context, array $employee, int $actor, DateTimeImmutable $now): void
    {
        if ($this->filed($employee, $context['calculation']['month'])) {
            throw new DomainException('A payslip is already under review or published for this employee and month.');
        }
        $this->requireCurrent($scope, $company, $context, $actor, $now);
    }

    private function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private function audit(array $entry): array
    {
        // Keep financial values, references and private review reasons in the reconciliation record.
        return array_intersect_key($entry, array_flip(['employee_id', 'calculation_id', 'revision', 'state']));
    }
}
