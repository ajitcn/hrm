<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Payroll\Models\PayrollAttendanceSheetModel;
use App\Modules\Payroll\Models\PayrollDraftRunModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Services\PayrollAttendanceEvidence;
use App\Modules\Payroll\Services\PayrollDraftRunPresenter;
use App\Modules\Payroll\Services\PayrollDraftRuns;
use App\Modules\Payroll\Services\PayrollDraftRemoval;
use App\Modules\Payroll\Services\PayrollRunNavigation;
use App\Modules\Payroll\Services\PayrollPreparation;
use CodeIgniter\Database\Exceptions\DatabaseException;
use App\Modules\Payroll\Services\PayrollQuickStart;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class PayrollDraftRunController extends PayrollOrganizationController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions] = $this->draftAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$companyId/payroll/drafts";
        $zone = new DateTimeZone($org['timezone']);
        $default = new DateTimeImmutable('first day of this month', $zone);
        $requested = $this->request->getGet('month');
        $month = $requested === null || $requested === '' ? $default : PayrollPreparation::month($requested, $zone);
        if ($month === null) {
            return redirect()->to(site_url($path))->with('admin_error', 'Choose a valid payroll month.');
        }

        $db = db_connect();
        $runs = new PayrollDraftRuns($db);
        $page = [
            'section' => 'payroll-drafts', 'navigationKey' => 'payroll-preparation', 'pageTitle' => 'Draft payroll runs',
            'payrollMenuMonth' => $month->format('Y-m'),
            'pageDescription' => 'Review salary, adjustments and attendance before calculating pay.',
            'featureView' => 'App\Modules\Payroll\Views\payroll_draft_run',
        ];
        if (! $runs->storageReady()) {
            return $this->page(compact('org', 'permissions') + $page + ['draft' => null]);
        }

        $model = new PayrollDraftRunModel($db);
        $presenter = new PayrollDraftRunPresenter($path, $companyId);
        $filters = $presenter->filters($this->request->getGet(), false);
        $snapshot = $runs->preview($scope, $org, $month);
        $latest = $model->latest($scope, $snapshot['month']);
        $history = $filters['view'] === 'history' ? $model->history($scope, $snapshot['month'], ($filters['page'] - 1) * 25) : [];
        $locked = (new PayrollFinalRunModel($db))->locked($scope, $snapshot['month']);
        $draft = $presenter->preview($snapshot, $runs->hash($snapshot), $latest, $history, $filters, $locked);

        return $this->page(compact('org', 'permissions', 'draft') + $page + [
            'primaryRecordAction' => $draft['primary'], 'secondaryRecordActions' => $draft['secondary'],
        ]);
    }

    public function capture(int $companyId)
    {
        try {
            $start = $this->input('next') === 'attendance';
            [, $scope] = $start ? $this->payrollAttendanceAccess($companyId) : $this->draftAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$companyId/payroll/drafts";
        $period = $this->input('month');
        $back = site_url($path) . '?' . http_build_query(['month' => $period]);
        try {
            if ($start) {
                $back = site_url("organization/$companyId/payroll/preparation") . '?' . http_build_query(['month' => $period]);
                $id = (new PayrollQuickStart(db_connect()))->start(
                    $scope, (int) auth()->id(), $period, $this->input('request_key'), $this->input('source_hash'), $this->input('reason'),
                    $this->input('leave_pay') ?: 'review',
                );
                return redirect()->to(site_url("$path/$id/attendance"))
                    ->with('admin_notice', 'Payroll prepared. Review payable days before locking attendance.');
            }
            $runs = new PayrollDraftRuns(db_connect());
            $id = $runs->capture(
                $scope, (int) auth()->id(), $period, $this->input('request_key'), $this->input('source_hash'), $this->input('reason'),
            );
            return redirect()->to(site_url("$path/$id"))->with('admin_notice', 'Payroll draft captured.');
        } catch (DomainException $error) {
            return redirect()->to($back)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Payroll draft capture failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to($back)->with('admin_error', 'Unable to capture the draft. Reload the month and check its history.');
        }
    }

    public function detail(int $companyId, int $id)
    {
        try {
            [$org, $scope, $permissions] = $this->draftAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $model = new PayrollDraftRunModel($db);
        $record = $db->tableExists('hr_payroll_draft_runs') ? $model->record($scope, $id) : null;
        if ($record === null) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody('Payroll draft unavailable.');
        }
        $runs = new PayrollDraftRuns($db);
        $path = "organization/$companyId/payroll/drafts";
        $presenter = new PayrollDraftRunPresenter($path, $companyId);
        $filters = $presenter->filters($this->request->getGet(), true);
        try {
            $snapshot = $runs->read($record);
            $prior = $filters['view'] === 'changes' ? $model->previous($scope, $record['month_start'], (int) $record['revision']) : null;
            $previous = $prior === null ? null : $runs->read($prior);
        } catch (DomainException $error) {
            return $this->response->setStatusCode(409)->setHeader('Cache-Control', 'no-store')->setBody($error->getMessage());
        }
        $draft = $presenter->saved($record, $snapshot, $prior, $previous, $filters);
        $live = ['label' => 'Live inputs', 'href' => $draft['latestUrl'], 'icon' => 'list'];
        $primary = $live;
        $secondary = [];
        $runLinks = [];
        try {
            $this->payrollAttendanceAccess($companyId);
            $reconcile = ['label' => 'Reconcile attendance', 'href' => site_url("$path/$id/attendance"), 'icon' => 'calendar'];
            $calculate = ['label' => 'Draft calculation', 'href' => site_url("$path/$id/calculation"), 'icon' => 'file'];
            $runLinks = ['attendance' => $reconcile['href'], 'calculation' => $calculate['href']];
            $primary = $reconcile;
            $secondary = [$calculate, $live];
            $finalRuns = new PayrollFinalRunModel($db);
            $final = $finalRuns->ready() ? $finalRuns->activeStatus($scope, $snapshot['month']) : null;
            if (($final['state'] ?? null) === 'locked') {
                $primary = [
                    'label' => 'Open final payroll', 'icon' => 'audit',
                    'href' => site_url("organization/$companyId/payroll/final/" . (int) $final['id']),
                ];
                $runLinks['final'] = $primary['href'];
                $secondary = [$reconcile, $live];
            } elseif ($db->tableExists('hr_payroll_attendance_sheets')) {
                $lock = (new PayrollAttendanceSheetModel($db))->lockedForMonth($scope, $snapshot['month']);
                $lockedDraft = $lock === null ? null : $model->record($scope, (int) $lock['draft_id']);
                if ($lockedDraft !== null && PayrollAttendanceEvidence::roster($runs->read($lockedDraft)['people'])
                    === PayrollAttendanceEvidence::roster($snapshot['people'])) {
                    $primary = $calculate;
                    $secondary = [$reconcile, $live];
                }
            }
        } catch (DomainException) {
            // The next step is optional when attendance access or its saved sources are unavailable.
        }
        if ($draft['prior'] !== null) {
            $secondary[] = ['label' => 'Open prior draft', 'href' => $draft['prior']['url'], 'icon' => 'file'];
        }

        $removal = (new PayrollDraftRemoval($db))->confirmation($scope, $record, $permissions);
        if ($removal !== null) {
            $secondary[] = PayrollDraftRemoval::ACTION;
        }
        return $this->page(compact('org', 'permissions', 'draft', 'removal') + [
            'section' => 'payroll-drafts', 'navigationKey' => 'payroll-preparation', 'pageTitle' => $draft['title'],
            'payrollMenuMonth' => substr($snapshot['month'], 0, 7),
            'runNavigation' => PayrollRunNavigation::forDraft($companyId, $id, $snapshot['month'], 'draft', $runLinks),
            'pageDescription' => 'Captured payroll inputs for reconciliation.',
            'featureView' => 'App\Modules\Payroll\Views\payroll_draft_run',
            'primaryRecordAction' => $primary, 'secondaryRecordActions' => $secondary,
        ]);
    }

    public function remove(int $companyId, int $id)
    {
        try {
            [, $scope] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = site_url("organization/$companyId/payroll/drafts");
        try {
            $month = (new PayrollDraftRemoval(db_connect()))->remove(
                $scope, (int) auth()->id(), $id, $this->input('token'), $this->input('reason'),
            );
            return redirect()->to($path . '?month=' . $month)->with('admin_notice', 'Draft removed. Payroll inputs are unchanged.');
        } catch (DomainException $error) {
            return redirect()->to($path)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            return $this->payrollWriteError($path, $error);
        }
    }

    private function draftAccess(int $companyId): array
    {
        [$org, $scope, $permissions] = $this->payrollAccess($companyId);
        [, , , $branches] = $this->authorize($companyId, 'attendance');
        if ($branches !== null) {
            throw new DomainException('Company-wide attendance access is required for payroll drafts.');
        }
        return [$org, $scope, $permissions];
    }
}
