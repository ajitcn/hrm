<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class PayrollFinalRuns
{
    public const PREPARE = 'payroll_run_prepare';
    public const APPROVE = 'payroll_run_approve';
    public const PUBLISH = 'payroll_run_publish';
    public const SETTLE = 'payroll_run_settle';
    public const STATES = ['pending' => 'Awaiting approval', 'locked' => 'Locked', 'returned' => 'Returned', 'withdrawn' => 'Withdrawn'];
    private const GRANTS = [
        'locked' => self::APPROVE, 'returned' => self::APPROVE, 'withdrawn' => self::PREPARE,
        'publish' => self::PUBLISH, 'settle' => self::SETTLE,
    ];

    private PayrollFinalRunModel $runs;
    private PayrollRunSnapshot $snapshots;
    private EmployeeModel $employees;

    public function __construct(private BaseConnection $db)
    {
        $this->runs = new PayrollFinalRunModel($db);
        $this->snapshots = new PayrollRunSnapshot($db);
        $this->employees = new EmployeeModel($db);
    }

    public function submit(
        array $scope, int $draft, int $calculation, int $actor, string $key, string $expected, string $reason, DateTimeImmutable $now,
    ): int {
        $this->validateReason($reason);
        if (! preg_match('/\A[0-9a-f]{32}\z/', $key) || ! preg_match('/\A[0-9a-f]{64}\z/', $expected)) {
            throw new DomainException('Open the final payroll preview before submitting.');
        }
        $admin = new Administration($this->db);
        return $admin->write(function () use ($scope, $draft, $calculation, $actor, $key, $expected, $reason, $now, $admin): int {
            [$company] = $this->lock($scope, $actor, self::PREPARE);
            $prior = $this->runs->request($scope, $actor, $key);
            if ($prior !== null) {
                if ((int) $prior['calculation_id'] === $calculation && (int) $prior['draft_id'] === $draft
                    && hash_equals($prior['source_hash'], $expected) && $prior['prepare_reason'] === $reason) {
                    return (int) $prior['id'];
                }
                throw new DomainException('This submission form has already been used.');
            }
            $snapshot = $this->snapshots->build($scope, $company, $draft, $calculation, $actor, $now);
            $this->requireSeparateActor($scope, $actor, $snapshot);
            if (! hash_equals($expected, $this->snapshots->fingerprint($snapshot))) {
                throw new DomainException('The payroll inputs or statutory approvals changed. Reload the final preview.');
            }
            if ($this->runs->active($scope, $snapshot['month']) !== null) {
                throw new DomainException('There is already a pending or locked run for this payroll month.');
            }
            $id = (int) $this->runs->insert($scope + [
                'draft_id' => $draft, 'calculation_id' => $calculation, 'month_start' => $snapshot['month'],
                'state' => 'pending', 'active_slot' => 1, 'source_hash' => $expected, 'snapshot' => $this->snapshots->encode($snapshot),
                'prepared_by' => $actor, 'prepared_at' => Administration::now(), 'prepare_reason' => $reason, 'request_key' => $key,
            ]);
            $admin->record($actor, 'payroll_run.submitted', $id, $scope, null, ['month' => $snapshot['month'], 'state' => 'pending']);
            return $id;
        });
    }

    public function change(array $scope, int $id, int $actor, string $action, array $form, DateTimeImmutable $now): void
    {
        $reason = is_string($form['reason'] ?? null) ? trim($form['reason']) : '';
        $this->validateReason($reason);
        if (! isset(self::GRANTS[$action])) {
            throw new DomainException('Choose an available payroll action.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $id, $actor, $action, $form, $now, $reason, $admin): void {
            [$company, $permissions] = $this->lock($scope, $actor, self::GRANTS[$action]);
            $run = $this->runs->record($scope, $id);
            if ($run === null) {
                throw new DomainException('The final payroll run is unavailable.');
            }
            $snapshot = $this->snapshots->read($run);
            $this->requireSeparateActor($scope, $actor, $snapshot);
            if ($action === 'settle') {
                if (! $this->settle($scope, $run, $snapshot, $actor, $form, $reason, $now)) {
                    return;
                }
            } elseif ($action === 'publish') {
                if ($run['published_at'] !== null && (int) $run['published_by'] === $actor && $run['publish_reason'] === $reason) {
                    return;
                }
                $this->requireAction($run, $snapshot, $permissions, $actor, $action);
                $this->update($scope, $id, ['state' => 'locked', 'published_at' => null], [
                    'published_at' => Administration::now(), 'published_by' => $actor, 'publish_reason' => $reason,
                ]);
            } else {
                if ($run['state'] === $action && (int) $run['decided_by'] === $actor && $run['decision_reason'] === $reason) {
                    return;
                }
                $this->requireAction($run, $snapshot, $permissions, $actor, $action);
                if ($action === 'locked') {
                    if (! is_string($form['lock_selection'] ?? null)
                        || ! hash_equals($run['source_hash'], $form['lock_selection'])) {
                        throw new DomainException('Select all employees in the current payroll run before locking.');
                    }
                    $current = $this->snapshots->build($scope, $company, (int) $run['draft_id'], (int) $run['calculation_id'], $actor, $now);
                    if (! hash_equals($run['source_hash'], $this->snapshots->fingerprint($current))) {
                        throw new DomainException('The payroll sources changed after submission. Return this run and prepare a new one.');
                    }
                    (new PayrollFinalEmployeeModel($this->db))->addRoster($scope, $id, array_keys($current['people']));
                }
                $this->update($scope, $id, ['state' => 'pending'], [
                    'state' => $action, 'active_slot' => $action === 'locked' ? 1 : null,
                    'decided_by' => $actor, 'decided_at' => Administration::now(), 'decision_reason' => $reason,
                ]);
            }
            $admin->record($actor, 'payroll_run.' . $action, $id, $scope, ['state' => $run['state']], ['month' => $run['month_start'], 'action' => $action]);
        });
    }

    public function actions(array $run, array $snapshot, array $permissions, int $actor): array
    {
        $actions = [];
        $preparer = (int) $run['prepared_by'] === $actor;
        if ($run['state'] === 'pending') {
            $actions = $preparer ? ['withdrawn'] : ['locked', 'returned'];
        } elseif ($run['state'] === 'locked') {
            if ($run['published_at'] === null) {
                $actions[] = 'publish';
            }
            if ($run['settled_at'] === null && $snapshot['totals']['net'] > 0) {
                $actions[] = 'settle';
            }
        }
        return array_values(array_filter($actions, static fn (string $action): bool => in_array(self::GRANTS[$action], $permissions, true)));
    }

    public function requireSeparateActor(array $scope, int $actor, array $snapshot): void
    {
        $employee = $this->employees->idForAccount($scope, $actor);
        if ($employee !== null && isset($snapshot['people'][$employee])) {
            throw new DomainException('An administrator included in this payroll run cannot prepare, approve or release it.');
        }
    }

    private function lock(array $scope, int $actor, string $permission): array
    {
        $organizations = new OrganizationReadModel($this->db);
        // Serialize the run with attendance, statutory approvals and payslip writers.
        $organizations->lock($scope);
        $this->employees->lockOrganizationForPayroll($scope);
        $company = $organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
        $permissions = $company === null ? [] : AdminAccess::organizationAccess($actor, $company)['company'];
        if ($company === null || ! PayrollStatutoryPolicies::supportsCountry($company) || ! $this->runs->ready()
            || array_diff([...PayrollAttendanceReconciliation::PERMISSIONS, $permission], $permissions) !== []) {
            throw new DomainException('This action requires company-wide final payroll authority and the latest migrations.');
        }
        return [$company, $permissions];
    }

    private function settle(array $scope, array $run, array $snapshot, int $actor, array $form, string $reason, DateTimeImmutable $now): bool
    {
        $reference = strtoupper(trim(is_string($form['reference'] ?? null) ? $form['reference'] : ''));
        $date = is_string($form['paid_on'] ?? null) ? $form['paid_on'] : '';
        $amount = is_string($form['amount'] ?? null) ? trim($form['amount']) : '';
        $today = $now->setTimezone(new DateTimeZone($snapshot['timezone']))->format('Y-m-d');
        if (! preg_match('/\A[A-Z0-9][A-Z0-9._\/-]{0,99}\z/', $reference)
            || ! AttendanceDates::validDate($date) || $date > $today
            || ! preg_match('/\A(\d{1,14})(?:\.(\d{1,2}))?\z/', $amount, $parts)) {
            throw new DomainException('Enter the confirmed payment date, whole-run amount and an external reconciliation reference.');
        }
        $minor = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($run['state'] !== 'locked' || $minor <= 0 || $minor !== $snapshot['totals']['net']) {
            throw new DomainException('The confirmed amount must equal the locked net total.');
        }
        if ($run['settled_at'] !== null) {
            if ((int) $run['settled_by'] === $actor && $run['paid_on'] === $date && $run['payment_reference'] === $reference
                && $run['settle_reason'] === $reason) {
                return false;
            }
            throw new DomainException('A settlement has already been recorded for this run.');
        }
        if ($this->runs->paymentReferenceExists($scope, $reference)) {
            throw new DomainException('This reconciliation reference is already recorded on another run.');
        }
        $this->update($scope, (int) $run['id'], ['state' => 'locked', 'settled_at' => null], [
            'settled_at' => Administration::now(), 'settled_by' => $actor, 'paid_on' => $date,
            'payment_reference' => $reference, 'settle_reason' => $reason,
        ]);
        return true;
    }

    private function requireAction(array $run, array $snapshot, array $permissions, int $actor, string $action): void
    {
        if (! in_array($action, $this->actions($run, $snapshot, $permissions, $actor), true)) {
            throw new DomainException('This action is unavailable. Payroll approval requires a reviewer other than the preparer.');
        }
    }

    private function update(array $scope, int $id, array $expected, array $changes): void
    {
        if (! $this->runs->change($scope, $id, $expected, $changes)) {
            throw new DomainException('The payroll run changed. Reload it before continuing.');
        }
    }

    private function validateReason(string $reason): void
    {
        if (trim($reason) === '' || mb_strlen($reason) > 250) {
            throw new DomainException('Enter a reason of up to 250 characters.');
        }
    }
}
