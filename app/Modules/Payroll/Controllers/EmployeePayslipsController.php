<?php

namespace App\Modules\Payroll\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Controllers\EmployeeRecordController;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeDocuments;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\EmployeePayslipModel;
use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Services\EmployeePayslips;
use DomainException;

final class EmployeePayslipsController extends EmployeeRecordController
{
    public function index(int $companyId, int $employeeId)
    {
        try {
            $data = $this->record($companyId, $employeeId, 'payroll_inputs');
        } catch (DomainException) {
            return $this->denied();
        }
        $actor = (int) auth()->id();
        $employee = $data['employee'];
        $canManage = (int) $employee['user_id'] !== $actor;
        $slips = (new EmployeePayslipModel())->forEmployee($employee);
        foreach ($slips as &$slip) {
            $slip['canReview'] = $canManage && $slip['state'] === 'pending' && (int) $slip['preparer_id'] !== $actor;
            $slip['status'] = ['pending' => 'Awaiting review', 'published' => 'Published', 'rejected' => 'Rejected'][$slip['state']];
        }
        unset($slip);
        $generated = $this->generated($employee);
        $url = "organization/$companyId/employees/$employeeId/payslips";
        $statuses = ['Awaiting review' => 'warning', 'Published' => 'success', 'Rejected' => 'danger'];
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), array_keys($statuses));
        $rows = [];
        foreach ($generated as $run) {
            $month = substr($run['month_start'], 0, 7);
            if (! RecordQuery::applies($filters, $month, 'Published')) {
                continue;
            }
            $rows[] = ['name' => $month, 'cells' => ['Payroll run', ['badge' => 'Published', 'tone' => 'success']], 'actions' => [[
                'label' => 'Open printable payslip', 'newTab' => true, 'quiet' => true, 'icon' => 'file',
                'href' => site_url("organization/$companyId/payroll/final/{$run['id']}/payslip/$employeeId"),
            ]]];
        }
        $reviewEditors = [];
        foreach ($slips as $slip) {
            $month = substr($slip['effective_month'], 0, 7);
            if (! RecordQuery::applies($filters, $month . ' ' . $slip['reference'], $slip['status'])) {
                continue;
            }
            $actions = [['label' => 'Review PDF', 'icon' => 'file', 'href' => site_url($url . '/' . $slip['id']), 'quiet' => true]];
            if ($slip['canReview']) {
                $actions[] = ['label' => 'Decide', 'icon' => 'audit', 'href' => '#review-payslip-' . $slip['id'], 'editor' => true, 'quiet' => true];
                $reviewEditors[] = $slip;
            }
            $rows[] = ['name' => $month, 'cells' => [$slip['reference'], ['badge' => $slip['status'], 'tone' => $statuses[$slip['status']]]],
                'actions' => $actions];
        }
        $total = count($slips) + count($generated);
        $collection = [
            'key' => 'employee-payslips', 'heading' => 'Payslip records', 'nameColumn' => 'Payroll month',
            'columns' => ['Reference', 'Status'], 'rows' => $rows, 'responsiveRows' => true,
            'meta' => RecordQuery::countLabel(count($rows), $total, 'payslip', 'payslips'),
            'empty' => $total === 0 ? 'No payslips have been filed.' : 'No payslips match these filters.',
        ];
        $searchForm = $filters + ['path' => $url, 'resetUrl' => site_url($url), 'label' => 'Search month or reference',
            'statuses' => array_keys($statuses), 'activeCount' => (int) ($filters['q'] !== '') + (int) ($filters['status'] !== '')];
        $counts = array_count_values(array_column($slips, 'state'));
        if ($canManage) {
            $data['primaryRecordAction'] = ['label' => 'File payslip', 'href' => '#payslip-form', 'icon' => 'plus', 'editor' => true];
        }
        return $this->page($data + compact('url', 'canManage', 'collection', 'searchForm', 'reviewEditors')
            + $this->sectionSummary($data, 'payslips', [
                'Payslips' => $total, 'Published' => ($counts['published'] ?? 0) + count($generated), 'Awaiting review' => $counts['pending'] ?? 0,
            ]) + [
                'section' => 'employees', 'pageTitle' => 'Payslips', 'pageDescription' => '',
                'featureView' => 'App\Modules\Payroll\Views\employee_payslips',
            ]);
    }

    public function save(int $companyId, int $employeeId)
    {
        try {
            $data = $this->record($companyId, $employeeId, 'payroll_inputs');
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->employeeChange("organization/$companyId/employees/$employeeId/payslips", function () use ($data): void {
            $service = new EmployeePayslips(db_connect());
            if ($this->input('action') === 'review') {
                $service->review($data['employee'], (int) auth()->id(), $this->number('payslip_id') ?? 0, $this->input('outcome'), $this->input('reason'));
                return;
            }
            $file = $this->request->getFile('pdf');
            if ($file === null || ! $file->isValid() || $file->getSize() > EmployeeDocuments::MAX_BYTES) {
                throw new DomainException('Choose a PDF up to 2 MB.');
            }
            $service->file($data['employee'], (int) auth()->id(), $this->input('month'), $this->input('reference'), file_get_contents($file->getTempName()) ?: '');
        }, 'Payslip record updated.');
    }

    public function download(int $companyId, int $employeeId, int $id)
    {
        try {
            $employee = $this->record($companyId, $employeeId, 'payroll_inputs')['employee'];
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->file($employee, $id, (int) $employee['user_id'] === (int) auth()->id());
    }

    public function mine()
    {
        $employee = (new EmployeeModel())->activeForAccount((int) auth()->id());
        if ($employee === null) {
            return $this->denied();
        }
        $slips = (new EmployeePayslipModel())->forEmployee($employee, true);
        $generated = $this->generated($employee);
        $records = [];
        foreach ($generated as $run) {
            $records[] = ['month' => substr($run['month_start'], 0, 7), 'type' => 'payroll', 'id' => (int) $run['id']];
        }
        foreach ($slips as $slip) {
            $records[] = ['month' => substr($slip['effective_month'], 0, 7), 'type' => 'pdf', 'id' => (int) $slip['id']];
        }
        usort($records, static fn (array $left, array $right): int => $right['month'] <=> $left['month']);

        $types = ['payroll' => 'Payroll run', 'pdf' => 'PDF document'];
        $years = [];
        foreach ($records as $record) {
            $year = substr($record['month'], 0, 4);
            $years[$year] = $year;
        }
        $requestedYear = $this->request->getGet('year');
        $requestedType = $this->request->getGet('type');
        $year = is_string($requestedYear) && isset($years[$requestedYear]) ? $requestedYear : '';
        $type = is_string($requestedType) && isset($types[$requestedType]) ? $requestedType : '';

        $rows = [];
        foreach ($records as $record) {
            if (($year !== '' && ! str_starts_with($record['month'], $year . '-')) || ($type !== '' && $type !== $record['type'])) {
                continue;
            }
            $printable = $record['type'] === 'payroll';
            $rows[] = [
                'name' => display_month($record['month']),
                'cells' => [$types[$record['type']], ['badge' => 'Published', 'tone' => 'success']],
                'actions' => [[
                    'label' => $printable ? 'Open printable payslip' : 'Download PDF',
                    'href' => site_url(($printable ? 'my-payslips/run/' : 'my-payslips/') . $record['id']),
                    'newTab' => $printable, 'quiet' => true, 'icon' => 'file',
                ]],
            ];
        }

        $search = [
            'path' => 'my-payslips', 'resetUrl' => site_url('my-payslips'),
            'activeCount' => (int) ($year !== '') + (int) ($type !== ''),
            'selects' => [
                'year' => ['label' => 'Payroll year', 'placeholder' => 'All years', 'options' => $years, 'value' => $year],
                'type' => ['label' => 'Payslip type', 'placeholder' => 'All types', 'options' => $types, 'value' => $type],
            ],
        ];
        $collection = [
            'key' => 'my-payslips', 'heading' => 'Published payslips', 'nameColumn' => 'Payroll month',
            'columns' => ['Type', 'Status'], 'rows' => $rows, 'responsiveRows' => true, 'identityIcon' => 'file',
            'meta' => RecordQuery::countLabel(count($rows), count($records), 'payslip', 'payslips'),
            'empty' => $records === [] ? 'No payslips have been published to you.' : 'No payslips match these filters.',
        ];

        helper('form');
        $taxCertificates = db_connect()->tableExists('hr_employee_tax_certificates');
        return $this->response->setHeader('Cache-Control', 'private, no-store')
            ->setBody(view('App\Modules\Payroll\Views\my_payslips', compact('collection', 'search', 'taxCertificates')));
    }

    public function myFile(int $id)
    {
        $employee = (new EmployeeModel())->activeForAccount((int) auth()->id());
        return $employee === null ? $this->denied() : $this->file($employee, $id, true);
    }

    private function generated(array $employee): array
    {
        return (new PayrollFinalRunModel())->ready() ? (new PayrollFinalEmployeeModel())->published($employee) : [];
    }

    private function file(array $employee, int $id, bool $publishedOnly)
    {
        $this->response->setHeader('Cache-Control', 'private, no-store')->setHeader('X-Content-Type-Options', 'nosniff');
        $record = (new EmployeePayslipModel())->record($employee, $id, $publishedOnly);
        if ($record === null) {
            return $this->response->setStatusCode(404);
        }
        try {
            $pdf = (new EmployeeRecordEncryption())->open($record['ciphertext']);
        } catch (DomainException) {
            return $this->response->setStatusCode(503)->setBody('This payslip is temporarily unavailable.');
        }
        (new Administration(db_connect()))->record((int) auth()->id(), 'employee_payslip.downloaded', $id, $employee, null, null);
        return $this->response->download('payslip-' . substr($record['effective_month'], 0, 7) . '.pdf', $pdf)
            ->setHeader('Cache-Control', 'private, no-store')->setHeader('X-Content-Type-Options', 'nosniff');
    }
}
