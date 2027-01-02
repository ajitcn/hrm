<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Employees\Services\EmployeeWorkbook;
use App\Modules\Payroll\Services\PayrollBatch;
use App\Modules\Reports\Services\ExcelReport;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DomainException;

final class PayrollBatchController extends PayrollOrganizationController
{
    public function template(int $companyId)
    {
        try {
            $this->payrollAccess($companyId);
            return $this->downloadSheet('payroll-inputs', PayrollBatch::HEADERS, []);
        } catch (DomainException) {
            return $this->denied();
        }
    }

    public function errors(int $companyId)
    {
        try {
            [, $scope] = $this->payrollAccess($companyId);
            $preview = PayrollBatch::pending($scope, (int) auth()->id());
            if (! empty($preview['errors'])) {
                return $this->downloadSheet('payroll-errors', ['Row', 'Problem'], $preview['errors']);
            }
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->denied();
    }

    public function submit(int $companyId)
    {
        try {
            [$org, $scope] = $this->payrollAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $actor = (int) auth()->id();
        $month = $this->request->getPost('month');
        $month = is_string($month) ? $month : '';
        $action = $this->request->getPost('operation');
        $back = site_url("organization/$companyId/payroll/inputs") . '?' . http_build_query(['month' => $month]);
        $service = new PayrollBatch(db_connect());
        try {
            if ($action === 'manual' || $action === 'preview') {
                if ($action === 'manual') {
                    $rows = PayrollBatch::manualRows($this->request->getPost('entries'));
                } else {
                    $file = $this->request->getFile('sheet');
                    if (! $file || ! $file->isValid() || $file->getSize() > 1048576 || strtolower($file->getClientExtension()) !== 'xlsx') {
                        throw new DomainException('Choose an XLSX workbook up to 1 MB.');
                    }
                    $rows = (new EmployeeWorkbook())->rows($file->getTempName(), template: PayrollBatch::HEADERS);
                }
                $preview = $service->preview($scope, $actor, $month, $org['currency'], $rows);
                session()->set('payroll_sheet', $preview + ['actor' => $actor, 'scope' => $scope,
                    'token' => bin2hex(random_bytes(16)), 'expires' => time() + 900]);
                return redirect()->to($back . '#batch-preview');
            }
            $preview = PayrollBatch::pending($scope, $actor);
            if (! $preview || $preview['month'] !== $month || $preview['token'] !== $this->request->getPost('preview')
                || ! in_array($action, ['apply', 'cancel'], true)) {
                throw new DomainException('This preview expired or changed. Upload the file again.');
            }
            if ($action === 'apply') {
                $service->apply($scope, $actor, $preview);
            }
            session()->remove('payroll_sheet');
            return redirect()->to($back)->with('admin_notice', $action === 'apply'
                ? count($preview['items']) . ' drafts created. Review and submit them individually.' : 'Preview discarded.');
        } catch (DomainException $error) {
            return redirect()->to($back)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            return redirect()->to($back)->with('admin_error', 'Import unavailable. Check existing inputs before retrying.');
        }
    }

    private function downloadSheet(string $name, array $columns, array $rows)
    {
        $bytes = (new ExcelReport())->render($columns, $rows, count($columns) === 2 ? [12, 85] : [25, 18, 18, 18, 48]);
        return $this->response->download("$name.xlsx", $bytes, true)->setHeader('Cache-Control', 'private, no-store');
    }
}
