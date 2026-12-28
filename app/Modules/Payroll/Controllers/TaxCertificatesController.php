<?php

namespace App\Modules\Payroll\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Controllers\EmployeeRecordController;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeDocuments;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\TaxCertificateModel;
use App\Modules\Payroll\Services\TaxCertificates;
use DomainException;

final class TaxCertificatesController extends EmployeeRecordController
{
    public function index(int $company, int $id)
    {
        try {
            $data = $this->payrollRecord($company, $id);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$company/employees/$id/tax-certificates";
        $data += $this->directory($data['employee'], $path, (int) $data['employee']['user_id'] !== (int) auth()->id());
        return $this->page($data + $this->sectionSummary($data, 'tax-certificates') + ['section' => 'employees', 'pageTitle' => 'Employee tax certificates', 'pageDescription' => '',
            'featureView' => 'App\Modules\Payroll\Views\tax_certificates']);
    }

    public function change(int $company, int $id)
    {
        try {
            $data = $this->payrollRecord($company, $id);
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->employeeChange("organization/$company/employees/$id/tax-certificates", function () use ($data): void {
            $service = new TaxCertificates(db_connect());
            $actor = (int) auth()->id();
            $employee = $data['employee'];
            if ($this->input('action') === 'decide') {
                $service->decide($employee, $actor, $this->number('certificate') ?? 0, $this->input('outcome'), $this->input('reason'));
                return;
            }
            $file = $this->request->getFile('pdf');
            if ($file === null || ! $file->isValid() || $file->getSize() > EmployeeDocuments::MAX_BYTES) {
                throw new DomainException('Choose a verified PDF up to 2 MB.');
            }
            $service->file($employee, $actor, $data['org']['country'], $this->request->getPost(), file_get_contents($file->getTempName()) ?: '');
        }, 'Certificate record updated.');
    }

    public function download(int $company, int $employee, int $id)
    {
        try {
            $data = $this->payrollRecord($company, $employee);
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->file($data['employee'], $id, (int) $data['employee']['user_id'] === (int) auth()->id());
    }

    public function mine()
    {
        $employee = $this->employee();
        if ($employee === null) {
            return $this->denied();
        }
        return $this->response->setHeader('Cache-Control', 'private, no-store')->setBody(view('components/self_record_page', [
            'feature' => 'App\Modules\Payroll\Views\tax_certificates', 'title' => 'My tax certificates',
            'primaryRecordAction' => ['label' => 'My payslips', 'href' => site_url('my-payslips'), 'icon' => 'file', 'quiet' => true],
            'featureData' => $this->directory($employee, 'my-tax-certificates', false),
        ], ['saveData' => false]));
    }

    public function myFile(int $id)
    {
        $employee = $this->employee();
        return $employee === null ? $this->denied() : $this->file($employee, $id, true);
    }

    private function employee(): ?array
    {
        return db_connect()->tableExists('hr_employee_tax_certificates') ? (new EmployeeModel())->activeForAccount((int) auth()->id()) : null;
    }

    private function payrollRecord(int $company, int $employee): array
    {
        $data = $this->record($company, $employee, 'payroll_inputs');
        [, , , $branches] = $this->authorize($company, 'payroll_inputs');
        if (! db_connect()->tableExists('hr_employee_tax_certificates')
            || ($branches !== null && ! in_array((int) $data['employee']['branch_id'], $branches, true))) {
            throw new DomainException('Certificate access denied.');
        }
        return $data;
    }

    private function directory(array $employee, string $path, bool $manage): array
    {
        helper('form');
        $page = min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
        $rows = (new TaxCertificateModel())->listFor($employee, ! $manage, $page);
        $actor = (int) auth()->id();
        $certificates = array_map(static fn (array $row): array => $row + [
            'review' => $manage && $row['state'] === 'pending' && (int) $row['preparer_id'] !== $actor,
            'label' => ['pending' => 'Awaiting review', 'published' => 'Published', 'rejected' => 'Rejected'][$row['state']],
        ], array_slice($rows, 0, 25));
        $collectionRows = [];
        foreach ($certificates as $row) {
            $actions = [['label' => 'Download PDF', 'href' => site_url($path . '/' . $row['id']), 'icon' => 'file', 'quiet' => true]];
            if ($row['review']) {
                $actions[] = ['label' => 'Review', 'href' => '#review-certificate-' . $row['id'], 'icon' => 'audit', 'editor' => true, 'quiet' => true];
            }
            $collectionRows[] = ['name' => $row['period_start'] . ' to ' . $row['period_end'],
                'cells' => [$row['country'], (string) $row['version'], ['badge' => $row['label'], 'active' => $row['state'] === 'published']],
                'actions' => $actions];
        }
        $collection = [
            'key' => 'employee-tax-certificates', 'heading' => 'Tax certificate records', 'nameColumn' => 'Period',
            'columns' => ['Country', 'Version', 'Status'], 'rows' => $collectionRows, 'responsiveRows' => true,
            'meta' => RecordQuery::countLabel(count($collectionRows), count($collectionRows), 'certificate on this page', 'certificates on this page'),
            'empty' => 'No certificates to show.',
        ];
        return compact('path', 'manage', 'certificates', 'collection') + [
            'pager' => ['page' => $page, 'more' => count($rows) > 25, 'filters' => []],
            'primaryRecordAction' => $manage ? ['label' => 'Upload certificate', 'href' => '#certificate-upload', 'editor' => true, 'icon' => 'plus'] : null,
        ];
    }

    private function file(array $employee, int $id, bool $publishedOnly)
    {
        $this->response->setHeader('Cache-Control', 'private, no-store')->setHeader('X-Content-Type-Options', 'nosniff');
        $record = (new TaxCertificateModel())->findFor($employee, $id, $publishedOnly);
        if ($record === null) {
            return $this->response->setStatusCode(404);
        }
        try {
            $pdf = (new EmployeeRecordEncryption())->open($record['ciphertext']);
        } catch (DomainException) {
            return $this->response->setStatusCode(503)->setBody('This certificate is temporarily unavailable.');
        }
        (new Administration(db_connect()))->record((int) auth()->id(), 'tax_certificate.downloaded', $id, $employee, null,
            ['employee_id' => $employee['id']]);
        return $this->response->download("tax-certificate-$id.pdf", $pdf)
            ->setHeader('Cache-Control', 'private, no-store')->setHeader('X-Content-Type-Options', 'nosniff');
    }
}
