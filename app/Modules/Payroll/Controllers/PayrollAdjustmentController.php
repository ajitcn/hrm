<?php

namespace App\Modules\Payroll\Controllers;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Models\PayrollArrearsModel;
use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;
use App\Modules\Payroll\Services\EmployeePayrollProfiles;
use App\Modules\Payroll\Services\PayrollArrears;
use App\Modules\Payroll\Services\PayrollInputs;
use App\Modules\Payroll\Services\PayrollRunSnapshot;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DomainException;

final class PayrollAdjustmentController extends PayrollOrganizationController
{
    public function index(int $companyId, int $id, int $employee)
    {
        try {
            [$org, $scope, $permissions] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $db = db_connect();
        $model = new PayrollFinalRunModel($db);
        $run = $model->ready() ? $model->record($scope, $id) : null;
        if ($run === null || $run['state'] !== 'locked' || ! (new PayrollFinalEmployeeModel($db))->contains($scope, $id, $employee)) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store')->setBody('Locked employee payroll record unavailable.');
        }
        if ((new EmployeeModel($db))->idForAccount($scope, (int) auth()->id()) === $employee) {
            return $this->denied();
        }
        try {
            $snapshot = (new PayrollRunSnapshot($db))->read($run);
        } catch (DomainException $error) {
            return $this->response->setStatusCode(409)->setHeader('Cache-Control', 'no-store')->setBody($error->getMessage());
        }
        $back = "organization/$companyId/payroll/final/$id";
        $nextMonth = (new DateTimeImmutable($run['month_start']))->modify('+1 month')->format('Y-m');
        $person = $snapshot['people'][$employee];
        $workpaper = (new PayrollArrearsModel($db))->source($scope, $id, $employee);
        $components = array_column(array_filter($person['lines'], static fn (array $line): bool => $line['kind'] === 'fixed'), 'base', 'label');
        $arrearsFields = [];
        foreach (EmployeePayrollProfiles::COMPONENTS as $code => $label) {
            if (isset($components[$label])) {
                $arrearsFields[] = ['code' => $code, 'label' => $label, 'amount' => EmployeePayrollProfilePresenter::decimal((int) $components[$label])];
            }
        }
        $form = [
            'path' => "$back/adjustment/$employee", 'back' => site_url($back), 'employee' => $snapshot['people'][$employee]['name'],
            'source' => 'Run #' . $id . ' · ' . substr($run['month_start'], 0, 7), 'minMonth' => $nextMonth,
            'key' => bin2hex(random_bytes(16)),
            'arrearsKey' => bin2hex(random_bytes(16)), 'arrearsFields' => $arrearsFields,
            'canCalculateArrears' => count($arrearsFields) === count(EmployeePayrollProfiles::COMPONENTS) && $workpaper === null,
            'arrearsInput' => $workpaper === null ? null : site_url("organization/$companyId/payroll/inputs/{$workpaper['input_id']}"),
        ];
        return $this->page(compact('org', 'permissions', 'form') + [
            'section' => 'payroll-final', 'pageTitle' => 'Payroll adjustment',
            'pageDescription' => 'Create a linked payroll input for a later open period.',
            'featureView' => 'App\Modules\Payroll\Views\final_payroll_adjustment',
            'primaryRecordAction' => ['label' => 'Add adjustment', 'href' => '#payroll-adjustment', 'icon' => 'edit', 'editor' => true],
        ]);
    }

    public function create(int $companyId, int $id, int $employee)
    {
        try {
            [, $scope] = $this->payrollAttendanceAccess($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$companyId/payroll/final/$id/adjustment/$employee";
        $fields = ['adjusted_run_id' => (string) $id, 'employee_id' => (string) $employee] + $this->request->getPost();
        try {
            $entry = ($fields['mode'] ?? null) === 'arrears_calculation'
                ? (new PayrollArrears(db_connect()))->create($scope, $id, $employee, (int) auth()->id(), $fields)
                : (new PayrollInputs(db_connect()))->create($scope, (int) auth()->id(), $fields);
            return redirect()->to(site_url("organization/$companyId/payroll/inputs/$entry"))->with('admin_notice', 'Linked adjustment saved for payroll input review.');
        } catch (DomainException $error) {
            $target = ($fields['mode'] ?? null) === 'arrears_calculation' ? '#calculate-arrears' : '#payroll-adjustment';
            return redirect()->to(site_url($path) . $target)->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Payroll adjustment failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to(site_url($path))->with('admin_error', 'Unable to save the linked adjustment.');
        }
    }
}
