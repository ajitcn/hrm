<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Payroll\Models\PayrollStatutoryReconciliationModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Services\PayrollStatutoryAmounts;
use App\Modules\Payroll\Services\PayrollRunNavigation;
use App\Modules\Payroll\Services\PayrollStatutoryPolicies;
use App\Modules\Payroll\Services\PayrollStatutoryReconciliation;
use App\Modules\Payroll\Services\PayrollSubmission;
use App\Modules\Payroll\Services\PayrollStatutoryReconciliationPresenter;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class PayrollStatutoryReconciliationController extends PayrollOrganizationController
{
    public function index(int $companyId, int $draftId, int $calculationId)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $model = new PayrollStatutoryReconciliationModel($db);
        if (! PayrollStatutoryPolicies::supports($org) || ! $model->ready()) {
            return $this->unavailable('Statutory reconciliation requires an India organization and the payroll migrations.');
        }
        $service = new PayrollStatutoryReconciliation($db);
        try {
            $context = $service->context($scope, $draftId, $calculationId);
        } catch (DomainException $error) {
            return $this->unavailable($error->getMessage());
        }
        $presenter = new PayrollStatutoryReconciliationPresenter($this->calculationPath($companyId, $draftId, $calculationId));
        $workspace = $presenter->workspace(
            $context, $model->latestForCalculation($scope, $calculationId), $this->request->getGet(),
            $this->currentProblem($service, $scope, $org, $context),
        );
        if ($workspace['readyForFinal'] && (new PayrollFinalRunModel($db))->ready()) {
            $workspace['finalUrl'] = site_url($this->calculationPath($companyId, $draftId, $calculationId) . '/final');
        }
        $period = $context['calculation']['month'];
        return $this->page(compact('org', 'permissions', 'workspace') + [
            'section' => 'payroll-statutory-reconciliation', 'navigationKey' => 'payroll-preparation',
            'pageTitle' => 'Statutory reconciliation', 'pageDescription' => 'Review externally verified payroll amounts by employee.',
            'featureView' => 'App\Modules\Payroll\Views\statutory_reconciliation',
            'payrollMenuMonth' => substr($period, 0, 7),
            'runNavigation' => PayrollRunNavigation::forDraft($companyId, $draftId, $period, 'statutory', [
                'attendance' => site_url("organization/$companyId/payroll/drafts/{$context['calculation']['attendanceDraftId']}/attendance")
                    . '?' . http_build_query(['version' => $context['calculation']['attendanceVersion']]),
                'calculation' => site_url($this->calculationPath($companyId, $draftId, $calculationId)),
                'final' => $workspace['finalUrl'] ?? null,
            ]),
        ]);
    }

    public function employee(int $companyId, int $draftId, int $calculationId, int $employee)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $model = new PayrollStatutoryReconciliationModel($db);
        if (! PayrollStatutoryPolicies::supports($org) || ! $model->ready()) {
            return $this->unavailable('Statutory reconciliation requires an India organization and the payroll migrations.');
        }
        $service = new PayrollStatutoryReconciliation($db);
        try {
            $context = $service->context($scope, $draftId, $calculationId);
            $row = $service->subject($context, $employee);
            $subject = (new EmployeeModel($db))->requireInOrganization($scope, $employee);
        } catch (DomainException $error) {
            return $this->unavailable($error->getMessage());
        }
        $amounts = new PayrollStatutoryAmounts();
        $schemes = $amounts->requirements($context['source'], $context['calculation'], $employee);
        $history = $model->history($scope, $calculationId, $employee);
        $actor = (int) auth()->id();
        $block = $this->currentProblem($service, $scope, $org, $context);
        if ($service->filed($subject, $context['calculation']['month'])) {
            $block = 'A payslip is already under review or published for this employee and month.';
        }
        $actions = (int) $subject['user_id'] === $actor ? []
            : $service->actions($history[0] ?? null, $actor, $permissions, $block === null && $amounts->ready($schemes));
        $presenter = new PayrollStatutoryReconciliationPresenter($this->calculationPath($companyId, $draftId, $calculationId));
        $entry = $presenter->employee($employee, $row, $schemes, $history, $actions, new DateTimeZone($context['calculation']['timezone']), $block);
        $entry['canApproveNow'] = PayrollSubmission::allowed($scope, $actor, $permissions, PayrollStatutoryReconciliation::REVIEW);
        $calculationUrl = site_url($this->calculationPath($companyId, $draftId, $calculationId));
        $period = $context['calculation']['month'];
        return $this->page(compact('org', 'permissions', 'entry') + [
            'section' => 'payroll-statutory-reconciliation', 'navigationKey' => 'payroll-preparation',
            'pageTitle' => $entry['name'], 'pageDescription' => 'Statutory reconciliation · ' . $entry['branch'],
            'primaryRecordAction' => $entry['primary'], 'featureView' => 'App\Modules\Payroll\Views\statutory_reconciliation_employee',
            'payrollMenuMonth' => substr($period, 0, 7),
            'runNavigation' => PayrollRunNavigation::forDraft($companyId, $draftId, $period, 'statutory', [
                'calculation' => $calculationUrl,
                'statutory' => $calculationUrl . '/statutory',
            ]),
        ]);
    }

    public function change(int $companyId, int $draftId, int $calculationId, int $employee)
    {
        try {
            [, $scope] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $target = site_url($this->calculationPath($companyId, $draftId, $calculationId) . "/statutory/$employee");
        $actor = (int) auth()->id();
        $form = $this->request->getPost();
        $service = new PayrollStatutoryReconciliation(db_connect());
        $now = new DateTimeImmutable();
        try {
            if ($this->input('action') === 'submit') {
                $service->submit($scope, $draftId, $calculationId, $employee, $actor, $form, $now);
            } else {
                $service->decide($scope, $draftId, $calculationId, $employee, $actor, $form, $now);
            }
            return redirect()->to($target)->with('admin_notice', 'Statutory reconciliation updated.');
        } catch (DomainException $error) {
            return redirect()->to($target)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Statutory reconciliation failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to($target)->with('admin_error', 'Unable to save the reconciliation. Reload it before retrying.');
        }
    }

    private function calculationPath(int $company, int $draft, int $calculation): string
    {
        return "organization/$company/payroll/drafts/$draft/calculation/$calculation";
    }

    private function currentProblem(PayrollStatutoryReconciliation $service, array $scope, array $org, array $context): ?string
    {
        try {
            $service->requireCurrent($scope, $org, $context, (int) auth()->id(), new DateTimeImmutable());
            return null;
        } catch (DomainException $error) {
            return $error->getMessage();
        }
    }

    private function unavailable(string $message)
    {
        return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody($message);
    }
}
