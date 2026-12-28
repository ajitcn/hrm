<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\EmployeeAdvanceModel;
use App\Modules\Payroll\Models\PayrollInputModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

/** Records evidence of a payment made outside HRM. */
final class EmployeeAdvances
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function record(array $employee, int $actor, string $currency, string $date, string $reference, string $amount, string $reason): void
    {
        if (! AttendanceDates::validDate($date)
            || ! preg_match('~\A[A-Za-z0-9][A-Za-z0-9._/-]{0,79}\z~', $reference)
            || ! preg_match('/\A(\d{1,8})(?:\.(\d{1,2}))?\z/', $amount, $parts)
            || ! in_array($currency, ['INR', 'BDT'], true) || $reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Enter the payment date, reference, amount in INR or BDT, and a reason up to 200 characters.');
        }
        $minor = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($minor <= 0) {
            throw new DomainException('Enter a positive payment amount.');
        }
        $reference = strtoupper($reference);
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $employee, $actor, $currency, $date, $reference, $minor, $reason): void {
            $current = $this->lockEmployee($employee, $actor);
            $branches = array_column((new OrganizationReadModel($this->db))->branches($current), 'timezone', 'id');
            if (! isset($branches[$current['branch_id']])) {
                throw new DomainException('The employee’s home branch is unavailable.');
            }
            $today = (new DateTimeImmutable('today', new DateTimeZone($branches[$current['branch_id']])))->format('Y-m-d');
            if ($date > $today) {
                throw new DomainException('Choose a payment date on or before today.');
            }

            $model = new EmployeeAdvanceModel($this->db);
            $versions = $model->versionsForReference($current, $reference);
            foreach ($versions as $version) {
                $samePayment = $version['paid_on'] === $date
                    && (int) $version['amount_minor'] === $minor && $version['currency'] === $currency
                    && $version['reason'] === $reason;
                if ($version['voided_at'] === null) {
                    if ($samePayment) {
                        return;
                    }
                    throw new DomainException('Void the existing record before correcting this payment reference.');
                }
                // A delayed repeat must never restore an earlier voided revision.
                if ($samePayment) {
                    throw new DomainException('That exact advance record was voided. Enter the corrected payment details.');
                }
            }
            $id = (int) $model->insert([
                'tenant_id' => $current['tenant_id'], 'company_id' => $current['company_id'], 'employee_id' => $current['id'],
                'reference' => $reference, 'revision' => (int) ($versions[0]['revision'] ?? 0) + 1,
                'paid_on' => $date, 'amount_minor' => $minor, 'currency' => $currency,
                'reason' => $reason, 'recorded_by' => $actor, 'created_at' => Administration::now(),
            ]);
            // Keep payment details in the restricted record and out of shared audit payloads.
            $admin->record($actor, 'employee_advance.recorded', $id, $current, null, ['employee_id' => $current['id'], 'paid_on' => $date]);
        });
    }

    public function void(array $employee, int $actor, ?int $id, string $reason): void
    {
        if ($id === null || $reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Select an advance record and enter a correction reason up to 200 characters.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $employee, $actor, $id, $reason): void {
            $current = $this->lockEmployee($employee, $actor);
            // Recovery approval holds the same employee lock as a payment correction.
            if ((new PayrollInputModel($this->db))->approvedRecoveryTotals($current, $id) !== []) {
                throw new DomainException('Resolve the approved payroll recoveries before voiding this payment.');
            }
            $voided = (new EmployeeAdvanceModel($this->db))->voidRecord($current, $id, [
                'voided_by' => $actor, 'voided_at' => Administration::now(), 'void_reason' => $reason,
            ]);
            if (! $voided) {
                throw new DomainException('Select an advance record that has not been voided.');
            }
            $admin->record($actor, 'employee_advance.voided', $id, $current, null, ['employee_id' => $current['id']]);
        });
    }

    private function lockEmployee(array $employee, int $actor): array
    {
        $employees = new EmployeeModel($this->db);
        $current = $employees->lockAtExpectedBranch($employee, (int) $employee['id']);
        if ((int) $current['user_id'] === $actor) {
            throw new DomainException('Ask another authorized administrator to manage your advance records.');
        }
        return $current;
    }
}
