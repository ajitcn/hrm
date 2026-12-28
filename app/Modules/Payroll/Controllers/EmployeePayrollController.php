<?php

namespace App\Modules\Payroll\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Controllers\EmployeeRecordController;
use App\Modules\Employees\Models\EmployeeSalaryModel;
use App\Modules\Payroll\Models\EmployeePayrollProfileModel;
use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;
use App\Modules\Payroll\Services\EmployeePayrollProfiles;
use App\Modules\Payroll\Services\PayrollPreparation;
use DateTimeZone;
use DomainException;

final class EmployeePayrollController extends EmployeeRecordController
{
    public function index(int $companyId, int $employeeId)
    {
        try {
            $data = $this->record($companyId, $employeeId, 'payroll_inputs');
        } catch (DomainException) {
            return $this->denied();
        }
        $employee = $data['employee'];
        $profiles = (new EmployeePayrollProfileModel())->forEmployee($employee);
        $presenter = new EmployeePayrollProfilePresenter();
        foreach ($profiles as &$profile) {
            $profile['month'] = substr($profile['effective_month'], 0, 7);
            $profile['fields'] = $presenter->fields($profile);
        }
        unset($profile);
        $path = "organization/$companyId/employees/$employeeId";
        $canManage = $employee['active'] && (int) $employee['user_id'] !== (int) auth()->id();
        $fromDeductionPlans = $canManage && $this->request->getGet('return_to') === 'deductions';
        if ($canManage) {
            $data['primaryRecordAction'] = ['label' => 'Add salary structure', 'href' => '#salary-structure', 'icon' => 'plus', 'editor' => true];
        }
        $currency = $data['org']['currency'];
        $salaryMonth = PayrollPreparation::month($this->request->getGet('month'), new DateTimeZone($data['org']['timezone']))?->format('Y-m') ?? '';
        $components = EmployeePayrollProfiles::COMPONENTS;
        $applicability = EmployeePayrollProfiles::APPLICABILITY;
        $profilesBySalary = array_column($profiles, null, 'salary_id');
        $salaries = array_reverse((new EmployeeSalaryModel())->historyForEmployee($employee));
        $rows = [];
        foreach ($salaries as $salary) {
            $profile = $profilesBySalary[$salary['id']] ?? null;
            $rows[] = [
                'name' => substr($salary['effective_month'], 0, 7),
                'subtitle' => $profile === null ? 'Fixed pay only' : '',
                'cells' => [
                    EmployeePayrollProfilePresenter::money((int) $salary['monthly_minor'], $salary['currency']),
                    $profile['fields']['Annual CTC'] ?? '',
                ],
                'actions' => $profile === null ? [] : [[
                    'label' => 'View breakdown', 'icon' => 'file', 'href' => '#salary-version-' . $profile['id'],
                    'editor' => true, 'quiet' => true,
                ]],
            ];
        }
        $collection = [
            'key' => 'employee-payroll-structures', 'heading' => 'Salary structure history', 'nameColumn' => 'Effective month',
            'columns' => ['Monthly fixed pay', 'Annual CTC'], 'rows' => $rows, 'responsiveRows' => true, 'readOnly' => $profiles === [],
            'meta' => RecordQuery::countLabel(count($rows), count($rows), 'version', 'versions'),
            'empty' => 'No salary has been recorded.',
        ];
        return $this->page($data + compact('profiles', 'path', 'canManage', 'currency', 'components', 'applicability', 'salaryMonth', 'collection', 'fromDeductionPlans')
            + $this->sectionSummary($data, 'payroll', ['Salary versions' => count($rows)]) + [
                'section' => 'employees', 'pageTitle' => 'Salary structure', 'pageDescription' => '',
                'featureView' => 'App\Modules\Payroll\Views\employee_payroll',
            ]);
    }

    public function save(int $companyId, int $employeeId)
    {
        try {
            $data = $this->record($companyId, $employeeId, 'payroll_inputs');
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$companyId/employees/$employeeId";
        $fromDeductionPlans = $this->request->getPost('return_to') === 'deductions';
        $payrollPath = $path . '/payroll' . ($fromDeductionPlans ? '?return_to=deductions#salary-structure' : '');
        return $this->employeeChange($payrollPath, fn () => (new EmployeePayrollProfiles(db_connect()))->save(
            $data['employee'], (int) auth()->id(), $data['org']['currency'], $this->request->getPost(),
        ), 'Salary structure saved.', $fromDeductionPlans ? $path . '/deductions#deduction-form' : null);
    }

}
