<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\BangladeshPayrollModel;
use App\Modules\Payroll\Models\PayrollAttendanceSheetModel;
use App\Modules\Payroll\Models\PayrollDraftCalculationModel;
use App\Modules\Payroll\Models\PayrollDraftRunModel;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DomainException;

final class BangladeshPayroll
{
    private BangladeshPayrollModel $workpapers;
    private PayrollDraftCalculations $calculations;

    public function __construct(private BaseConnection $db)
    {
        $this->workpapers = new BangladeshPayrollModel($db);
        $this->calculations = new PayrollDraftCalculations($db);
    }

    public static function supports(array $company): bool
    {
        return $company['country'] === 'BD' && $company['currency'] === 'BDT';
    }

    public function context(array $scope, int $draftId, int $calculationId): array
    {
        $draft = (new PayrollDraftRunModel($this->db))->record($scope, $draftId);
        $saved = (new PayrollDraftCalculationModel($this->db))->record($scope, $draftId, $calculationId);
        if ($draft === null || $saved === null) {
            throw new DomainException('Saved payroll calculation unavailable.');
        }
        $snapshot = $this->calculations->read($saved);
        if ($snapshot['currency'] !== 'BDT' || ($snapshot['draftHash'] ?? null) !== $draft['source_hash']
            || ! isset($snapshot['totals']['beforeStatutory'])) {
            throw new DomainException('Open a saved BDT gross calculation that includes the draft pay balance.');
        }
        return compact('draft', 'saved', 'snapshot');
    }

    public function subject(array $context, int $employee): array
    {
        $row = $context['snapshot']['rows']["employee:$employee"] ?? [];
        if (($row['state'] ?? null) !== 'calculated' || ! isset($row['totals']['beforeStatutory'])) {
            throw new DomainException('This employee has no calculated balance in this workpaper.');
        }
        return $row;
    }

    public function policy(array $context): ?array
    {
        return $context['snapshot']['statutory']['tds:company'] ?? null;
    }

    public function approvedEntries(array $scope, array $context, bool $requirePolicy = false): array
    {
        $entries = $this->workpapers->latestForCalculation($scope, (int) $context['saved']['id']);
        $policy = $this->policy($context);
        if ($requirePolicy && $policy === null) {
            throw new DomainException('Approve Bangladesh withholding policy and save a current BDT calculation before final payroll.');
        }
        $rows = [];
        foreach ($context['snapshot']['rows'] as $key => $person) {
            if ($person['state'] === 'excluded') {
                continue;
            }
            $employee = str_starts_with($key, 'employee:') ? (int) substr($key, 9) : 0;
            $entry = $entries[$employee] ?? null;
            if ($person['state'] !== 'calculated' || ($entry['state'] ?? null) !== 'approved'
                || ! hash_equals($context['saved']['source_hash'], $entry['calculation_hash'])
                || ($requirePolicy && (int) ($entry['policy_id'] ?? 0) !== (int) $policy['id'])) {
                throw new DomainException('Approve a current withholding workpaper for every included employee before using the payroll figures.');
            }
            $rows[$employee] = ['employee' => $person, 'workpaper' => $entry];
        }
        if ($rows === []) {
            throw new DomainException('There are no approved employees in this calculation.');
        }
        return $rows;
    }

    public function reconciliationRegister(array $scope, int $draft, int $calculation, int $actor, DateTimeImmutable $now): array
    {
        $admin = new Administration($this->db);
        $organizations = new OrganizationReadModel($this->db);
        return $admin->write(function () use ($scope, $draft, $calculation, $actor, $now, $admin, $organizations): array {
            $organizations->lock($scope);
            (new EmployeeModel($this->db))->lockOrganizationForPayroll($scope);
            $company = $organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
            $permissions = $company === null ? [] : AdminAccess::organizationAccess($actor, $company)['company'];
            if ($company === null || ! self::supports($company)
                || array_diff([...PayrollAttendanceReconciliation::PERMISSIONS, PayrollFinalRuns::SETTLE], $permissions) !== []) {
                throw new DomainException('Company-wide finance export access is required.');
            }
            $context = $this->context($scope, $draft, $calculation);
            $this->requireCurrent($scope, $company, $context, $actor, $now);
            $snapshot = $context['snapshot'];
            $rows = $this->approvedEntries($scope, $context);
            $admin->record($actor, 'payroll_bangladesh.register_exported', $calculation, $scope, null, [
                'month' => $snapshot['month'], 'employee_count' => count($rows), 'calculation_hash' => $context['saved']['source_hash'],
            ]);
            return ['month' => substr($snapshot['month'], 0, 7), 'rows' => $rows];
        });
    }

    public function change(array $scope, int $draft, int $calculation, int $employee, int $actor, array $form, DateTimeImmutable $now): void
    {
        $action = $form['decision'] ?? 'submit';
        if (! in_array($action, ['submit', 'approved', 'returned', 'voided'], true)) {
            throw new DomainException('Choose an available workpaper action.');
        }
        $admin = new Administration($this->db);
        $organizations = new OrganizationReadModel($this->db);
        $employees = new EmployeeModel($this->db);
        // Gross calculations and workpapers must observe the same locked payroll and employee sources.
        $admin->write(function () use ($scope, $draft, $calculation, $employee, $actor, $form, $now, $action, $admin, $organizations, $employees): void {
            $organizations->lock($scope);
            $employees->lockOrganizationForPayroll($scope);
            $company = $organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
            $permission = $action === 'submit' ? PayrollStatutoryReconciliation::PREPARE : PayrollStatutoryReconciliation::REVIEW;
            $permissions = $company === null ? [] : AdminAccess::organizationAccess($actor, $company)['company'];
            if ($company === null || ! self::supports($company)
                || array_diff([...PayrollAttendanceReconciliation::PERMISSIONS, $permission], $permissions) !== []) {
                throw new DomainException('Company-wide Bangladesh payroll workpaper access is required.');
            }
            $person = $employees->requireInOrganization($scope, $employee);
            if ((int) $person['user_id'] === $actor) {
                throw new DomainException('You cannot prepare or decide your own workpaper.');
            }
            $context = $this->context($scope, $draft, $calculation);
            $row = $this->subject($context, $employee);
            $current = $this->workpapers->latest($scope, $calculation, $employee);
            $branch = $scope + ['branch_id' => $row['branchId']];
            if ($action === 'submit') {
                $this->submit($branch, $company, $calculation, $employee, $actor, $form, $context, $row, $current, $now, $admin);
                return;
            }
            $id = WorkInput::id($form['entry_id'] ?? null, 'Reload the workpaper before continuing.');
            $reason = WorkInput::text($form['reason'] ?? null, 3, 160, 'Enter a reason of 3 to 160 characters.');
            if ($current === null || (int) $current['id'] !== $id || (int) $current['prepared_by'] === $actor) {
                throw new DomainException('A separate reviewer must act on the current workpaper.');
            }
            if ($current['state'] === $action && (int) $current['reviewed_by'] === $actor && $current['review_reason'] === $reason) {
                return;
            }
            if ($action === 'approved') {
                $this->requireCurrent($scope, $company, $context, $actor, $now);
            }
            if ($action === 'voided' && (new PayrollAttendanceSheetModel($this->db))->hasFiledPayslip($scope, $context['snapshot']['month'])) {
                throw new DomainException('This month has a locked payroll or filed payslip. Record a correction in an open period.');
            }
            $expected = $action === 'voided' ? 'approved' : 'pending';
            if ($current['state'] !== $expected || ! $this->workpapers->review($scope, $calculation, $employee, $id, $expected, [
                'state' => $action, 'reviewed_by' => $actor, 'reviewed_at' => Administration::now(), 'review_reason' => $reason,
            ])) {
                throw new DomainException('This workpaper changed. Reload it before continuing.');
            }
            $admin->record($actor, 'payroll_bangladesh.' . $action, $id, $branch, ['state' => $expected], ['state' => $action, 'reason' => $reason]);
        });
    }

    private function submit(
        array $branch,
        array $company,
        int $calculation,
        int $employee,
        int $actor,
        array $form,
        array $context,
        array $row,
        ?array $current,
        DateTimeImmutable $now,
        Administration $admin,
    ): void {
        $scope = array_intersect_key($branch, array_flip(['tenant_id', 'company_id']));
        $request = $form['request_key'] ?? null;
        $taxable = $this->money($form['taxable'] ?? null);
        $policy = $this->policy($context);
        $calculationBasis = $this->withholding($form, $policy, $context['snapshot']['month'], $row['totals']['gross']);
        $withholding = $calculationBasis['employee'];
        $before = $row['totals']['beforeStatutory'];
        $prior = filter_var($form['previous_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if (! is_string($request) || preg_match('/\A[a-f0-9]{32}\z/', $request) !== 1 || $prior === false
            || $withholding > $before || $withholding > $taxable) {
            throw new DomainException('The withholding must fit within taxable pay and the available draft balance.');
        }
        $data = [
            'calculation_id' => $calculation, 'employee_id' => $employee,
            'taxable_minor' => $taxable, 'withholding_minor' => $withholding, 'projected_net_minor' => $before - $withholding,
            'calculation_hash' => $context['saved']['source_hash'],
            'policy_reference' => $policy === null ? $this->reference($form['policy_reference'] ?? null) : 'Approved policy #' . $policy['id'],
            'evidence_reference' => $this->reference($form['evidence_reference'] ?? null),
            'policy_id' => $policy['id'] ?? null,
            'withholding_evidence' => ($calculationBasis['paymentDate'] ?? null) === null ? null : json_encode($calculationBasis, JSON_THROW_ON_ERROR),
        ];
        $existing = $this->workpapers->request($scope, $actor, $request);
        if ($existing !== null) {
            if (array_diff_assoc($data, array_intersect_key($existing, $data)) !== []) {
                throw new DomainException('Open a new form to submit different amounts.');
            }
            return;
        }
        if ($prior !== (int) ($current['id'] ?? 0) || in_array($current['state'] ?? '', ['pending', 'approved'], true)) {
            throw new DomainException('Resolve the current workpaper before starting a new revision.');
        }
        $this->requireCurrent($scope, $company, $context, $actor, $now);
        $revision = (int) ($current['revision'] ?? 0) + 1;
        $id = $this->workpapers->append($scope + $data + [
            'revision' => $revision, 'state' => 'pending', 'request_key' => $request,
            'prepared_by' => $actor, 'prepared_at' => Administration::now(),
        ]);
        $admin->record($actor, 'payroll_bangladesh.submitted', $id, $branch, null, [
            'revision' => $revision, 'calculation_id' => $calculation, 'employee_id' => $employee, 'state' => 'pending',
        ]);
    }

    public function requireCurrent(array $scope, array $company, array $context, int $actor, DateTimeImmutable $now): void
    {
        $preview = $this->calculations->preview($scope, $company, $context['draft'], $actor, $now);
        if (! hash_equals($context['saved']['source_hash'], $this->calculations->fingerprint($preview))) {
            throw new DomainException('The payroll calculation has changed. Open a current saved calculation.');
        }
    }

    private function withholding(array $form, ?array $policy, string $month, int $gross): array
    {
        $method = $form['method'] ?? 'manual';
        if (! in_array($method, ['manual', 'calculated'], true)) {
            throw new DomainException('Choose an available withholding method.');
        }
        if ($method === 'calculated') {
            if (! isset($policy['formula']) || $policy['coverage'] !== 'configured') {
                throw new DomainException('Capture an approved automatic withholding policy before calculating.');
            }
            if (($form['withholding'] ?? '') !== '') {
                throw new DomainException('Clear the manual withholding amount when calculating from the approved policy.');
            }
            return (new PayrollStatutoryFormula())->calculate('tds', $policy['formula'], $form, $gross, $month);
        }
        $amount = $this->money($form['withholding'] ?? null);
        if (($policy['coverage'] ?? null) === 'not_applicable' && $amount !== 0) {
            throw new DomainException('Enter zero withholding for a policy marked not applicable.');
        }
        $date = $form['payment_date'] ?? '';
        if ($policy !== null && (! is_string($date) || ! AttendanceDates::validDate($date))) {
            throw new DomainException('Enter the verified expected payment date.');
        }
        return ['employee' => $amount, 'paymentDate' => $policy === null ? null : $date, 'manual' => true];
    }

    private function money(mixed $value): int
    {
        if (! is_string($value) || preg_match('/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/', trim($value)) !== 1) {
            throw new DomainException('Enter a non-negative BDT amount with at most two decimal places.');
        }
        [$whole, $decimal] = array_pad(explode('.', trim($value), 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($decimal, 2, '0');
    }

    private function reference(mixed $value): string
    {
        $text = WorkInput::text($value, 3, 100, 'Enter a policy version and payroll evidence reference.');
        if (preg_match('/\A[A-Za-z0-9][A-Za-z0-9 ._\/-]{2,99}\z/', $text) !== 1) {
            throw new DomainException('Use an internal reference code with letters, numbers, spaces or punctuation such as a hyphen.');
        }
        return $text;
    }
}
