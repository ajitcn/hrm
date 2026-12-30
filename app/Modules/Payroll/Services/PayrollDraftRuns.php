<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Models\AttendanceMonthReviewModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollDraftRunModel;
use App\Modules\Payroll\Models\PayrollApplicabilityModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Models\PayrollInputModel;
use App\Modules\Payroll\Models\PayrollPreparationModel;
use App\Modules\Payroll\Models\PayrollStatutoryPolicyModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class PayrollDraftRuns
{
    public const PERMISSIONS = ['employees', 'payroll_inputs', 'attendance'];

    private const FORMAT = 1;

    public function __construct(private BaseConnection $db)
    {
    }

    public function storageReady(): bool
    {
        return $this->db->tableExists('hr_payroll_draft_runs') && $this->db->tableExists('hr_payroll_inputs')
            && $this->db->tableExists('hr_attendance_month_reviews');
    }

    public function preview(array $scope, array $company, DateTimeImmutable $month): array
    {
        $day = $month->format('Y-m-d');
        $variable = [];
        foreach ((new PayrollInputModel($this->db))->monthEvidence($scope, $day) as $input) {
            $approved = $input['state'] === 'approved';
            $evidence = [
                'id' => (int) $input['id'], 'revision' => (int) $input['revision'], 'branchId' => (int) $input['branch_id'],
                'state' => $input['state'], 'category' => $input['category'], 'reference' => $input['reference'],
                'currency' => $input['currency'], 'amount' => $approved ? (int) $input['amount_minor'] : null,
            ];
            if ($input['advance_id'] !== null) {
                $evidence['advanceId'] = (int) $input['advance_id'];
            }
            if ($input['adjusted_run_id'] !== null) {
                $evidence['adjustedRunId'] = (int) $input['adjusted_run_id'];
            }
            $variable[(int) $input['employee_id']][] = $evidence;
        }
        $prep = new PayrollPreparation(new PayrollPreparationModel($this->db));
        $people = [];
        $ptGroups = [];
        $defaults = PayrollStatutoryPolicies::supports($company)
            ? PayrollApplicability::values((new PayrollApplicabilityModel($this->db))->defaultsForMonth($scope, $day))
            : null;
        foreach ($prep->employees($scope, null, $month, $company['currency'], $variable) as $person) {
            $key = $person['record_type'] . ':' . $person['id'];
            $items = $person['isDraft'] ? [] : ($variable[(int) $person['id']] ?? []);
            $people[$key] = $this->person($person, $items, $company['currency']);
            if ($defaults !== null && isset($people[$key]['salary']['profile'])) {
                $rules = SalaryDeductions::resolve(
                    PayrollApplicability::values($person['salary']), $defaults, (int) $person['branch_id'],
                );
                // Preserve the original fixed PT snapshot shape for previously captured runs.
                if (($rules['pt']['basis'] ?? null) === 'fixed') {
                    $people[$key]['salary']['profile']['ptMinor'] = $rules['pt']['value'];
                    unset($rules['pt']);
                }
                if ($rules) {
                    $people[$key]['salary']['profile']['deductions'] = $rules;
                }
            }
            $ptGroups[$key] = $person['ptGroup'];
        }
        ksort($people);

        $branches = array_column((new OrganizationReadModel($this->db))->branches($scope), null, 'id');
        $receipts = (new AttendanceMonthReviewModel($this->db))->latestForBranches($scope, array_keys($branches), $day);
        $attendance = [];
        foreach ($branches as $id => $branch) {
            $receipt = $receipts[$id] ?? null;
            $attendance[$id] = [
                'id' => (int) $id, 'name' => $branch['name'], 'timezone' => $branch['timezone'],
                'archived' => $branch['archived_at'] !== null, 'receiptId' => $receipt === null ? null : (int) $receipt['id'],
                'state' => $receipt['state'] ?? null, 'revision' => $receipt === null ? null : (int) $receipt['revision'],
                'recordedAt' => $receipt['recorded_at'] ?? null, 'reviewTimezone' => $receipt['timezone'] ?? null,
            ];
        }
        ksort($attendance);

        $snapshot = [
            'format' => self::FORMAT, 'scope' => ['tenant' => (int) $scope['tenant_id'], 'company' => (int) $scope['company_id']],
            'month' => $day, 'currency' => $company['currency'], 'timezone' => $company['timezone'],
            'people' => $people, 'attendance' => $attendance,
        ];
        $policies = new PayrollStatutoryPolicyModel($this->db);
        if (PayrollStatutoryPolicies::supportsCountry($company) && $policies->ready()) {
            $approved = $policies->effective($scope, $day, array_values(array_unique(array_column($people, 'branchId'))), country: $company['country']);
            if ($approved !== []) {
                $snapshot['statutory'] = $approved;
                // Capture only the classification required by a split PT schedule.
                foreach ($people as $key => $person) {
                    if (isset($approved['pt:' . $person['branchId']]['formula']['womenBands'])
                        && ($person['salary']['profile']['applicability']['pt'] ?? '') === 'yes') {
                        $snapshot['people'][$key]['ptGroup'] = $ptGroups[$key];
                    }
                }
            }
        }
        return $snapshot;
    }

    public function capture(array $scope, int $actor, string $period, string $key, string $expectedHash, string $reason): int
    {
        if (preg_match('/\A[0-9a-f]{32}\z/', $key) !== 1 || preg_match('/\A[0-9a-f]{64}\z/', $expectedHash) !== 1
            || $reason === '' || mb_strlen($reason) > 250) {
            throw new DomainException('Reload the preview and enter a capture reason of up to 250 characters.');
        }
        $admin = new Administration($this->db);
        $organizations = new OrganizationReadModel($this->db);
        $model = new PayrollDraftRunModel($this->db);

        return $admin->write(function () use ($scope, $actor, $period, $key, $expectedHash, $reason, $admin, $organizations, $model): int {
            // Match input and attendance writers' company-first order, then prevent concurrent employee changes during capture.
            $organizations->lock($scope);
            (new EmployeeModel($this->db))->lockOrganizationForPayroll($scope);
            $company = $organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
            $permissions = $company === null ? [] : AdminAccess::organizationAccess($actor, $company)['company'];
            if (array_diff(self::PERMISSIONS, $permissions) !== []) {
                throw new DomainException('Company-wide payroll, employee and attendance access is required.');
            }
            $month = PayrollPreparation::month($period, new DateTimeZone($company['timezone']));
            if ($month === null || ! $this->storageReady()) {
                throw new DomainException('Choose a valid month and apply the payroll migrations.');
            }

            $day = $month->format('Y-m-d');
            $retry = $model->byRequest($scope, $actor, $key);
            if ($retry !== null) {
                if (isset($retry['removed_at'])) {
                    throw new DomainException('This draft was removed. Reload payroll to prepare a new draft.');
                }
                if ($retry['month_start'] === $day && hash_equals($retry['source_hash'], $expectedHash) && $retry['reason'] === $reason) {
                    return (int) $retry['id'];
                }
                throw new DomainException('This capture form has already been used. Reload the preview.');
            }

            if ((new PayrollFinalRunModel($this->db))->locked($scope, $day)) {
                throw new DomainException('Final payroll is already locked for this month.');
            }
            $source = $this->preview($scope, $company, $month);
            if ($source['people'] === [] || ! hash_equals($this->hash($source), $expectedHash)) {
                throw new DomainException('The payroll inputs changed or the month has no employee records. Reload the preview.');
            }
            $latest = $model->latest($scope, $day);
            if ($latest !== null && hash_equals($latest['source_hash'], $expectedHash)) {
                return (int) $latest['id'];
            }

            $revision = $model->nextRevision($scope, $day);
            $id = $model->insert($scope + [
                'month_start' => $day, 'revision' => $revision, 'prepared_by' => $actor, 'request_key' => $key,
                'source_hash' => $expectedHash, 'snapshot' => $this->encode($source), 'reason' => $reason, 'recorded_at' => Administration::now(),
            ]);
            $admin->record($actor, 'payroll_draft.captured', (int) $id, $scope, null, [
                'month_start' => $day, 'revision' => $revision, 'employees' => count($source['people']), 'format' => self::FORMAT,
            ]);
            return (int) $id;
        });
    }

    public function hash(array $snapshot): string
    {
        return hash('sha256', $this->encode($snapshot));
    }

    public function read(array $record): array
    {
        if (! hash_equals($record['source_hash'], hash('sha256', $record['snapshot']))) {
            throw new DomainException('The captured payroll draft could not be verified.');
        }
        $snapshot = json_decode($record['snapshot'], true, flags: JSON_THROW_ON_ERROR);
        if (($snapshot['format'] ?? null) !== self::FORMAT || ($snapshot['month'] ?? null) !== $record['month_start']
            || ($snapshot['scope']['company'] ?? null) !== (int) $record['company_id']
            || ($snapshot['scope']['tenant'] ?? null) !== (int) $record['tenant_id']) {
            throw new DomainException('This payroll draft uses an unsupported snapshot format.');
        }
        return $snapshot;
    }

    private function person(array $person, array $items, string $currency): array
    {
        $checks = $person['flags'];
        $pending = 0;
        foreach ($items as $item) {
            if ($item['state'] !== 'approved') {
                $pending++;
            } elseif ($item['currency'] !== $currency && ! in_array('Approved input currency differs', $checks, true)) {
                $checks[] = 'Approved input currency differs';
            }
        }
        if ($pending > 0) {
            $checks[] = 'One-time inputs need review';
        }
        $salary = $this->salary($person['salary']);
        if (($salary['profile'] ?? null) !== null) {
            $components = $salary['profile']['components'];
            if (count($components) !== count(EmployeePayrollProfiles::COMPONENTS) || array_sum($components) !== $salary['amount']) {
                $checks[] = 'Salary components need reconciliation';
            }
        }
        $row = [
            'id' => (int) $person['id'], 'draft' => $person['isDraft'], 'name' => $person['name'], 'number' => $person['number'],
            'branchId' => (int) $person['branch_id'], 'branch' => $person['branch_name'], 'joined' => $person['joined'],
            'active' => (bool) $person['active'], 'lifecycle' => $person['lifecycle'], 'salary' => $salary, 'oneTime' => $items,
            'draftDeductions' => $this->amounts($person['deductions']), 'advances' => $this->amounts($person['advances']),
            'checks' => $checks,
        ];
        if ($person['approvedPlans'] !== []) {
            $row['planDeductions'] = $person['approvedPlans'];
        }
        return $row;
    }

    private function salary(?array $salary): ?array
    {
        if ($salary === null) {
            return null;
        }
        $profile = null;
        if (isset($salary['profile_id'])) {
            $components = (array) json_decode($salary['components'], true);
            $components = array_filter(array_intersect_key($components, EmployeePayrollProfiles::COMPONENTS), 'is_int');
            $applicability = (array) json_decode($salary['applicability'], true);
            $applicability = array_filter(array_intersect_key($applicability, EmployeePayrollProfiles::APPLICABILITY),
                static fn ($value): bool => in_array($value, ['yes', 'no', ''], true));
            ksort($components);
            ksort($applicability);
            $profile = ['id' => (int) $salary['profile_id'], 'components' => $components, 'applicability' => $applicability];
        }
        return [
            'id' => isset($salary['salary_id']) ? (int) $salary['salary_id'] : null, 'month' => $salary['effective_month'],
            'amount' => (int) $salary['monthly_minor'], 'currency' => $salary['currency'], 'profile' => $profile,
        ];
    }

    private function amounts(array $rows): array
    {
        $amounts = [];
        foreach ($rows as $row) {
            $amounts[$row['currency']] = ['amount' => (int) $row['amount_minor'], 'count' => (int) $row['record_count']];
        }
        ksort($amounts);
        return $amounts;
    }

    private function encode(array $snapshot): string
    {
        return json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }
}
