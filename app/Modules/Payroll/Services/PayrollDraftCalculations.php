<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Services\AttendanceMonthReview;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollAttendanceEventModel;
use App\Modules\Payroll\Models\PayrollAttendanceSheetModel;
use App\Modules\Payroll\Models\PayrollDraftCalculationModel;
use App\Modules\Payroll\Models\PayrollDraftRunModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DomainException;

final class PayrollDraftCalculations
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function preview(array $scope, array $company, array $draft, int $actor, DateTimeImmutable $now): array
    {
        $runs = new PayrollDraftRuns($this->db);
        $record = $runs->read($draft);
        if ((new PayrollFinalRunModel($this->db))->locked($scope, $record['month'])) {
            throw new DomainException('Final payroll is locked for this month. Use its locked run or record an adjustment in a later period.');
        }
        $sheet = (new PayrollAttendanceSheetModel($this->db))->lockedForMonth($scope, $record['month']);
        if ($sheet === null) {
            throw new DomainException('Reconcile and lock the attendance month before calculating draft earnings.');
        }
        $event = (new PayrollAttendanceEventModel($this->db))->lockedVersion($scope, (int) $sheet['id'], (int) $sheet['version']);
        $lock = $event === null ? null : json_decode($event['payload'], true, flags: JSON_THROW_ON_ERROR);
        if (($lock['format'] ?? null) !== 1 || ($lock['month'] ?? null) !== $record['month']
            || ($lock['draft_id'] ?? null) !== (int) $sheet['draft_id']) {
            throw new DomainException('The current payroll attendance lock is unavailable.');
        }
        $lockedDraft = (new PayrollDraftRunModel($this->db))->record($scope, (int) $sheet['draft_id']);
        if ($lockedDraft === null) {
            throw new DomainException('The payroll draft used for the attendance lock is unavailable.');
        }
        $lockedRoster = PayrollAttendanceEvidence::roster($runs->read($lockedDraft)['people']);
        if ($lockedRoster !== PayrollAttendanceEvidence::roster($record['people'])
            || array_keys($lock['lines']) !== array_keys($record['people'])) {
            throw new DomainException('The attendance lock covers a different employee roster. Reconcile the current draft.');
        }

        $month = AttendanceMonthReview::start(substr($record['month'], 0, 7), $company['timezone']);
        $current = $runs->preview($scope, $company, $month);
        $evidence = (new PayrollAttendanceEvidence($this->db))->assess($scope, $company, $record, $actor, $now, $current);
        if ($evidence['block'] !== null || $lock['timezone'] !== $evidence['timezone'] || $lock['branches'] !== $evidence['branches']) {
            throw new DomainException('Attendance or its review changed after the lock. Reconcile and lock the period again.');
        }
        if ($record['currency'] !== $current['currency'] || $this->earningsInputs($record) !== $this->earningsInputs($current)) {
            throw new DomainException('Salary versions or one-time inputs changed. Capture a draft with the current payroll inputs.');
        }
        $plans = array_column($record['people'], 'planDeductions', 'id');
        if ($plans !== array_column($current['people'], 'planDeductions', 'id')) {
            throw new DomainException('Approved deduction plans changed. Capture a draft with the current payroll inputs.');
        }
        if (($record['statutory'] ?? []) !== ($current['statutory'] ?? [])) {
            throw new DomainException('Approved statutory policy versions changed. Capture a draft with the current policy versions.');
        }

        $result = (new PayrollGrossCalculator())->calculate($record['people'], $lock['lines'], $month, $record['currency']);
        $snapshot = [
            'formula' => $plans === [] ? PayrollGrossCalculator::VERSION : PayrollGrossCalculator::SCHEDULED_DEDUCTION_VERSION,
            'draftId' => (int) $draft['id'], 'draftHash' => $draft['source_hash'],
            'attendanceId' => (int) $event['id'], 'attendanceVersion' => (int) $event['version'], 'attendanceDraftId' => (int) $sheet['draft_id'],
            'scope' => ['tenant' => (int) $scope['tenant_id'], 'company' => (int) $scope['company_id']],
            'month' => $record['month'], 'timezone' => $record['timezone'], 'currency' => $record['currency'],
        ] + $result;
        if (isset($record['statutory'])) {
            $snapshot['statutory'] = $record['statutory'];
        }
        return $snapshot;
    }

    public function save(array $scope, int $draftId, int $actor, string $expectedHash, string $reason, DateTimeImmutable $now): int
    {
        if (preg_match('/\A[0-9a-f]{64}\z/', $expectedHash) !== 1 || $reason === '' || mb_strlen($reason) > 250) {
            throw new DomainException('Review the calculation preview and enter a reason of up to 250 characters.');
        }
        $admin = new Administration($this->db);
        $organizations = new OrganizationReadModel($this->db);
        $model = new PayrollDraftCalculationModel($this->db);
        return $admin->write(function () use ($scope, $draftId, $actor, $expectedHash, $reason, $now, $admin, $organizations, $model): int {
            // Revalidate current payroll and attendance sources under the same locks used by their writers.
            $organizations->lock($scope);
            (new EmployeeModel($this->db))->lockOrganizationForPayroll($scope);
            $company = $organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
            $permissions = $company === null ? [] : AdminAccess::organizationAccess($actor, $company)['company'];
            if (array_diff(PayrollAttendanceReconciliation::PERMISSIONS, $permissions) !== []) {
                throw new DomainException('Company-wide employee, payroll, attendance and leave access is required.');
            }
            $draft = (new PayrollDraftRunModel($this->db))->record($scope, $draftId);
            if ($draft === null || ! $this->db->tableExists('hr_payroll_calculation_drafts')) {
                throw new DomainException('The payroll draft is unavailable or local migrations are pending.');
            }
            $preview = $this->preview($scope, $company, $draft, $actor, $now);
            if ($preview['counts']['blocked'] > 0 || $preview['counts']['calculated'] === 0) {
                throw new DomainException('Resolve the flagged employee inputs before saving the calculation.');
            }
            $json = $this->encode($preview);
            if (! hash_equals($expectedHash, hash('sha256', $json))) {
                throw new DomainException('The calculation preview changed. Reload it before saving.');
            }
            $existing = $model->forSources($scope, $draftId, $preview['attendanceId'], $preview['formula']);
            if ($existing !== null) {
                if (! hash_equals($existing['source_hash'], $expectedHash)) {
                    throw new DomainException('A different calculation already exists for these source versions.');
                }
                return (int) $existing['id'];
            }

            $id = $model->insert($scope + [
                'draft_id' => $draftId, 'attendance_event_id' => $preview['attendanceId'], 'formula_version' => $preview['formula'],
                'source_hash' => $expectedHash, 'snapshot' => $json, 'prepared_by' => $actor, 'reason' => $reason, 'recorded_at' => Administration::now(),
            ]);
            $admin->record($actor, 'payroll_calculation.draft_saved', (int) $id, $scope, null, [
                'draft_id' => $draftId, 'attendance_event_id' => $preview['attendanceId'], 'formula' => $preview['formula'],
                'employee_count' => $preview['counts']['calculated'],
            ]);
            return (int) $id;
        });
    }

    public function read(array $record): array
    {
        if (! hash_equals($record['source_hash'], hash('sha256', $record['snapshot']))) {
            throw new DomainException('The saved calculation could not be verified.');
        }
        $data = json_decode($record['snapshot'], true, flags: JSON_THROW_ON_ERROR);
        if (($data['draftId'] ?? null) !== (int) $record['draft_id'] || ($data['attendanceId'] ?? null) !== (int) $record['attendance_event_id']
            || ($data['formula'] ?? null) !== $record['formula_version']
            || ($data['scope'] ?? null) !== ['tenant' => (int) $record['tenant_id'], 'company' => (int) $record['company_id']]) {
            throw new DomainException('The saved calculation has an invalid source reference.');
        }
        return $data;
    }

    public function fingerprint(array $preview): string
    {
        return hash('sha256', $this->encode($preview));
    }

    private function earningsInputs(array $snapshot): array
    {
        return array_map(static fn (array $person): array => [
            'salary' => $person['salary'], 'oneTime' => $person['oneTime'], 'ptGroup' => $person['ptGroup'] ?? null,
        ], $snapshot['people']);
    }

    private function encode(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
