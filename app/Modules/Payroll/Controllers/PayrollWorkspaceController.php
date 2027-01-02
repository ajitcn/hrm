<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Payroll\Models\PayrollPreparationModel;
use App\Modules\Payroll\Models\PayrollApplicabilityModel;
use App\Modules\Payroll\Services\PayrollDefaultsPresenter;
use App\Modules\Payroll\Services\PayrollStatutoryPolicies;
use App\Modules\Payroll\Services\PayrollPreparation;
use App\Modules\Payroll\Services\PayrollWorkflow;
use App\Modules\Payroll\Services\PayrollWorkspace;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class PayrollWorkspaceController extends PayrollOrganizationController
{
    public function dashboard(int $company)
    {
        return $this->workspace($company, false);
    }

    public function settings(int $company)
    {
        return $this->workspace($company, true);
    }

    private function workspace(int $company, bool $settings)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAccess($company);
        } catch (DomainException) {
            return $this->denied();
        }

        $access = AdminAccess::organizationAccess((int) auth()->id(), $org)['company'];
        if (array_diff(['employees', 'payroll_inputs'], $access) !== []) {
            return $this->denied();
        }

        $zone = new DateTimeZone($org['timezone']);
        $raw = $this->request->getGet('month');
        $date = $raw === null || $raw === '' ? new DateTimeImmutable('first day of this month', $zone)
            : PayrollPreparation::month($raw, $zone);
        $page = $settings ? 'settings' : 'dashboard';
        $path = "organization/$company/payroll/$page";
        if ($date === null) {
            return redirect()->to(site_url($path))->with('admin_error', 'Choose a valid payroll month.');
        }

        $month = $date->format('Y-m');
        $db = db_connect();
        $workspace = new PayrollWorkspace($company, $month);
        if ($settings) {
            $panel = $workspace->settings($access, $org);
            $model = new PayrollApplicabilityModel($db);
            if (PayrollStatutoryPolicies::supports($org) && in_array(PayrollStatutoryPolicies::MANAGE, $access, true)
                && $model->ready()) {
                $panel['defaults'] = (new PayrollDefaultsPresenter($model))->present($scope, $month, true);
            }
        } else {
            $employees = (new PayrollPreparation(new PayrollPreparationModel($db)))
                ->employees($scope, null, $date, $org['currency']);
            $workflow = new PayrollWorkflow($db);
            $progress = $workflow->progress($org, $access, $month);
            $guide = $workflow->guide($org, $progress, $month, 'dashboard', null);
            $panel = $workspace->dashboard($employees, $guide, $progress);
            if ($progress['full']) {
                $panel['pendingWork'] = (new \App\Modules\Payroll\Models\PayrollProgressModel($db))
                    ->pendingWork($scope, "$month-01", $date->modify('+1 month')->format('Y-m-01'));
                $panel['attendanceUrl'] = site_url("organization/$company/attendance/register") . "?view=grid&month=$month";
                $panel['leaveUrl'] = site_url("organization/$company/leave") . "?calendar_month=$month";
            }
            if ($db->tableExists('hr_payroll_inputs')) {
                $inputs = (new \App\Modules\Payroll\Models\PayrollInputModel($db))->monthEvidence($scope, "$month-01");
                $panel['inputReview'] = $workspace->inputReview($inputs);
            }
            if ($progress['full'] && $progress['calculation']) {
                try {
                    $report = (new \App\Modules\Payroll\Services\PayrollPaySummary($db))
                        ->report($scope, "$month-01", $progress, null, '');
                    $panel['saved'] = array_intersect_key($report, array_flip(['runStatus', 'totals', 'warnings', 'branches', 'currency', 'balanceLabel']));
                } catch (DomainException | \JsonException) {
                    $panel['unavailable'] = true;
                }
            }
        }

        return $this->page(compact('org', 'permissions', 'panel', 'path') + [
            'section' => 'payroll-' . $page, 'pageTitle' => $settings ? 'Payroll Settings' : 'Payroll Dashboard',
            'pageDescription' => '', 'payrollMenuMonth' => $month,
            'featureView' => 'App\Modules\Payroll\Views\payroll_workspace',
        ]);
    }
}
