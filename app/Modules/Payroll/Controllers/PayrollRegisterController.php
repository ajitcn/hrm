<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;
use App\Modules\Payroll\Services\PayrollFinalRuns;
use App\Modules\Payroll\Services\PayrollRunSnapshot;
use DomainException;

final class PayrollRegisterController extends PayrollOrganizationController
{
    public function download(int $companyId, int $id)
    {
        try {
            [, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        if (! in_array(PayrollFinalRuns::SETTLE, $permissions, true)) {
            return $this->denied();
        }
        $db = db_connect();
        $model = new PayrollFinalRunModel($db);
        $run = $model->ready() ? $model->record($scope, $id) : null;
        if ($run === null || $run['state'] !== 'locked') {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody('Locked payroll register unavailable.');
        }
        try {
            $snapshot = (new PayrollRunSnapshot($db))->read($run);
        } catch (DomainException $error) {
            return $this->response->setStatusCode(409)->setHeader('Cache-Control', 'no-store')->setBody($error->getMessage());
        }
        $report = $this->request->getGet('report');
        if (is_string($report) && $report !== '') {
            try {
                $bytes = (new \App\Modules\Payroll\Services\PayrollReviewExports($db))->render($scope, $run, $snapshot, $report);
            } catch (DomainException $error) {
                return redirect()->to(site_url("organization/$companyId/payroll/final/$id"))->with('admin_error', $error->getMessage());
            }
            (new Administration($db))->record((int) auth()->id(), 'payroll_run.register_exported', $id, $scope, null,
                ['month' => $snapshot['month'], 'format' => 'xlsx', 'report' => $report]);
            return $this->response->download("payroll-$report-$id.xlsx", $bytes, true)->setHeader('Cache-Control', 'private, no-store');
        }
        $stream = fopen('php://temp', 'w+');
        fputcsv($stream, [
            'Run', 'Payroll month', 'Employee number', 'Employee', 'Branch', 'Currency',
            'Gross earnings', 'Reimbursements', 'Other deductions',
            ...($snapshot['currency'] === 'BDT' ? [] : ['PF employee', 'PF employer', 'ESI employee', 'ESI employer', 'Professional tax']),
            'Income tax withholding', 'Net pay',
        ], ',', '"', '');
        foreach ($snapshot['people'] as $person) {
            $lines = $person['statutoryLines'];
            $money = $person['money'];
            $values = [$money['gross'], $money['reimbursements'], $money['deductions'],
                ...($snapshot['currency'] === 'BDT' ? [] : [
                    $lines['pf']['employee'], $lines['pf']['employer'], $lines['esi']['employee'], $lines['esi']['employer'], $lines['pt']['employee'],
                ]), $lines['tds']['employee'], $money['net']];
            $decimal = array_map(EmployeePayrollProfilePresenter::decimal(...), $values);
            fputcsv($stream, [$id, substr($snapshot['month'], 0, 7), $this->safe($person['number'] ?? ''),
                $this->safe($person['name']), $this->safe($person['branch']), $snapshot['currency'], ...$decimal], ',', '"', '');
        }
        rewind($stream);
        if ($this->request->getGet('format') === 'xlsx') {
            try {
                $headers = fgetcsv($stream, 0, ',', '"', '');
                $rows = static function () use ($stream): \Generator {
                    while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                        yield $row;
                    }
                };
                $bytes = (new \App\Modules\Reports\Services\ExcelReport())->render($headers, $rows(), array_fill(0, count($headers), 23));
            } catch (DomainException $error) {
                return $this->response->setStatusCode(409)->setHeader('Cache-Control', 'no-store')->setBody($error->getMessage());
            } finally {
                fclose($stream);
            }
            (new Administration($db))->record((int) auth()->id(), 'payroll_run.register_exported', $id, $scope, null,
                ['month' => $snapshot['month'], 'format' => 'xlsx']);
            return $this->response->download("payroll-register-$id.xlsx", $bytes, true)->setHeader('Cache-Control', 'private, no-store');
        }
        $csv = stream_get_contents($stream);
        fclose($stream);
        (new Administration($db))->record((int) auth()->id(), 'payroll_run.register_exported', $id, $scope, null, ['month' => $snapshot['month']]);
        return $this->response->download("payroll-register-$id.csv", $csv)->setHeader('Cache-Control', 'private, no-store');
    }

    private function safe(string $value): string
    {
        return preg_match('/\A[\s\x00-\x1f]*[=+\-@]|\A[\t\r\n]/u', $value) ? "'" . $value : $value;
    }
}
