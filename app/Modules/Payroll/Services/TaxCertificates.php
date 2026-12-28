<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeDocuments;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Employees\Services\PrivateUploadScanner;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\TaxCertificateModel;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class TaxCertificates
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function file(array $employee, int $actor, string $country, array $form, string $pdf): void
    {
        $start = $form['period_start'] ?? null;
        $end = $form['period_end'] ?? null;
        $reference = WorkInput::text($form['reference'] ?? null, 3, 80, 'Enter a verified certificate reference.');
        if (! in_array($country, ['IN', 'BD'], true) || ! is_string($start) || ! is_string($end)
            || ! AttendanceDates::validDate($start) || ! AttendanceDates::validDate($end) || $start > $end
            || strlen($pdf) > EmployeeDocuments::MAX_BYTES || ! str_starts_with($pdf, '%PDF-')
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($pdf) !== 'application/pdf') {
            throw new DomainException('Enter the certificate period and choose a verified PDF up to 2 MB.');
        }
        (new PrivateUploadScanner())->verify($pdf);
        $contents = (new EmployeeRecordEncryption())->seal($pdf);
        $admin = new Administration($this->db);
        $admin->write(function () use ($employee, $actor, $country, $start, $end, $reference, $contents, $admin): void {
            $current = $this->lockOwner($employee, $actor);
            $model = new TaxCertificateModel($this->db);
            $prior = $model->latest($current, $country, $start, $end);
            if (($prior['state'] ?? null) === 'pending') {
                throw new DomainException('Resolve the pending submission for this period first.');
            }
            $id = $model->add($current, [
                'country' => $country, 'period_start' => $start, 'period_end' => $end, 'version' => (int) ($prior['version'] ?? 0) + 1,
                'state' => 'pending', 'reference' => $reference, 'ciphertext' => $contents,
                'preparer_id' => $actor, 'created_at' => Administration::now(),
            ]);
            $admin->record($actor, 'tax_certificate.filed', $id, $current, null,
                ['employee_id' => $current['id'], 'period_start' => $start, 'period_end' => $end]);
        });
    }

    public function decide(array $employee, int $actor, int $id, string $outcome, mixed $reason): void
    {
        $reason = WorkInput::text($reason, 3, 200, 'Record the review reason in 3 to 200 characters.');
        if (! in_array($outcome, ['published', 'rejected'], true)) {
            throw new DomainException('Choose a review decision.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($employee, $actor, $id, $outcome, $reason, $admin): void {
            $current = $this->lockOwner($employee, $actor);
            $model = new TaxCertificateModel($this->db);
            $record = $model->findFor($current, $id);
            if ($record === null || (int) $record['preparer_id'] === $actor || ! $model->decide($current, $id, [
                'state' => $outcome, 'reviewer_id' => $actor, 'reviewed_at' => Administration::now(),
            ])) {
                throw new DomainException('A different authorized payroll user must review the pending certificate.');
            }
            $admin->record($actor, 'tax_certificate.' . $outcome, $id, $current, ['state' => 'pending'],
                ['state' => $outcome, 'employee_id' => $current['id'], 'reason' => $reason]);
        });
    }

    private function lockOwner(array $employee, int $actor): array
    {
        $employees = new EmployeeModel($this->db);
        $current = $employees->lockAtExpectedBranch($employee, (int) $employee['id']);
        if ((int) $current['user_id'] === $actor || (int) $current['branch_id'] !== (int) $employee['branch_id']) {
            throw new DomainException('Another payroll administrator must handle this record.');
        }
        return $current;
    }
}
