<?php

namespace App\Modules\Payroll\Services;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeDocuments;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Employees\Services\PrivateUploadScanner;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\EmployeePayslipModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class EmployeePayslips
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function file(array $employee, int $actor, string $month, string $reference, string $contents): void
    {
        if (! preg_match('/\A[2-9]\d{3}-(?:0[1-9]|1[0-2])\z/', $month) || $reference === '' || mb_strlen($reference) > 80
            || strlen($contents) > EmployeeDocuments::MAX_BYTES || ! str_starts_with($contents, '%PDF-')
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($contents) !== 'application/pdf') {
            throw new DomainException('Enter the payroll month and verified reference, and choose a PDF up to 2 MB.');
        }
        (new PrivateUploadScanner())->verify($contents);
        $encrypted = (new EmployeeRecordEncryption())->seal($contents);

        $this->change($employee, $actor, function (array $current, EmployeePayslipModel $model, Administration $admin) use ($actor, $month, $reference, $encrypted): void {
            $period = $month . '-01';
            if ((new PayrollFinalRunModel($this->db))->locked($current, $period)) {
                throw new DomainException('Publish the payslips from the locked payroll run for this month.');
            }
            $prior = $model->latestForMonth($current, $period);
            if ($prior !== null && $prior['state'] !== 'rejected') {
                throw new DomainException('This period already has a payslip under review or published.');
            }
            $id = $model->add($current, [
                'effective_month' => $period, 'version' => (int) ($prior['version'] ?? 0) + 1,
                'state' => 'pending', 'reference' => $reference, 'ciphertext' => $encrypted,
                'preparer_id' => $actor, 'created_at' => Administration::now(),
            ]);
            $admin->record($actor, 'employee_payslip.filed', $id, $current, null, ['period' => $period]);
        });
    }

    public function review(array $employee, int $actor, int $id, string $outcome, string $reason): void
    {
        if (! in_array($outcome, ['published', 'rejected'], true) || $reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Choose a review decision and record the reason.');
        }
        $this->change($employee, $actor, function (array $current, EmployeePayslipModel $model, Administration $admin) use ($actor, $id, $outcome, $reason): void {
            $record = $model->record($current, $id);
            if ($record === null || (int) $record['preparer_id'] === $actor || ! $model->review($current, $id, [
                'state' => $outcome, 'reviewer_id' => $actor, 'reviewed_at' => Administration::now(),
            ])) {
                throw new DomainException('A different payroll administrator must review the pending payslip.');
            }
            $admin->record($actor, 'employee_payslip.' . $outcome, $id, $current, ['state' => 'pending'],
                ['state' => $outcome, 'reason' => $reason]);
        });
    }

    private function change(array $employee, int $actor, callable $action): void
    {
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $employee, $actor, $action): void {
            $employees = new EmployeeModel($this->db);
            $current = $employees->lockAtExpectedBranch($employee, (int) $employee['id']);
            if ((int) $current['user_id'] === $actor) {
                throw new DomainException('Ask another authorized administrator to manage your payslips.');
            }
            $action($current, new EmployeePayslipModel($this->db), $admin);
        });
    }
}
