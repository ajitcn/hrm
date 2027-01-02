<?php

namespace App\Modules\Payroll\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Payroll\Models\EmployeeAdvanceModel;
use App\Modules\Payroll\Models\PayrollDeductionPlanInputModel;
use App\Modules\Payroll\Models\PayrollInputEventModel;
use App\Modules\Payroll\Models\PayrollInputModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Services\AdvanceRecoveries;
use App\Modules\Payroll\Services\PayrollInputPresenter;
use App\Modules\Payroll\Services\PayrollInputs;
use App\Modules\Payroll\Services\PayrollSubmission;
use App\Modules\Payroll\Services\PayrollPreparation;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class PayrollInputController extends PayrollOrganizationController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $path = "organization/$companyId/payroll/inputs";
        $zone = new DateTimeZone($org['timezone']);
        $default = new DateTimeImmutable('first day of this month', $zone);
        $requested = $this->request->getGet('month');
        $month = $requested === null || $requested === '' ? $default : PayrollPreparation::month($requested, $zone);
        if ($month === null) {
            return redirect()->to(site_url($path))->with('admin_error', 'Choose a valid payroll month.');
        }

        $view = [
            'section' => 'payroll-inputs', 'pageTitle' => 'One-time payroll inputs', 'payrollMenuMonth' => $month->format('Y-m'),
            'processBranch' => RecordQuery::positiveId($this->request->getGet('branch_id')),
            'pageDescription' => 'Prepare and review one-time earnings, reimbursements and deductions by payroll month.',
            'featureView' => 'App\Modules\Payroll\Views\payroll_inputs',
        ];
        if (! $db->tableExists('hr_payroll_inputs') || ! $db->tableExists('hr_payroll_input_events')) {
            return $this->page(compact('org', 'permissions') + $view + ['queue' => null]);
        }
        $presenter = new PayrollInputPresenter($path, $zone);
        $filters = $presenter->filters($this->request->getGet());
        $branches = array_column((new OrganizationReadModel($db))->branches($scope), null, 'id');
        if ($filters['branch_id'] !== '' && ! isset($branches[$filters['branch_id']])) {
            return $this->denied();
        }
        $model = new PayrollInputModel($db);
        $locked = (new PayrollFinalRunModel($db))->locked($scope, $month->format('Y-m-d'));
        // Advance links may still schedule recovery in a later open month.
        $options = $locked && $this->request->getGet('advance_id') === null
            ? [] : $model->employeeOptions($scope, (int) auth()->id());
        $canCreate = $options !== [] && in_array($org['currency'], ['INR', 'BDT'], true);
        $recovery = null;
        if ($this->request->getGet('advance_id') !== null) {
            $advanceId = RecordQuery::positiveId($this->request->getGet('advance_id'));
            $employeeId = RecordQuery::positiveId($this->request->getGet('employee_id'));
            $employee = array_column($options, null, 'id')[$employeeId] ?? null;
            if ($canCreate && $advanceId !== null && $employee !== null) {
                $advance = (new AdvanceRecoveries($db))->option($scope + ['id' => $employeeId], $advanceId, $org['currency']);
                if ($advance !== null && $advance['available_minor'] > 0) {
                    $recovery = ['advance' => $advance, 'employee' => $employee];
                }
            }
            if ($recovery === null) {
                return redirect()->to(site_url($path))->with('admin_error', 'This advance is unavailable for recovery.');
            }
        }
        $queue = $presenter->queue(
            $model->queue($scope, $month->format('Y-m-d'), $filters), $branches, $filters,
            $month, $default, $options, $org['currency'], $canCreate, $recovery, $locked,
            RecordQuery::positiveId($this->request->getGet('employee_id')),
        );
        $queue['canApproveNow'] = PayrollSubmission::allowed($scope, (int) auth()->id(), $permissions, 'payroll_input_review');
        if ($canCreate && ! $locked && class_exists(\ZipArchive::class) && class_exists(\XMLWriter::class)) {
            $batch = \App\Modules\Payroll\Services\PayrollBatch::pending($scope, (int) auth()->id());
            if ($this->request->getGet('sheet') === '1') {
                $grid = \App\Modules\Payroll\Services\PayrollBatch::grid($options, $this->request->getGet(), $path, $month->format('Y-m'));
                $view['featureView'] = 'App\Modules\Payroll\Views\monthly_input_grid';
                $view['pageTitle'] = 'Monthly adjustments · ' . $month->format('F Y') . ' · ' . $org['currency'];
                return $this->page(compact('org', 'permissions', 'grid') + $view);
            }
            $view['secondaryRecordActions'][] = ['label' => 'Monthly worksheet', 'icon' => 'grid',
                'href' => site_url($path) . '?month=' . $month->format('Y-m') . '&sheet=1'];
            $queue['sheet'] = ['path' => "$path/batch", 'template' => site_url("$path/template"), 'errors' => site_url("$path/errors"),
                'month' => $month->format('Y-m'), 'label' => $month->format('F Y') . ' · ' . $org['currency'],
                'preview' => ($batch['month'] ?? '') === $month->format('Y-m') && $batch['currency'] === $org['currency'] ? $batch : null];
        }
        $primary = $canCreate ? [
            'label' => $queue['editorTitle'], 'href' => '#new-payroll-input', 'icon' => 'plus', 'editor' => true,
        ] : null;
        return $this->page(compact('org', 'permissions', 'queue') + $view + ['primaryRecordAction' => $primary]);
    }

    public function detail(int $companyId, int $id)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }

        $db = db_connect();
        $record = (new PayrollInputModel($db))->record($scope, $id);
        if ($record === null) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody('Payroll input unavailable.');
        }
        if ($record['advance_id'] !== null) {
            $payment = (new EmployeeAdvanceModel($db))->forInput($scope + ['id' => $record['employee_id']], (int) $record['advance_id']);
            $record['advance_reference'] = $payment['reference'] ?? 'Payment record unavailable';
        }
        $actor = (int) auth()->id();
        $service = new PayrollInputs($db);
        $locked = $service->periodLocked($scope + ['id' => $record['employee_id']], $record['month_start']);
        $currencyMatches = $record['currency'] === $org['currency'];
        $actions = $service->available($record, $actor, in_array('payroll_input_review', $permissions, true), $locked, $currencyMatches);
        $history = (new PayrollInputEventModel($db))->history($scope, $id);
        $presenter = new PayrollInputPresenter("organization/$companyId/payroll/inputs", new DateTimeZone($org['timezone']));
        $entry = $presenter->detail($record, $history, $actions, $actor, $locked, $currencyMatches);
        if (str_starts_with($record['reference'], 'HRM-ARREARS-')) {
            $entry['arrears'] = $presenter->arrears((new \App\Modules\Payroll\Models\PayrollArrearsModel($db))->linkedInput($scope, $id));
        }
        if (str_starts_with($record['reference'], PayrollInputs::DEDUCTION_PLAN_PREFIX)) {
            $plan = (new PayrollDeductionPlanInputModel($db))->forInput($scope + ['id' => (int) $record['employee_id']], $id);
            if ($plan !== null) {
                $entry['planSource'] = site_url("organization/$companyId/employees/{$record['employee_id']}/deductions");
                $entry['fields'] += ['Deduction plan' => $plan['plan_label'], 'Authorization reference' => $plan['authorization_reference']];
                $entry['form']['lockedCategory'] = PayrollInputs::CATEGORIES['deduction'];
                $entry['form']['fixedTerms'] = true;
            }
        }
        $entry['facts'] = ['Employee' => $entry['employee']] + array_diff_key($entry['fields'], ['Amount' => true, 'Reason' => true]);
        $back = ['label' => 'Back to inputs', 'href' => $entry['back'], 'icon' => 'list', 'quiet' => true];
        $secondary = $entry['primary'] === null ? $entry['secondary'] : [$back, ...$entry['secondary']];
        if (isset($entry['planSource'])) {
            $secondary[] = ['label' => 'Employee deduction history', 'href' => $entry['planSource'], 'icon' => 'file'];
        }
        return $this->page(compact('org', 'permissions', 'entry') + [
            'section' => 'payroll-inputs', 'pageTitle' => $entry['category'], 'pageDescription' => 'One-time payroll input · ' . $entry['reference'],
            'payrollMenuMonth' => substr($record['month_start'], 0, 7),
            'featureView' => 'App\Modules\Payroll\Views\payroll_input_detail', 'primaryRecordAction' => $entry['primary'] ?? $back,
            'secondaryRecordActions' => $secondary,
        ]);
    }

    public function create(int $companyId)
    {
        try {
            [$org, $scope] = $this->payrollAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$companyId/payroll/inputs";
        $month = PayrollPreparation::month($this->input('month'), new DateTimeZone($org['timezone']));
        $query = $month === null ? [] : ['month' => $month->format('Y-m')];
        $advanceId = RecordQuery::positiveId($this->request->getPost('advance_id'));
        $employeeId = RecordQuery::positiveId($this->request->getPost('employee_id'));
        if ($advanceId !== null && $employeeId !== null) {
            $query += ['advance_id' => $advanceId, 'employee_id' => $employeeId];
        }
        $back = site_url($path) . ($query === [] ? '' : '?' . http_build_query($query)) . '#new-payroll-input';
        try {
            $id = (new PayrollInputs(db_connect()))->create($scope, (int) auth()->id(), $this->request->getPost());
            return redirect()->to(site_url("$path/$id"))->with('admin_notice', 'Payroll input saved.');
        } catch (DomainException $error) {
            return redirect()->to($back)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Payroll input creation failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to($back)->with('admin_error', 'Unable to save the draft. Check the monthly input list before trying again.');
        }
    }

    public function change(int $companyId, int $id)
    {
        try {
            [, $scope] = $this->payrollAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $back = site_url("organization/$companyId/payroll/inputs/$id");
        try {
            (new PayrollInputs(db_connect()))->change($scope, (int) auth()->id(), $id, $this->request->getPost());
            return redirect()->to($back)->with('admin_notice', 'Payroll input updated.');
        } catch (DomainException $error) {
            return redirect()->to($back)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Payroll input change failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to($back)->with('admin_error', 'Unable to update the input. Reload it before trying again.');
        }
    }
}
