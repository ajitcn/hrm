<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Payroll\Models\PayrollDraftCalculationModel;
use App\Modules\Payroll\Models\PayrollDraftRunModel;
use App\Modules\Payroll\Models\PayrollStatutoryPolicyModel;
use App\Modules\Payroll\Models\PayrollStatutoryReconciliationModel;
use App\Modules\Payroll\Services\PayrollDraftCalculationPresenter;
use App\Modules\Payroll\Services\BangladeshPayroll;
use App\Modules\Payroll\Services\PayrollDraftCalculations;
use App\Modules\Payroll\Services\PayrollDraftRuns;
use App\Modules\Payroll\Services\PayrollRunNavigation;
use App\Modules\Payroll\Services\PayrollStatutoryPolicies;
use App\Modules\Payroll\Services\PayrollStatutoryReadiness;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DomainException;

final class PayrollDraftCalculationController extends PayrollOrganizationController
{
    public function index(int $companyId, int $draftId)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }

        $db = db_connect();
        $draft = (new PayrollDraftRunModel($db))->record($scope, $draftId);
        if ($draft === null) {
            return $this->unavailable();
        }
        $presenter = new PayrollDraftCalculationPresenter($companyId, $draftId);
        $filters = $presenter->filters($this->request->getGet(), false);
        $model = new PayrollDraftCalculationModel($db);
        $service = new PayrollDraftCalculations($db);
        $preview = null;
        $saved = null;
        $block = null;
        $ready = $db->tableExists('hr_payroll_calculation_drafts') && $db->tableExists('hr_payroll_attendance_events');
        if (! $ready) {
            $block = 'Apply the payroll migrations before using draft calculation.';
        } elseif ($filters['view'] !== 'history') {
            try {
                $preview = $service->preview($scope, $org, $draft, (int) auth()->id(), new DateTimeImmutable());
                $saved = $model->forSources($scope, $draftId, $preview['attendanceId'], $preview['formula']);
            } catch (DomainException $error) {
                $block = $error->getMessage();
            }
        }
        $history = $ready && $filters['view'] === 'history' ? $model->history($scope, $draftId, ($filters['page'] - 1) * 25) : [];
        $calculation = $presenter->workspace($draft, $filters, $preview, $history, $saved, $block);
        if ($preview !== null && $calculation['primary'] !== null) {
            $calculation['capture'] = ['source_hash' => $service->fingerprint($preview)];
            if ($calculation['hasBalance'] && $this->reviewPath($org) !== null) {
                $calculation['capture']['next'] = 'review';
            }
        }
        $statutory = $preview === null ? null : $this->statutory($scope, $org, $draft, $preview, true);
        return $this->calculationPage(compact('org', 'permissions', 'calculation', 'statutory'), $companyId, $draftId, $draft['month_start']);
    }

    public function save(int $companyId, int $draftId)
    {
        try {
            [$org, $scope] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $target = site_url("organization/$companyId/payroll/drafts/$draftId/calculation");
        try {
            $id = (new PayrollDraftCalculations(db_connect()))->save(
                $scope, $draftId, (int) auth()->id(), $this->input('source_hash'), $this->input('reason'), new DateTimeImmutable(),
            );
            $review = $this->input('next') === 'review' ? $this->reviewPath($org) : null;
            $destination = $review === null ? "$target/$id" : "$target/$id/$review";
            return redirect()->to($destination)->with('admin_notice', 'Draft payroll calculation saved.');
        } catch (DomainException $error) {
            return redirect()->to($target)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Draft payroll calculation failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to($target)->with('admin_error', 'Unable to save the calculation. Reload the preview before trying again.');
        }
    }

    public function detail(int $companyId, int $draftId, int $id)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $draft = (new PayrollDraftRunModel($db))->record($scope, $draftId);
        $record = $db->tableExists('hr_payroll_calculation_drafts')
            ? (new PayrollDraftCalculationModel($db))->record($scope, $draftId, $id) : null;
        if ($draft === null || $record === null) {
            return $this->unavailable();
        }
        try {
            $preview = (new PayrollDraftCalculations($db))->read($record);
        } catch (DomainException $error) {
            return $this->response->setStatusCode(409)->setHeader('Cache-Control', 'no-store')->setBody($error->getMessage());
        }
        $presenter = new PayrollDraftCalculationPresenter($companyId, $draftId);
        $filters = $presenter->filters($this->request->getGet(), true);
        $calculation = $presenter->workspace($draft, $filters, $preview, [], null, null, $record);
        $review = $calculation['hasBalance'] ? $this->reviewPath($org) : null;
        if ($review === 'statutory') {
            $calculation['reconciliationUrl'] = site_url("organization/$companyId/payroll/drafts/$draftId/calculation/$id/statutory");
        } elseif ($review === 'bangladesh') {
            $calculation['bangladeshUrl'] = site_url("organization/$companyId/payroll/drafts/$draftId/calculation/$id/bangladesh");
        }
        $statutory = $this->statutory($scope, $org, $draft, $preview, false);
        return $this->calculationPage(compact('org', 'permissions', 'calculation', 'statutory'), $companyId, $draftId, $draft['month_start']);
    }

    private function statutory(array $scope, array $org, array $draft, array $preview, bool $live): ?array
    {
        if (! PayrollStatutoryPolicies::supports($org)) {
            return null;
        }
        $db = db_connect();
        $source = (new PayrollDraftRuns($db))->read($draft);
        $pending = [];
        $model = new PayrollStatutoryPolicyModel($db);
        if ($live && $model->ready()) {
            $branches = array_values(array_unique(array_column($source['people'], 'branchId')));
            $pending = $model->effective($scope, $source['month'], $branches, 'pending');
        }
        $path = "organization/{$scope['company_id']}/payroll/statutory";
        return (new PayrollStatutoryReadiness())->present($source, $preview, $pending, $path);
    }

    private function calculationPage(array $data, int $companyId, int $draftId, string $month)
    {
        $calculation = $data['calculation'];
        $links = [];
        foreach ([
            'reconciliationUrl' => 'Statutory reconciliation', 'bangladeshUrl' => 'Bangladesh payroll workpaper',
            'savedUrl' => 'Open saved calculation', 'previewUrl' => 'Live preview', 'lockUrl' => 'Payroll attendance', 'draftUrl' => 'Payroll draft',
        ] as $key => $label) {
            if (isset($calculation[$key])) {
                $links[] = ['label' => $label, 'href' => $calculation[$key], 'icon' => 'file'];
            }
        }
        $primary = $calculation['primary'] ?? array_shift($links);
        return $this->page($data + [
            'section' => 'payroll-calculation', 'navigationKey' => 'payroll-preparation', 'pageTitle' => 'Draft payroll calculation',
            'pageDescription' => 'Review earnings, reimbursements and approved deductions by employee.',
            'featureView' => 'App\Modules\Payroll\Views\payroll_draft_calculation',
            'primaryRecordAction' => $primary, 'secondaryRecordActions' => $links,
            'payrollMenuMonth' => substr($month, 0, 7),
            'runNavigation' => PayrollRunNavigation::forDraft($companyId, $draftId, $month, 'calculation', [
                'attendance' => $calculation['lockUrl'] ?? null,
                'statutory' => $calculation['reconciliationUrl'] ?? $calculation['bangladeshUrl'] ?? null,
            ]),
        ]);
    }

    private function reviewPath(array $org): ?string
    {
        $db = db_connect();
        if (PayrollStatutoryPolicies::supports($org) && (new PayrollStatutoryReconciliationModel($db))->ready()) {
            return 'statutory';
        }
        return BangladeshPayroll::supports($org) && $db->tableExists('hr_payroll_bd_workpapers') ? 'bangladesh' : null;
    }

    private function unavailable()
    {
        return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody('Payroll calculation unavailable.');
    }
}
