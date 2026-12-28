<?php

namespace App\Modules\Employees\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeOnboardingModel;
use App\Modules\Employees\Models\EmployeeSensitiveRecordModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;
use JsonException;

final class EmployeeSensitiveRecords
{
    public const TITLES = ['bank' => 'Bank details', 'identity' => 'Identity records', 'statutory' => 'Statutory IDs'];
    public const REVEAL_EVENT = 'employee_private.revealed';
    public const FIELDS = [
        'bank' => ['bank_name' => 'Bank name', 'account_number' => 'Account number', 'routing_code' => 'IFSC or routing code', 'upi' => 'UPI ID'],
        'identity' => ['aadhaar' => 'Aadhaar', 'pan' => 'PAN', 'etin' => 'Bangladesh e-TIN', 'national_id' => 'Other national ID'],
        'statutory' => ['uan' => 'UAN', 'esi_number' => 'ESI number'],
    ];
    public const REASONS = ['employee_update' => 'Employee update', 'correction' => 'Record correction', 'onboarding' => 'Onboarding'];
    public const VIEW_REASONS = [
        'record_verification' => 'Verify an employee record',
        'resolve_discrepancy' => 'Investigate a discrepancy',
        'approved_submission' => 'Prepare an approved submission',
        'authorized_audit' => 'Perform an authorized audit',
    ];

    public function __construct(private BaseConnection $db)
    {
    }

    public function summary(array $employee, bool $draft, string $kind, int $actor): array
    {
        $record = (new EmployeeSensitiveRecordModel($this->db))->findForOwner($employee, $draft, $kind);
        $values = $this->values($record);
        $masked = [];
        foreach (self::FIELDS[$kind] as $field => $label) {
            $value = $values[$field] ?? '';
            $masked[$field] = $value === '' ? '' : ($field === 'bank_name' ? $value : '••••' . (strlen($value) > 4 ? substr($value, -4) : ''));
        }
        if ($values !== []) {
            (new Administration($this->db))->record($actor, 'employee_private.viewed', (int) $employee['id'], $employee, null,
                ['kind' => $kind, 'onboarding' => $draft]);
        }

        return ['masked' => $masked, 'revision' => (int) ($record['revision'] ?? 0)];
    }

    public function reveal(array $employee, bool $draft, string $kind, int $actor, string $reason, ?array $branches = null): array
    {
        if (! isset(self::VIEW_REASONS[$reason])) {
            throw new DomainException('Choose a reason to view the full details.');
        }

        $audit = new Administration($this->db);
        // Return the values only after the audit write commits.
        return $audit->write(function () use ($employee, $draft, $kind, $actor, $reason, $audit, $branches): array {
            $id = (int) $employee['id'];
            $employee = $draft ? (new EmployeeOnboardingModel($this->db))->requirePending($employee, $id, $branches)
                : (new EmployeeModel($this->db))->requireInOrganization($employee, $id, branches: $branches);
            $record = (new EmployeeSensitiveRecordModel($this->db))->findForOwner($employee, $draft, $kind);
            $values = array_intersect_key($this->values($record), self::FIELDS[$kind]);
            if ($values === []) {
                throw new DomainException('There are no saved details to view.');
            }
            $audit->record($actor, self::REVEAL_EVENT, $id, $employee, null, [
                'kind' => $kind, 'onboarding' => $draft, 'reason' => $reason, 'revision' => (int) $record['revision'],
            ]);

            return $values;
        });
    }

    public function save(array $employee, bool $draft, string $kind, int $actor, int $revision, array $input, ?array $branches = null): void
    {
        $reason = $input['reason'] ?? null;
        $clear = ($input['action'] ?? '') === 'clear';
        if (! is_string($reason) || ! isset(self::REASONS[$reason]) || ($clear && ($input['confirm_clear'] ?? '') !== '1')) {
            throw new DomainException('Select a reason and confirm if you are clearing the record.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($employee, $draft, $kind, $actor, $revision, $input, $clear, $reason, $admin, $branches): void {
            if ($draft) {
                $employee = (new EmployeeOnboardingModel($this->db))->lockPending($employee, (int) $employee['id']);
            } else {
                $employees = new EmployeeModel($this->db);
                $employees->lockForChange($employee, (int) $employee['id']);
                $employee = $employees->requireInOrganization($employee, (int) $employee['id']);
                if ((int) $employee['user_id'] === $actor) {
                    throw new DomainException('Ask another authorized administrator to change your private records.');
                }
            }
            AdminAccess::requireBranch($branches, (int) $employee['branch_id']);
            $records = new EmployeeSensitiveRecordModel($this->db);
            $record = $records->findForOwner($employee, $draft, $kind, lock: true);
            if ($revision !== (int) ($record['revision'] ?? 0)) {
                throw new DomainException('This private record changed. Review it and try again.');
            }
            $before = $this->values($record);
            $after = $clear ? [] : $this->apply($kind, $before, $input);
            if ($after === $before) {
                throw new DomainException('Enter a change to the private record.');
            }
            $records->saveForOwner($employee, $draft, $kind, [
                'ciphertext' => (new EmployeeRecordEncryption())->seal(json_encode($after, JSON_THROW_ON_ERROR)),
                'revision' => $revision + 1,
            ], $record !== null);
            $admin->record($actor, $clear ? 'employee_private.cleared' : 'employee_private.saved', (int) $employee['id'], $employee, null, [
                'kind' => $kind, 'onboarding' => $draft, 'reason' => $reason, 'revision' => $revision + 1,
            ]);
        });
    }

    private function values(?array $record): array
    {
        if ($record === null) {
            return [];
        }
        try {
            $values = json_decode((new EmployeeRecordEncryption())->open($record['ciphertext']), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new DomainException('The private record could not be read.');
        }
        if (! is_array($values)) {
            throw new DomainException('The private record could not be read.');
        }

        return $values;
    }

    private function apply(string $kind, array $values, array $input): array
    {
        $patterns = [
            'bank_name' => '/\A[^\p{C}]{1,100}\z/u', 'account_number' => '/\A[A-Z0-9-]{4,40}\z/',
            'routing_code' => '/\A[A-Z0-9-]{3,24}\z/', 'upi' => '/\A[A-Za-z0-9._-]{2,80}@[A-Za-z0-9._-]{2,30}\z/',
            'aadhaar' => '/\A[0-9]{12}\z/', 'pan' => '/\A[A-Z]{5}[0-9]{4}[A-Z]\z/',
            'national_id' => '/\A[A-Z0-9-]{4,40}\z/', 'etin' => '/\A[0-9]{12}\z/',
            'uan' => '/\A[0-9]{12}\z/', 'esi_number' => '/\A[0-9]{10,17}\z/',
        ];
        foreach (self::FIELDS[$kind] as $field => $label) {
            $value = $input[$field] ?? '';
            if (! is_string($value) || strlen($value) > 400) {
                throw new DomainException('Check the format of ' . $label . '.');
            }
            $value = trim($value);
            if ($value === '') {
                continue;
            }
            if (! in_array($field, ['bank_name', 'upi'], true)) {
                $value = strtoupper(str_replace(' ', '', $value));
            }
            if (! preg_match($patterns[$field], $value)) {
                throw new DomainException('Check the format of ' . $label . '.');
            }
            $values[$field] = $value;
        }
        if ($kind === 'bank' && (! isset($values['bank_name'], $values['account_number']))) {
            throw new DomainException('Enter a bank name and account number.');
        }

        return $values;
    }
}
