<?php

namespace App\Modules\Payroll\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Payroll\Services\BangladeshPayroll;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Models\PayrollBankLayoutModel;
use App\Modules\Payroll\Models\PayrollFilingEventModel;
use App\Modules\Payroll\Services\PayrollFinalPresenter;
use App\Modules\Payroll\Services\PayrollFinalRuns;
use App\Modules\Payroll\Services\PayrollRunNavigation;
use App\Modules\Payroll\Services\PayrollBankFiles;
use App\Modules\Payroll\Services\PayrollFilingReports;
use App\Modules\Payroll\Services\PayrollPreparation;
use App\Modules\Payroll\Services\PayrollRunSnapshot;
use App\Modules\Payroll\Services\PayrollStatutoryPolicies;
use App\Modules\Payroll\Services\PayrollStatutoryReconciliation;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class PayrollFinalRunController extends PayrollOrganizationController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $model = new PayrollFinalRunModel();
        if (! $model->ready() || ! PayrollStatutoryPolicies::supportsCountry($org)) {
            return $this->unavailable('Final payroll requires a supported country and the latest payroll migrations.');
        }
        $month = PayrollPreparation::month($this->request->getGet('month'), new DateTimeZone($org['timezone']));
        $state = $this->request->getGet('state');
        $filters = [
            'state' => is_string($state) && isset(PayrollFinalPresenter::FILTERS[$state]) ? $state : '',
            'month' => $month?->format('Y-m') ?? '', 'page' => min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1),
        ];
        $records = $model->register($scope, $filters['state'], $month?->format('Y-m-d'), ($filters['page'] - 1) * 25);
        // Verify one scoped snapshot at a time and keep just the two history totals.
        $reader = new PayrollRunSnapshot(db_connect());
        foreach (array_slice($records, 0, 25) as $index => $record) {
            $saved = $model->record($scope, (int) $record['id']);
            if (! $saved || $saved['state'] !== $record['state']) {
                continue;
            }
            try {
                $snapshot = $reader->read($saved);
                $records[$index]['people'] = count($snapshot['people']);
                $records[$index]['net'] = \App\Modules\Payroll\Services\EmployeePayrollProfilePresenter::money(
                    $snapshot['totals']['net'], $snapshot['currency']);
            } catch (DomainException | \JsonException) {
                $records[$index]['net'] = 'Verification required';
            }
        }
        $register = (new PayrollFinalPresenter($companyId))->register(
            $records, $filters, $model->registerCounts($scope, $month?->format('Y-m-d')),
        );
        $register['draftRunsUrl'] = site_url("organization/$companyId/payroll/drafts")
            . ($month === null ? '' : '?' . http_build_query(['month' => $filters['month']]));
        $delivery = [['label' => 'Open draft runs', 'href' => $register['draftRunsUrl'], 'icon' => 'file']];
        if ($month) {
            $delivery[] = ['label' => 'All payroll months', 'href' => site_url("organization/$companyId/payroll/final"), 'icon' => 'calendar'];
        }
        if ((new PayrollBankLayoutModel())->ready() && array_intersect(
            [PayrollFinalRuns::PREPARE, PayrollFinalRuns::APPROVE, PayrollBankFiles::EXPORT], $permissions,
        ) !== []) {
            $delivery[] = ['label' => 'Bank layouts', 'href' => site_url("organization/$companyId/payroll/bank-layouts"), 'icon' => 'file', 'quiet' => true];
        }
        if ((new PayrollFilingEventModel())->ready() && in_array(PayrollFilingReports::PERMISSION, $permissions, true)) {
            $delivery[] = ['label' => 'Statutory filings', 'href' => site_url("organization/$companyId/payroll/filings"), 'icon' => 'audit', 'quiet' => true];
        }
        return $this->finalPage(compact('org', 'permissions', 'register') + [
            'secondaryRecordActions' => $delivery,
            'pageDescription' => 'Open a locked run to record an external payment or publish employee payslips.',
        ], 'Payslips & Payments', 'final_payroll_runs', [
            'label' => 'Process Payroll', 'icon' => 'calendar',
            'href' => site_url("organization/$companyId/payroll/preparation")
                . ($month ? '?month=' . $filters['month'] : ''),
        ]);
    }

    public function proposal(int $companyId, int $draft, int $calculation)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $model = new PayrollFinalRunModel($db);
        if (! $model->ready() || ! PayrollStatutoryPolicies::supportsCountry($org)) {
            return $this->unavailable('Final payroll requires a supported country and the latest payroll migrations.');
        }
        try {
            $period = BangladeshPayroll::supports($org)
                ? (new BangladeshPayroll($db))->context($scope, $draft, $calculation)['snapshot']['month']
                : (new PayrollStatutoryReconciliation($db))->context($scope, $draft, $calculation)['calculation']['month'];
        } catch (DomainException $error) {
            return $this->unavailable($error->getMessage());
        }
        $snapshot = null;
        $block = null;
        $active = $model->active($scope, $period);
        $builder = new PayrollRunSnapshot($db);
        if ($active === null) {
            try {
                $actor = (int) auth()->id();
                $snapshot = $builder->build($scope, $org, $draft, $calculation, $actor, new DateTimeImmutable());
                (new PayrollFinalRuns($db))->requireSeparateActor($scope, $actor, $snapshot);
            } catch (DomainException $error) {
                $block = $error->getMessage();
            }
        }
        $path = "organization/$companyId/payroll/drafts/$draft/calculation/$calculation";
        $proposal = (new PayrollFinalPresenter($companyId))->proposal(
            $path, $snapshot, $active, $block, in_array(PayrollFinalRuns::PREPARE, $permissions, true),
        );
        if ($proposal['form'] !== []) {
            $proposal['form']['source_hash'] = $builder->fingerprint($snapshot);
        }
        return $this->finalPage(compact('org', 'permissions', 'proposal') + [
            'processStage' => 'approval',
            'payrollMenuMonth' => substr($period, 0, 7),
            'runNavigation' => PayrollRunNavigation::forDraft($companyId, $draft, $period, 'final', [
                'calculation' => site_url($path),
                'statutory' => site_url($path . (BangladeshPayroll::supports($org) ? '/bangladesh' : '/statutory')),
            ]),
        ], 'Prepare final payroll', 'final_payroll_proposal', $proposal['primary']);
    }

    public function submit(int $companyId, int $draft, int $calculation)
    {
        try {
            [, $scope] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $back = site_url("organization/$companyId/payroll/drafts/$draft/calculation/$calculation/final");
        try {
            $id = (new PayrollFinalRuns(db_connect()))->submit(
                $scope, $draft, $calculation, (int) auth()->id(), $this->input('key'), $this->input('source_hash'),
                $this->input('reason'), new DateTimeImmutable(),
            );
            return redirect()->to(site_url("organization/$companyId/payroll/final/$id"))->with('admin_notice', 'Final payroll submitted for approval.');
        } catch (DomainException $error) {
            return redirect()->to($back)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            return $this->databaseError($back, $error);
        }
    }

    public function detail(int $companyId, int $id)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $model = new PayrollFinalRunModel($db);
        $run = $model->ready() ? $model->record($scope, $id) : null;
        if ($run === null) {
            return $this->unavailable();
        }
        try {
            $snapshot = (new PayrollRunSnapshot($db))->read($run);
        } catch (DomainException $error) {
            return $this->unavailable($error->getMessage());
        }
        $actor = (int) auth()->id();
        $employee = (new EmployeeModel($db))->idForAccount($scope, $actor);
        $actions = $employee !== null && isset($snapshot['people'][$employee]) ? []
            : (new PayrollFinalRuns($db))->actions($run, $snapshot, $permissions, $actor);
        $entry = (new PayrollFinalPresenter($companyId))->detail(
            $run, $snapshot, $actions, $this->request->getGet(), in_array(PayrollFinalRuns::SETTLE, $permissions, true), $employee,
        );
        if ($run['state'] === 'locked' && in_array(PayrollFinalRuns::SETTLE, $permissions, true)
            && class_exists(\ZipArchive::class) && class_exists(\XMLWriter::class)) {
            $entry['secondaryActions'][] = ['label' => 'Payroll register (Excel)', 'icon' => 'file',
                'href' => site_url("organization/$companyId/payroll/final/$id/register") . '?format=xlsx'];
            foreach (\App\Modules\Payroll\Services\PayrollReviewExports::TYPES as $report => $label) {
                if ($report === 'variation') {
                    $prior = (new DateTimeImmutable($run['month_start']))->modify('-1 month')->format('Y-m-d');
                    if (! $model->lockedForMonth($scope, $prior)) {
                        continue;
                    }
                }
                $entry['secondaryActions'][] = ['label' => "$label (Excel)", 'icon' => 'file',
                    'href' => site_url("organization/$companyId/payroll/final/$id/register") . "?report=$report"];
            }
        }
        if ($run['state'] === 'locked' && $run['published_at'] !== null && class_exists(\ZipArchive::class)
            && in_array(PayrollFinalRuns::SETTLE, $permissions, true)) {
            $entry['secondaryActions'][] = ['label' => 'Published payslips (ZIP)', 'icon' => 'file',
                'href' => site_url("organization/$companyId/payroll/final/$id/payslips")];
        }
        if ($run['state'] === 'locked' && array_intersect([PayrollBankFiles::EXPORT, PayrollFinalRuns::APPROVE], $permissions) !== []
            && (new PayrollBankLayoutModel())->ready()) {
            $entry['secondaryActions'][] = [
                'label' => 'Bank upload file', 'href' => site_url("organization/$companyId/payroll/final/$id/bank-file"), 'icon' => 'file',
            ];
        }
        $back = ['label' => 'All runs', 'href' => $entry['back'], 'icon' => 'list', 'quiet' => true];
        $secondary = $entry['primary'] === null ? $entry['secondaryActions'] : [$back, ...$entry['secondaryActions']];
        return $this->finalPage(compact('org', 'permissions', 'entry') + [
            'processStage' => $run['state'] === 'locked' ? 'payment' : 'approval',
            'secondaryRecordActions' => $secondary, 'payrollMenuMonth' => substr($run['month_start'], 0, 7),
        ],
            $entry['title'], 'final_payroll_detail', $entry['primary'] ?? $back);
    }

    public function change(int $companyId, int $id)
    {
        try {
            [, $scope] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $back = site_url("organization/$companyId/payroll/final/$id");
        try {
            (new PayrollFinalRuns(db_connect()))->change(
                $scope, $id, (int) auth()->id(), $this->input('action'), $this->request->getPost(), new DateTimeImmutable(),
            );
            $notice = match ($this->input('action')) {
                'settle' => 'Payment reconciliation recorded for this payroll run.',
                'publish' => 'Payslips published. Employees can now view their own payslips.',
                default => 'Final payroll action recorded.',
            };
            return redirect()->to($back)->with('admin_notice', $notice);
        } catch (DomainException $error) {
            return redirect()->to($back)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            return $this->databaseError($back, $error);
        }
    }

    private function finalPage(array $data, string $title, string $view, ?array $action = null)
    {
        return $this->page($data + [
            'section' => 'payroll-final', 'pageTitle' => $title, 'pageDescription' => '',
            'featureView' => 'App\Modules\Payroll\Views\\' . $view, 'primaryRecordAction' => $action,
        ]);
    }

    private function unavailable(string $message = 'Final payroll run unavailable.')
    {
        return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody($message);
    }

    private function databaseError(string $path, DatabaseException $error)
    {
        log_message('error', 'Final payroll update failed with database code {code}.', ['code' => $error->getCode()]);
        return redirect()->to($path)->with('admin_error', 'Unable to save the payroll action. Check the current run before retrying.');
    }
}
