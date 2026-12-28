<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Models\EmployeeSensitiveRecordModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollFilingEventModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class PayrollFilingReports
{
    public const PERMISSION = 'payroll_statutory_filing';
    public const PORTALS = [
        'pf' => 'https://unifiedportal-emp.epfindia.gov.in/epfo/',
        'esi' => 'https://www.esic.gov.in/',
        'tds' => 'https://www.incometax.gov.in/iec/foportal/newformpage/forms/form138-um',
    ];

    public function __construct(private BaseConnection $db)
    {
    }

    public function prepare(array $scope, array $company, string $scheme, string $period, int $branch): array
    {
        $month = PayrollPreparation::month($period, new DateTimeZone($company['timezone']));
        if (BangladeshPayroll::supports($company)) {
            if ($month === null || $scheme !== 'tds') {
                throw new DomainException('Choose a Bangladesh withholding payment month.');
            }
            return $this->bangladesh($scope, $month);
        }
        if ($month === null || ! isset(PayrollStatutoryPolicies::SCHEMES[$scheme]) || ($scheme === 'pt' && $branch <= 0)) {
            throw new DomainException('Choose a scheme, valid period and, for professional tax, a branch.');
        }
        $runs = new PayrollFinalRunModel($this->db);
        if ($scheme === 'tds') {
            $from = $month->modify('-' . (((int) $month->format('n') - 1) % 3) . ' months');
            $until = $from->modify('+3 months');
            $sources = $runs->settledBetween($scope, $from->format('Y-m-d'), $until->format('Y-m-d'));
            $periodLabel = $from->format('M Y') . ' to ' . $until->modify('-1 day')->format('M Y');
            $period = $from->format('Y-m');
        } else {
            $run = $runs->active($scope, $month->format('Y-m-d'));
            $sources = ($run['state'] ?? null) === 'locked' ? [$run] : [];
            $periodLabel = $month->format('F Y');
        }
        $branch = $scheme === 'tds' ? 0 : $branch;
        if ($branch > 0 && ! in_array($branch, array_map('intval', array_column((new OrganizationReadModel($this->db))->branches($scope), 'id')), true)) {
            throw new DomainException('Choose a branch in the selected company.');
        }
        $key = "$scheme:$period:$branch";
        $verification = new PayrollRunSnapshot($this->db);
        $reconciliation = new PayrollStatutoryReconciliation($this->db);
        $amounts = new PayrollStatutoryAmounts();
        $records = new EmployeeSensitiveRecordModel($this->db);
        $encryption = new EmployeeRecordEncryption();
        $csv = fopen('php://temp', 'w+');
        $this->writeRow($csv, [
            'Payroll run', 'Payroll month', 'Salary payment date', 'Employee record ID', 'Employee number', 'Employee', 'Branch', 'Jurisdiction',
            ['pf' => 'UAN', 'esi' => 'Insurance number', 'pt' => 'Employee number', 'tds' => 'PAN'][$scheme],
            'Policy version', 'Gross earnings', 'Verified scheme wages', 'Employee amount', 'Employer amount',
        ]);
        $employeeTotal = 0;
        $employerTotal = 0;
        $count = 0;
        $missing = 0;
        $unverifiedBasis = 0;
        $taxYearMismatch = 0;
        $identifiers = [];
        $usedRuns = [];
        $ecrRoster = [];
        foreach ($sources as $run) {
            $snapshot = $verification->read($run);
            $context = $reconciliation->context($scope, (int) $run['draft_id'], (int) $run['calculation_id']);
            foreach ($snapshot['people'] as $id => $person) {
                if ($branch > 0 && (int) $person['branchId'] !== $branch) {
                    continue;
                }
                $requirement = $amounts->requirements($context['source'], $context['calculation'], (int) $id)[$scheme];
                if (! $requirement['employee']) {
                    continue;
                }
                $line = $person['statutoryLines'][$scheme];
                $basis = $line['calculation']['contributionBasis'] ?? $line['calculation']['wage'] ?? null;
                $taxYearMismatch += (int) ($scheme === 'tds' && isset($line['calculation']['paymentDate'])
                    && $this->taxYear($line['calculation']['paymentDate']) !== $this->taxYear($run['paid_on']));
                if (! array_key_exists($id, $identifiers)) {
                    $identifiers[$id] = $scheme === 'pt' ? (string) ($person['number'] ?? '') : $this->identifier($records, $encryption, $scope, (int) $id, $scheme);
                }
                $identifier = $identifiers[$id];
                $missing += (int) ($identifier === '');
                $unverifiedBasis += (int) ($basis === null && in_array($scheme, ['pf', 'esi'], true));
                $this->writeRow($csv, [
                    (string) $run['id'], substr($snapshot['month'], 0, 7), $run['paid_on'] ?? '', (string) $id, (string) ($person['number'] ?? ''),
                    $person['name'], $person['branch'], $requirement['policy']['jurisdiction'], $identifier, (string) $line['policyId'],
                    EmployeePayrollProfilePresenter::decimal($person['money']['gross']),
                    $basis === null ? '' : EmployeePayrollProfilePresenter::decimal($basis),
                    EmployeePayrollProfilePresenter::decimal($line['employee']), EmployeePayrollProfilePresenter::decimal($line['employer']),
                ]);
                if ($scheme === 'pf' && $period >= '2025-09') {
                    $ecrRoster[(int) $id] = [
                        'uan' => $identifier, 'name' => $person['name'],
                        'employee' => $line['employee'], 'employer' => $line['employer'],
                    ];
                }
                $employeeTotal += $line['employee'];
                $employerTotal += $line['employer'];
                $usedRuns[(int) $run['id']] = true;
                $count++;
            }
        }
        rewind($csv);
        $body = stream_get_contents($csv);
        fclose($csv);
        return [
            'key' => $key, 'hash' => hash('sha256', $body), 'body' => $body, 'period' => $period, 'periodLabel' => $periodLabel,
            'branch' => $branch, 'scheme' => $scheme, 'rows' => $count, 'runs' => array_keys($usedRuns),
            'employee' => $employeeTotal, 'employer' => $employerTotal, 'missingIdentifiers' => $missing,
            'unverifiedBasis' => $unverifiedBasis, 'taxYearMismatch' => $taxYearMismatch,
            'ecrRoster' => $ecrRoster,
            'form' => $scheme === 'tds' ? ($period >= '2026-04' ? 'Form 138' : 'Form 24Q') : [
                'pf' => 'EPFO ECR workpaper', 'esi' => 'ESIC contribution workpaper', 'pt' => 'Professional tax workpaper',
            ][$scheme],
        ];
    }

    private function bangladesh(array $scope, DateTimeImmutable $month): array
    {
        $period = $month->format('Y-m');
        $sources = (new PayrollFinalRunModel($this->db))->settledBetween($scope, $month->format('Y-m-d'),
            $month->modify('+1 month')->format('Y-m-d'));
        $verification = new PayrollRunSnapshot($this->db);
        $records = new EmployeeSensitiveRecordModel($this->db);
        $encryption = new EmployeeRecordEncryption();
        $stream = fopen('php://temp', 'w+');
        $this->writeRow($stream, [
            'Payroll run', 'Payroll month', 'Salary payment date', 'Employee number', 'Employee', 'Branch', 'e-TIN',
            'Policy version', 'Evidence reference', 'Taxable pay (BDT)', 'Tax deducted (BDT)',
        ]);
        $count = 0;
        $missing = 0;
        $employeeTotal = 0;
        $paymentMonthChanges = 0;
        $usedRuns = [];
        foreach ($sources as $run) {
            $snapshot = $verification->read($run);
            if ($snapshot['currency'] !== 'BDT') {
                continue;
            }
            foreach ($snapshot['people'] as $id => $person) {
                $line = $person['statutoryLines']['tds'];
                if ($line['employee'] === 0 && ($snapshot['policies']['tds:company']['coverage'] ?? null) === 'not_applicable') {
                    continue;
                }
                $record = $records->findForOwner(['id' => (int) $id] + $scope, false, 'identity');
                $data = $record === null ? [] : json_decode($encryption->open($record['ciphertext']), true, flags: JSON_THROW_ON_ERROR);
                $identifier = $data['etin'] ?? '';
                $missing += (int) ($identifier === '');
                $expectedPayment = $line['calculation']['paymentDate'] ?? null;
                $paymentMonthChanges += (int) ($expectedPayment !== null && substr($expectedPayment, 0, 7) !== $period);
                $this->writeRow($stream, [
                    (string) $run['id'], substr($snapshot['month'], 0, 7), $run['paid_on'], (string) ($person['number'] ?? ''),
                    $person['name'], $person['branch'], $identifier, (string) $line['policyId'], $line['reference'],
                    EmployeePayrollProfilePresenter::decimal($line['taxable']), EmployeePayrollProfilePresenter::decimal($line['employee']),
                ]);
                $count++;
                $employeeTotal += $line['employee'];
                $usedRuns[(int) $run['id']] = true;
            }
        }
        rewind($stream);
        $body = stream_get_contents($stream);
        fclose($stream);
        return [
            'key' => "bd-tds:$period:0", 'hash' => hash('sha256', $body), 'body' => $body, 'period' => $period,
            'periodLabel' => $month->format('F Y'), 'branch' => 0, 'scheme' => 'tds', 'rows' => $count, 'runs' => array_keys($usedRuns),
            'employee' => $employeeTotal, 'employer' => 0, 'missingIdentifiers' => $missing, 'unverifiedBasis' => 0,
            'taxYearMismatch' => 0, 'paymentMonthChanges' => $paymentMonthChanges,
            'ecrRoster' => [], 'form' => 'Bangladesh employment withholding workpaper',
        ];
    }

    public function record(array $scope, int $actor, string $scheme, string $period, int $branch, array $input): void
    {
        $state = $this->plain($input['state'] ?? null);
        $reference = $this->plain($input['reference'] ?? null);
        $note = $this->plain($input['note'] ?? null);
        $hash = $this->plain($input['report_hash'] ?? null);
        $previous = filter_var($input['previous_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if (! in_array($state, ['submitted', 'accepted', 'rejected'], true) || $reference === '' || $note === ''
            || $previous === false || mb_strlen($reference) > 200 || mb_strlen($note) > 200 || ! preg_match('/\A[a-f0-9]{64}\z/', $hash)) {
            throw new DomainException('Enter the external filing status, acknowledgement reference and reason.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $actor, $scheme, $period, $branch, $hash, $state, $reference, $note, $previous): void {
            $organizations = new OrganizationReadModel($this->db);
            $organizations->lock($scope);
            $company = $organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
            $permissions = $company === null ? [] : AdminAccess::organizationAccess($actor, $company)['company'];
            if (array_diff([...PayrollAttendanceReconciliation::PERMISSIONS, self::PERMISSION], $permissions) !== []) {
                throw new DomainException('Your account cannot record statutory filings.');
            }
            (new EmployeeModel($this->db))->lockOrganizationForPayroll($scope);
            $report = $this->prepare($scope, $company, $scheme, $period, $branch);
            $model = new PayrollFilingEventModel($this->db);
            $latest = $model->history($scope, $report['key'])[0] ?? null;
            if ($latest !== null && (int) $latest['previous_id'] === $previous && $latest['state'] === $state
                && $latest['reference'] === $reference && $latest['note'] === $note && (int) $latest['actor_id'] === $actor
                && hash_equals($latest['report_hash'], $hash)) {
                return;
            }
            if ($previous !== (int) ($latest['id'] ?? 0)) {
                throw new DomainException('The filing history has changed. Reload the workpaper.');
            }
            if ($state === 'submitted') {
                if (($latest['state'] ?? null) === 'submitted' || $report['rows'] === 0 || ! hash_equals($report['hash'], $hash)) {
                    throw new DomainException('Review the current report and resolve any pending submission before recording a new filing.');
                }
                if (BangladeshPayroll::supports($company) && $report['missingIdentifiers'] > 0) {
                    throw new DomainException('Complete the required e-TIN records before recording this filing.');
                }
            } elseif (($latest['state'] ?? null) !== 'submitted' || ! hash_equals($latest['report_hash'], $hash)) {
                throw new DomainException('Record this response against the submitted filing.');
            }
            $id = (int) $model->insert($scope + [
                'report_key' => $report['key'], 'report_hash' => $hash, 'state' => $state, 'reference' => $reference,
                'note' => $note, 'actor_id' => $actor, 'recorded_at' => Administration::now(), 'previous_id' => $previous,
                'ciphertext' => $state === 'submitted' ? (new EmployeeRecordEncryption())->seal($report['body']) : null,
            ]);
            $admin->record($actor, 'payroll_filing.' . $state, $id, $scope, ['prior_id' => $previous],
                ['scheme' => $scheme, 'period' => $report['period'], 'branch_id' => $report['branch']]);
        });
    }

    public function filedWorkpaper(array $scope, int $id): ?array
    {
        $submission = (new PayrollFilingEventModel($this->db))->submitted($scope, $id);
        if ($submission === null || $submission['ciphertext'] === null) {
            return null;
        }
        $body = (new EmployeeRecordEncryption())->open($submission['ciphertext']);
        if (! hash_equals($submission['report_hash'], hash('sha256', $body))) {
            throw new DomainException('The submitted workpaper could not be verified.');
        }
        return ['filename' => str_replace(':', '-', $submission['report_key']) . "-submission-$id.csv", 'body' => $body];
    }

    private function identifier(EmployeeSensitiveRecordModel $records, EmployeeRecordEncryption $encryption, array $scope, int $id, string $scheme): string
    {
        $record = $records->findForOwner(['id' => $id] + $scope, false, $scheme === 'tds' ? 'identity' : 'statutory');
        $data = $record === null ? [] : json_decode($encryption->open($record['ciphertext']), true, flags: JSON_THROW_ON_ERROR);
        return $data[['pf' => 'uan', 'esi' => 'esi_number', 'tds' => 'pan'][$scheme]] ?? '';
    }

    private function taxYear(string $date): int
    {
        return (int) substr($date, 0, 4) - ((int) substr($date, 5, 2) < 4 ? 1 : 0);
    }

    private function writeRow($stream, array $values): void
    {
        $safe = array_map(static fn (string $value): string => preg_match('/\A[\s\x00-\x1f]*[=+\-@]|\A[\t\r\n]/u', $value)
            ? "'" . $value : $value, $values);
        fputcsv($stream, $safe, ',', '"', '');
    }

    private function plain(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
