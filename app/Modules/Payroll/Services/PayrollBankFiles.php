<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeSensitiveRecordModel;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollBankFileModel;
use App\Modules\Payroll\Models\PayrollBankLayoutModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DomainException;

final class PayrollBankFiles
{
    public const EXPORT = 'payroll_bank_file';

    private PayrollBankLayoutModel $layouts;
    private EmployeeRecordEncryption $encryption;

    public function __construct(private BaseConnection $db)
    {
        $this->layouts = new PayrollBankLayoutModel($db);
        $this->encryption = new EmployeeRecordEncryption();
    }

    public function propose(array $scope, int $actor, string $name, string $reference, string $raw, string $key): void
    {
        if ($name === '' || $reference === '' || mb_strlen($name) > 200 || mb_strlen($reference) > 200 || ! preg_match('/\A[a-f0-9]{32}\z/', $key)) {
            throw new DomainException('Enter a bank layout name and its bank specification reference.');
        }
        $format = (new PayrollBankLayout())->validate($raw);
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $actor, $name, $reference, $key, $format): void {
            $company = $this->lockAccess($scope, $actor, PayrollFinalRuns::PREPARE);
            $columns = array_column($format['columns'], 'field');
            if (BangladeshPayroll::supports($company)) {
                if (! in_array('routing_code', $columns, true) || in_array('ifsc', $columns, true)) {
                    throw new DomainException('Bangladesh bank layouts require the bank routing code field.');
                }
                $format['currency'] = 'BDT';
            } elseif (in_array('routing_code', $columns, true)) {
                throw new DomainException('Use the IFSC field for Indian bank layouts.');
            }
            $layout = json_encode($format, JSON_THROW_ON_ERROR);
            $existing = $this->layouts->byRequest($scope, $actor, $key);
            if ($existing !== null) {
                if ($existing['name'] === $name && $existing['reference'] === $reference && $this->encryption->open($existing['layout']) === $layout) {
                    return;
                }
                throw new DomainException('Open a new form before submitting a different layout.');
            }
            $id = (int) $this->layouts->insert($scope + [
                'name' => $name, 'reference' => $reference, 'request_key' => $key, 'layout' => $this->encryption->seal($layout),
                'state' => 'pending', 'prepared_by' => $actor, 'prepared_at' => Administration::now(),
            ]);
            $admin->record($actor, 'payroll_bank_layout.proposed', $id, $scope, null, ['state' => 'pending']);
        });
    }

    public function decide(array $scope, int $actor, int $id, string $decision, string $reason): void
    {
        if (! in_array($decision, ['approved', 'returned'], true) || $reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Enter a decision and reason.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $actor, $id, $decision, $reason): void {
            $this->lockAccess($scope, $actor, PayrollFinalRuns::APPROVE);
            $layout = $this->layouts->scopedRecord($scope, $id);
            if ($layout === null || (int) $layout['prepared_by'] === $actor) {
                throw new DomainException('A separate authorized reviewer must approve this bank layout.');
            }
            if ($layout['state'] === $decision && (int) $layout['reviewed_by'] === $actor && $layout['decision_reason'] === $reason) {
                return;
            }
            if (! $this->layouts->decide($scope, $id, [
                'state' => $decision, 'reviewed_at' => Administration::now(), 'reviewed_by' => $actor, 'decision_reason' => $reason,
            ])) {
                throw new DomainException('This layout has already been reviewed.');
            }
            $admin->record($actor, 'payroll_bank_layout.' . $decision, $id, $scope, ['state' => 'pending'], ['state' => $decision]);
        });
    }

    public function generate(array $scope, int $actor, int $runId, int $layoutId, string $date, string $debit, string $key): void
    {
        if (! AttendanceDates::validDate($date) || ($debit !== '' && ! preg_match('/\A[A-Z0-9-]{4,40}\z/', $debit))
            || ! preg_match('/\A[a-f0-9]{32}\z/', $key)) {
            throw new DomainException('Check the payment date and debit account.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $actor, $runId, $layoutId, $date, $debit, $key): void {
            $this->lockAccess($scope, $actor, self::EXPORT);
            (new EmployeeModel($this->db))->lockOrganizationForPayroll($scope);
            $run = (new PayrollFinalRunModel($this->db))->record($scope, $runId);
            if ($run === null || $run['state'] !== 'locked') {
                throw new DomainException('Select a locked payroll run.');
            }
            $snapshot = (new PayrollRunSnapshot($this->db))->read($run);
            (new PayrollFinalRuns($this->db))->requireSeparateActor($scope, $actor, $snapshot);
            $files = new PayrollBankFileModel($this->db);
            $existing = $files->byRequest($scope, $runId, $key);
            if ($existing !== null) {
                $payload = json_decode($this->encryption->open($existing['ciphertext']), true, flags: JSON_THROW_ON_ERROR);
                if ((int) $existing['generated_by'] === $actor && (int) $existing['layout_id'] === $layoutId
                    && $payload['date'] === $date && $payload['debit'] === $debit) {
                    return;
                }
                throw new DomainException('This generation request has already been used.');
            }
            if ($files->forRun($scope, $runId, true) !== null) {
                throw new DomainException('This run already has a generated bank file. Review it before taking further action.');
            }
            $layoutRecord = $this->layouts->scopedRecord($scope, $layoutId);
            if ($run['settled_at'] !== null || $snapshot['totals']['net'] <= 0 || ($layoutRecord['state'] ?? null) !== 'approved') {
                throw new DomainException('A bank file requires an approved layout and a locked run with a payment outstanding.');
            }
            $layout = $this->decode($layoutRecord);
            if (($layout['currency'] ?? 'INR') !== $snapshot['currency']) {
                throw new DomainException('Choose an approved bank layout for the locked payroll currency.');
            }
            $fields = array_column([...$layout['columns'], ...($layout['prefix'] ?? []), ...($layout['trailer'] ?? [])], 'field');
            if (in_array('debit_account', $fields, true) && $debit === '') {
                throw new DomainException('The approved layout requires a debit account.');
            }
            $records = new EmployeeSensitiveRecordModel($this->db);
            $formatter = new PayrollBankLayout();
            $output = $layout['encoding'] === 'UTF-8-BOM' ? "\xef\xbb\xbf" : '';
            $common = [
                'payment_date' => (new DateTimeImmutable($date))->format($layout['date_format']), 'debit_account' => $debit,
                'period' => substr($snapshot['month'], 0, 7), 'currency' => $snapshot['currency'], 'run_id' => (string) $runId,
            ];
            $controls = $common + [
                'row_count' => (string) count(array_filter($snapshot['people'], static fn (array $person): bool => $person['money']['net'] > 0)),
                'total' => EmployeePayrollProfilePresenter::decimal($snapshot['totals']['net']), 'total_minor' => (string) $snapshot['totals']['net'],
            ];
            if (isset($layout['prefix'])) {
                $output .= $formatter->mappedRow($layout, $layout['prefix'], $controls);
            }
            if ($layout['header']) {
                $output .= $formatter->row($layout, array_column($layout['columns'], 'label'));
            }
            $total = 0;
            $columns = array_column($layout['columns'], 'field');
            foreach ($snapshot['people'] as $employee => $person) {
                $minor = $person['money']['net'];
                if ($minor <= 0) {
                    continue;
                }
                $record = $records->findForOwner(['id' => $employee] + $scope, false, 'bank');
                $bank = $record === null ? [] : json_decode($this->encryption->open($record['ciphertext']), true, flags: JSON_THROW_ON_ERROR);
                $account = $bank['account_number'] ?? '';
                $route = $bank['routing_code'] ?? '';
                if (! preg_match('/\A[A-Z0-9-]{4,40}\z/', $account)
                    || (in_array('ifsc', $columns, true) && ! preg_match('/\A[A-Z]{4}0[A-Z0-9]{6}\z/', $route))
                    || (in_array('routing_code', $columns, true) && ! preg_match('/\A[0-9]{9}\z/', $route))) {
                    throw new DomainException('Check the bank account or routing code for employee #' . $employee . '.');
                }
                $values = [
                    'account_number' => $account, 'ifsc' => $route, 'routing_code' => $route,
                    'bank_name' => $bank['bank_name'] ?? '', 'beneficiary' => $person['name'],
                    'employee_number' => (string) ($person['number'] ?? ''), 'amount' => EmployeePayrollProfilePresenter::decimal($minor),
                    'amount_minor' => (string) $minor, 'transaction_reference' => "PAY-$runId-$employee",
                ] + $common;
                $output .= $formatter->mappedRow($layout, $layout['columns'], $values);
                $total += $minor;
            }
            if ($total !== $snapshot['totals']['net']) {
                throw new DomainException('The bank rows do not reconcile to total net pay.');
            }
            if (isset($layout['trailer'])) {
                $output .= $formatter->mappedRow($layout, $layout['trailer'], $controls);
            }
            $revision = (int) ($files->history($scope, $runId)[0]['revision'] ?? 0) + 1;
            $filename = str_replace(['{period}', '{run}', '{version}', '{payment_date}'],
                [substr($snapshot['month'], 0, 7), (string) $runId, (string) $revision, str_replace('-', '', $date)], $layout['filename']);
            $files->insert($scope + [
                'run_id' => $runId, 'layout_id' => $layoutId, 'generated_by' => $actor, 'generated_at' => Administration::now(),
                'filename' => $filename, 'active_slot' => 1, 'revision' => $revision, 'request_key' => $key,
                'ciphertext' => $this->encryption->seal(json_encode(['body' => base64_encode($output), 'date' => $date, 'debit' => $debit], JSON_THROW_ON_ERROR)),
            ]);
            $admin->record($actor, 'payroll_bank_file.generated', $runId, $scope, null, ['layout_id' => $layoutId]);
        });
    }

    public function voidFile(array $scope, int $actor, int $runId, int $fileId, string $reason): void
    {
        if ($reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Record the bank rejection or why the file was never used.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $actor, $runId, $fileId, $reason, $admin): void {
            $this->lockAccess($scope, $actor, PayrollFinalRuns::APPROVE);
            $run = (new PayrollFinalRunModel($this->db))->record($scope, $runId);
            $files = new PayrollBankFileModel($this->db);
            $file = $files->version($scope, $runId, $fileId);
            if ($run === null || $run['state'] !== 'locked' || $file === null || (int) $file['generated_by'] === $actor) {
                throw new DomainException('A separate payroll reviewer must void this bank file.');
            }
            (new PayrollFinalRuns($this->db))->requireSeparateActor($scope, $actor, (new PayrollRunSnapshot($this->db))->read($run));
            if ($file['voided_at'] !== null && (int) $file['voided_by'] === $actor && $file['void_reason'] === $reason) {
                return;
            }
            if ($run['settled_at'] !== null || ! $files->voidFile($scope, $runId, $fileId, [
                'active_slot' => null, 'voided_by' => $actor, 'voided_at' => Administration::now(), 'void_reason' => $reason,
            ])) {
                throw new DomainException('The current file has changed or the run was already settled.');
            }
            $admin->record($actor, 'payroll_bank_file.voided', $runId, $scope, ['file_id' => $fileId], [
                'revision' => (int) $file['revision'],
            ]);
        });
    }

    public function decode(array $record): array
    {
        return json_decode($this->encryption->open($record['layout']), true, flags: JSON_THROW_ON_ERROR);
    }

    public function download(array $scope, int $actor, int $runId): array
    {
        $this->authorize($scope, $actor, self::EXPORT);
        $run = (new PayrollFinalRunModel($this->db))->record($scope, $runId);
        $file = (new PayrollBankFileModel($this->db))->forRun($scope, $runId);
        if ($run === null || $run['state'] !== 'locked' || $file === null) {
            throw new DomainException('The bank file is unavailable.');
        }
        $snapshot = (new PayrollRunSnapshot($this->db))->read($run);
        (new PayrollFinalRuns($this->db))->requireSeparateActor($scope, $actor, $snapshot);
        $payload = json_decode($this->encryption->open($file['ciphertext']), true, flags: JSON_THROW_ON_ERROR);
        (new Administration($this->db))->record($actor, 'payroll_bank_file.downloaded', $runId, $scope, null, ['layout_id' => (int) $file['layout_id']]);
        return ['filename' => $file['filename'], 'body' => base64_decode($payload['body'], true)];
    }

    private function lockAccess(array $scope, int $actor, string $permission): array
    {
        (new OrganizationReadModel($this->db))->lock($scope);
        return $this->authorize($scope, $actor, $permission);
    }

    private function authorize(array $scope, int $actor, string $permission): array
    {
        $company = (new OrganizationReadModel($this->db))->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
        $permissions = $company === null ? [] : AdminAccess::organizationAccess($actor, $company)['company'];
        if ($company === null || ! PayrollStatutoryPolicies::supportsCountry($company)
            || array_diff([...PayrollAttendanceReconciliation::PERMISSIONS, $permission], $permissions) !== []) {
            throw new DomainException('Your account does not have the required company-wide payroll permissions.');
        }
        return $company;
    }
}
