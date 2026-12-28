<?php

namespace App\Modules\Payroll\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollFilingEventModel;
use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;
use App\Modules\Payroll\Services\BangladeshPayroll;
use App\Modules\Payroll\Services\PayrollFilingReports;
use App\Modules\Payroll\Services\PayrollEcrFile;
use App\Modules\Payroll\Services\PayrollStatutoryPolicies;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class PayrollFilingController extends PayrollOrganizationController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions] = $this->access($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$companyId/payroll/filings";
        $back = site_url("organization/$companyId/payroll/final");
        $branches = array_column((new OrganizationReadModel())->branches($scope), 'name', 'id');
        $db = db_connect();
        $now = new DateTimeImmutable('now', new DateTimeZone($org['timezone']));
        $isBangladesh = BangladeshPayroll::supports($org);
        $schemes = PayrollStatutoryPolicies::schemes($org);
        $query = $this->request->getGet();
        $scheme = is_string($query['scheme'] ?? null) && isset($schemes[$query['scheme']]) ? $query['scheme'] : array_key_first($schemes);
        $period = is_string($query['period'] ?? null) ? $query['period'] : $now->format('Y-m');
        $branch = RecordQuery::positiveId($query['branch'] ?? null) ?? 0;
        $history = [];
        $report = null;
        $block = null;
        $form = null;
        $options = [];
        $download = null;
        $ecr = null;
        $portal = PayrollFilingReports::PORTALS[$scheme] ?? null;
        if ($isBangladesh) {
            $portal = 'https://nbr.gov.bd/regulations/rules/income-tax-rules/eng';
        } elseif ($scheme === 'tds' && $period < '2026-04') {
            $portal = 'https://www.incometax.gov.in/';
        }
        try {
            if ($scheme === 'pt' && ! isset($branches[$branch])) {
                throw new DomainException('Choose the registered branch for the professional tax workpaper.');
            }
            $report = (new PayrollFilingReports($db))->prepare($scope, $org, $scheme, $period, $branch);
            $filters = ['scheme' => $scheme, 'period' => $report['period'], 'branch' => $report['branch']];
            if ($report['ecrRoster'] !== []) {
                if (($query['download'] ?? '') === 'ecr-template') {
                    return $this->response->download('epfo-ecr-supplement.csv', (new PayrollEcrFile())->template($report))
                        ->setHeader('Cache-Control', 'private, no-store');
                }
                $ecr = [
                    'template' => site_url($path) . '?' . http_build_query($filters + ['download' => 'ecr-template']),
                    'destination' => "$path/ecr", 'form' => ['period' => $report['period'], 'branch' => (string) $report['branch']],
                ];
            }
            if ($report['rows'] > 0) {
                $download = site_url($path) . '?' . http_build_query($filters + ['download' => '1']);
                if (($query['download'] ?? '') === '1') {
                    (new Administration($db))->record((int) auth()->id(), 'payroll_filing.workpaper_exported', $report['runs'][0], $scope, null, [
                        'scheme' => $scheme, 'period' => $report['period'], 'runs' => $report['runs'],
                    ]);
                    $name = str_replace(':', '-', $report['key']) . '-workpaper.csv';
                    return $this->response->download($name, $report['body'])->setHeader('Cache-Control', 'private, no-store');
                }
            }
            unset($report['body'], $report['ecrRoster']);
            $report['employeeLabel'] = EmployeePayrollProfilePresenter::money($report['employee'], $org['currency']);
            $report['employerLabel'] = EmployeePayrollProfilePresenter::money($report['employer'], $org['currency']);
            $history = (new PayrollFilingEventModel($db))->history($scope, $report['key']);
            $last = $history[0] ?? null;
            $waiting = ($last['state'] ?? null) === 'submitted';
            $options = $waiting ? ['accepted' => 'Accepted by authority', 'rejected' => 'Rejected by authority']
                : ($report['rows'] > 0 ? ['submitted' => 'Submitted to authority'] : []);
            if ($options !== []) {
                $form = array_map('strval', $filters) + [
                    'previous_id' => (string) ($last['id'] ?? 0), 'report_hash' => $waiting ? $last['report_hash'] : $report['hash'],
                ];
            }
        } catch (DomainException $error) {
            $block = $error->getMessage();
        }
        $primary = $form === null ? null : ['label' => 'Record filing status', 'href' => '#record-filing', 'icon' => 'audit', 'editor' => true];
        $secondary = [['label' => 'Final payroll', 'href' => $back, 'icon' => 'file', 'quiet' => true]];
        if ($portal !== null) {
            $secondary[] = ['label' => 'Official portal guidance', 'href' => $portal, 'icon' => 'file', 'newTab' => true];
        }
        $primary ??= array_shift($secondary);
        return $this->page(compact(
            'org', 'permissions', 'path', 'branches', 'schemes', 'scheme', 'period', 'branch', 'report',
            'block', 'download', 'history', 'form', 'options', 'ecr', 'isBangladesh',
        ) + [
            'section' => 'payroll-final', 'pageTitle' => 'Statutory filings', 'primaryRecordAction' => $primary,
            'payrollMenuMonth' => $period,
            'secondaryRecordActions' => $secondary,
            'featureView' => 'App\Modules\Payroll\Views\statutory_filings',
        ]);
    }

    public function record(int $companyId)
    {
        try {
            [, $scope] = $this->access($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $scheme = $this->input('scheme');
        $period = $this->input('period');
        $branch = RecordQuery::positiveId($this->input('branch')) ?? 0;
        $path = site_url("organization/$companyId/payroll/filings") . '?' . http_build_query(compact('scheme', 'period', 'branch'));
        try {
            (new PayrollFilingReports(db_connect()))->record($scope, (int) auth()->id(), $scheme, $period, $branch, $this->request->getPost());
            return redirect()->to($path)->with('admin_notice', 'Filing status recorded.');
        } catch (DomainException $error) {
            return redirect()->to($path)->with('admin_error', $error->getMessage());
        }
    }

    public function ecr(int $companyId)
    {
        try {
            [$org, $scope] = $this->access($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $period = $this->input('period');
        $branch = RecordQuery::positiveId($this->input('branch')) ?? 0;
        $file = $this->request->getFile('supplement');
        $db = db_connect();
        try {
            if ($file === null || ! $file->isValid() || $file->getSize() > 2000000) {
                throw new DomainException('Choose the completed ECR supplement CSV, up to 2 MB.');
            }
            $raw = file_get_contents($file->getTempName());
            $report = (new PayrollFilingReports($db))->prepare($scope, $org, 'pf', $period, $branch);
            $body = (new PayrollEcrFile())->generate($report, $raw === false ? '' : $raw);
        } catch (DomainException $error) {
            $back = site_url("organization/$companyId/payroll/filings") . '?' . http_build_query(['scheme' => 'pf', 'period' => $period, 'branch' => $branch]);
            return redirect()->to($back)->with('admin_error', $error->getMessage());
        }
        (new Administration($db))->record((int) auth()->id(), 'payroll_filing.ecr_exported', $report['runs'][0], $scope, null, [
            'period' => $report['period'], 'branch_id' => $report['branch'], 'file_hash' => hash('sha256', $body),
        ]);
        $name = 'epfo-ecr-' . $report['period'] . ($branch > 0 ? "-branch-$branch" : '') . '.txt';
        return $this->response->download($name, $body)->setHeader('Cache-Control', 'private, no-store');
    }

    public function download(int $companyId, int $id)
    {
        try {
            [, $scope] = $this->access($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        try {
            $workpaper = (new PayrollFilingReports($db))->filedWorkpaper($scope, $id);
        } catch (DomainException) {
            return $this->response->setStatusCode(409)->setHeader('Cache-Control', 'no-store')->setBody('The workpaper failed verification.');
        }
        if ($workpaper === null) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody('The filed workpaper is unavailable.');
        }
        (new Administration($db))->record((int) auth()->id(), 'payroll_filing.snapshot_exported', $id, $scope, null, null);
        return $this->response->download($workpaper['filename'], $workpaper['body'])->setHeader('Cache-Control', 'private, no-store');
    }

    private function access(int $companyId): array
    {
        $access = $this->payrollAttendanceAccess($companyId);
        if (! in_array(PayrollFilingReports::PERMISSION, $access[2], true)
            || ! PayrollStatutoryPolicies::supportsCountry($access[0]) || ! (new PayrollFilingEventModel())->ready()) {
            throw new DomainException('Statutory filing access is required.');
        }
        return $access;
    }
}
