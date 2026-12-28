<?php

namespace App\Modules\Employees\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Models\EmployeeDeductionPlanModel;
use App\Modules\Employees\Models\EmployeeSalaryModel;
use App\Modules\Employees\Services\EmployeeDeductionPresenter;
use App\Modules\Employees\Services\EmployeeManagement;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollDeductionPlanInputModel;
use App\Modules\Payroll\Models\PayrollInputModel;
use App\Modules\Payroll\Services\PayrollInputs;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DomainException;

final class EmployeeDeductionDraftsController extends EmployeeRecordController
{
    public function index(int $companyId, int $id)
    {
        try {
            $data = $this->record($companyId, $id, 'payroll_inputs');
        } catch (DomainException) {
            return $this->denied();
        }

        $path = $this->path($companyId, $id);
        $payrollPath = "organization/$companyId/payroll/inputs";
        $currency = $data['org']['currency'];
        $salaries = (new EmployeeSalaryModel())->listForOrganization($data['scope'], $currency, $id);
        $planModel = new EmployeeDeductionPlanModel();
        $plans = $planModel->listForOrganization($data['scope'], $id);
        $inputs = db_connect()->tableExists('hr_payroll_inputs')
            ? (new PayrollInputModel())->historyForEmployee($data['employee'], PayrollInputs::DEDUCTION_CATEGORIES)
            : [];
        $links = db_connect()->tableExists('hr_payroll_deduction_plan_inputs')
            ? (new PayrollDeductionPlanInputModel())->forEmployee($data['employee']) : [];
        $lifecycleAvailable = $planModel->lifecycleAvailable();
        $canManageStatus = $lifecycleAvailable && (int) $data['employee']['user_id'] !== (int) auth()->id();
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), EmployeeDeductionPresenter::HISTORY_STATUSES);
        $presenter = new EmployeeDeductionPresenter($currency, $data['org']['timezone']);
        $form = $presenter->prepare($data['employee'], $salaries, $plans, $path);
        $history = $presenter->history($form['plans'], $inputs, $links, $path, $payrollPath, $filters, $canManageStatus);
        unset($form['plans']);
        $salarySetup = null;
        if ($form['canCreate'] && (int) $data['employee']['user_id'] !== (int) auth()->id()) {
            $salarySetup = site_url("organization/$companyId/employees/$id/payroll")
                . '?' . http_build_query(['month' => $form['currentMonth'], 'return_to' => 'deductions']) . '#salary-structure';
        }
        $form['salaryStructureUrl'] = $salarySetup;
        $form['canCreate'] = $form['canCreate'] && $salaries !== [];
        $form['canApprove'] = $canManageStatus;
        $salaryMissing = (bool) $data['employee']['active'] && $salaries === [];
        if ($form['canCreate']) {
            $data['primaryRecordAction'] = ['label' => 'Add deduction plan', 'href' => '#deduction-form', 'editor' => true, 'icon' => 'plus'];
        } elseif ($salaryMissing && $salarySetup !== null) {
            $data['primaryRecordAction'] = ['label' => 'Set up salary', 'href' => $salarySetup, 'icon' => 'plus'];
        }
        $data['pageTitle'] = 'Deduction plans';
        $data['pageDescription'] = 'Save a plan as Draft or Approved. After the final payroll month, review and close it from the organization dashboard.';
        return $this->employeePage($data + compact('path', 'form', 'lifecycleAvailable', 'salaryMissing') + $history
            + $this->sectionSummary($data, 'deductions', $history['metrics']), 'deduction_drafts');
    }

    public function save(int $companyId, int $id)
    {
        try {
            $data = $this->record($companyId, $id, 'payroll_inputs');
        } catch (DomainException) {
            return $this->denied();
        }

        $input = ['id' => (string) $id] + $this->request->getPost();
        $action = $input['action'] ?? '';
        $path = $this->path($companyId, $id);
        if ($action === 'close-deduction' && ($input['return_to'] ?? '') === 'dashboard') {
            $path = "organization/$companyId/overview";
            $filters = array_filter([
                'branch' => RecordQuery::positiveId($input['branch'] ?? null),
                'days' => RecordQuery::positiveId($input['days'] ?? null),
            ]);
            if ($filters !== []) {
                $path .= '?' . http_build_query($filters);
            }
        }
        $redirect = redirect()->to(site_url($path));
        if (! in_array($action, ['deduction-plan', 'cancel-deduction', 'approve-deduction', 'close-deduction'], true)) {
            return $redirect->with('admin_error', 'Select a deduction action.');
        }
        try {
            $db = db_connect();
            $result = (new EmployeeManagement($db, $input, $data['employeeBranches']))->save(new Administration($db), (int) auth()->id(), $data['scope'], $data['permissions']);
            return $redirect->with('admin_notice', $result['message']);
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Employee deduction save failed with database code {code}.', ['code' => $error->getCode()]);
            return $redirect->with('admin_error', 'Unable to save. Reload the deduction drafts and try again.');
        }
    }

    private function path(int $companyId, int $id): string
    {
        return "organization/$companyId/employees/$id/deductions";
    }
}
