<?php

namespace App\Modules\Payroll\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Controllers\EmployeeRecordController;
use App\Modules\Employees\Models\EmployeeSalaryModel;
use App\Modules\Payroll\Models\EmployeePayrollProfileModel;
use App\Modules\Payroll\Models\EmployeePayslipModel;
use App\Modules\Payroll\Models\PayrollFinalEmployeeModel;
use App\Modules\Payroll\Models\PayrollApplicabilityModel;
use App\Modules\Payroll\Models\PayrollPreparationModel;
use App\Modules\Payroll\Models\PayrollStatutoryPolicyModel;
use App\Modules\Payroll\Models\SalaryCorrectionModel;
use App\Modules\Payroll\Services\SalaryCorrections;
use App\Modules\Payroll\Services\PayrollApplicability;
use App\Modules\Payroll\Services\PayrollStatutoryPolicies;
use App\Modules\Payroll\Services\EmployeePayrollProfilePresenter;
use App\Modules\Payroll\Services\EmployeePayrollProfiles;
use App\Modules\Payroll\Services\PayrollPreparation;
use App\Modules\Payroll\Services\SalaryDeductionPresenter;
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
        $zone = new DateTimeZone($data['org']['timezone']);
        $selected = PayrollPreparation::month($this->request->getGet('month'), $zone);
        $asOf = ($selected ?? new \DateTimeImmutable('now', $zone))->format('Y-m');
        $profiles = (new EmployeePayrollProfileModel())->forEmployee($employee, $asOf . '-01');
        $presenter = new EmployeePayrollProfilePresenter();
        $policies = new PayrollStatutoryPolicyModel();
        $branch = (int) $employee['branch_id'];
        $coverage = PayrollStatutoryPolicies::supports($data['org']) && $policies->ready()
            ? $policies->effective($employee, $asOf . '-01', [$branch]) : [];
        $ptPolicy = $coverage["pt:$branch"] ?? null;
        foreach ($profiles as &$profile) {
            $profile['month'] = substr($profile['effective_month'], 0, 7);
            $profile['fields'] = $presenter->fields($profile);
            $profile['fields']['Statutory settings from'] = display_month(substr($profile['settings_month'] ?? $profile['effective_month'], 0, 7));
            $profile['facts'] = $presenter->facts($profile['fields']);
        }
        unset($profile);
        $path = "organization/$companyId/employees/$employeeId";
        $note = EmployeePayrollProfiles::readOnlyReason($employee);
        $canManage = $note === '';
        if ($canManage) {
            $data['salaryAction'] = [
                'label' => 'Add salary structure', 'href' => '#salary-structure', 'icon' => 'plus', 'editor' => true,
            ];
        }
        $fromDeductionPlans = $canManage && $this->request->getGet('return_to') === 'deductions';
        $currency = $data['org']['currency'];
        $salaryMonth = $selected?->format('Y-m') ?? '';
        $components = EmployeePayrollProfiles::COMPONENTS;
        $applicability = EmployeePayrollProfiles::APPLICABILITY;
        $profilesBySalary = array_column($profiles, null, 'salary_id');
        $salaries = array_reverse((new EmployeeSalaryModel())->historyForEmployee($employee));
        $settings = new PayrollApplicabilityModel();
        $canEdit = $canManage && PayrollStatutoryPolicies::supports($data['org']) && $settings->ready();
        $defaults = PayrollApplicability::values($canEdit ? $settings->latest($employee) : null);
        $effectiveDefaults = PayrollStatutoryPolicies::supports($data['org'])
            ? PayrollApplicability::values($settings->defaultsForMonth($employee, $asOf . '-01')) : [];
        $editors = [];
        if ($canEdit && $profiles) {
            $changes = $settings->effective($employee, array_column($profiles, 'id'), '9999-12-01')[$employeeId] ?? [];
            $closed = max((new EmployeePayslipModel())->lastFiledMonth($employee), (new PayrollFinalEmployeeModel())->lastLockedMonth($employee));
            $firstOpen = $closed ? (new \DateTimeImmutable($closed))->modify('+1 month')->format('Y-m') : '';
            $end = '9999-11';
            foreach ($salaries as $salary) {
                $profile = $profilesBySalary[$salary['id']] ?? null;
                if ($profile) {
                    $change = $changes[$profile['id']] ?? null;
                    $start = max($firstOpen, substr($change['effective_month'] ?? $salary['effective_month'], 0, 7));
                    if ($start > $end) {
                        $editors[$profile['id']] = [
                            'id' => 'statutory-' . $profile['id'], 'title' => 'Statutory settings · ' . $employee['name'],
                            'hint' => 'There are no open payroll months for this salary structure. Choose a later salary structure to change coverage.',
                        ];
                    } else {
                        $values = PayrollApplicability::values($change ?? $profile);
                        $hint = $asOf < $start
                            ? 'The selected month precedes the first editable month. Check the effective month before saving. '
                            : '';
                        $editors[$profile['id']] = [
                            'id' => 'statutory-' . $profile['id'], 'title' => 'Salary Deductions · ' . $employee['name'],
                            'path' => "$path/payroll/statutory",
                            'hidden' => ['profile_id' => (string) $profile['id'], 'revision' => (string) ($change['revision'] ?? 0)],
                            'month' => min($end, max($start, $asOf)), 'min' => $start, 'max' => $end,
                            'values' => $values, 'labels' => $applicability,
                            'deductionEditor' => SalaryDeductionPresenter::editor(
                                $values, (int) $employee['branch_id'], $effectiveDefaults, display_month($asOf),
                            ),
                            'hint' => $hint . 'Applies to this salary structure from the selected month. Fixed pay stays unchanged. Capture a fresh draft after saving.',
                            'button' => 'Save statutory settings',
                        ];
                    }
                }
                $end = (new \DateTimeImmutable($salary['effective_month']))->modify('-1 month')->format('Y-m');
            }
        }
        $data += compact('defaults', 'editors');
        $data['compensation'] = $presenter->overview($salaries, $profilesBySalary, $editors, $asOf);
        $data['compensation']['month'] = $asOf;
        $current = $profilesBySalary[$data['compensation']['salaryId']] ?? null;
        $data['compensation']['baseline'] = $current && $canManage && ($current['currency'] ?? $currency) === $currency
            ? $presenter->correction($current, 0, $asOf)['values'] : [];
        $editAction = null;
        $latest = $profiles[0] ?? null;
        if ($latest && $canManage) {
            $restriction = (new SalaryCorrections(db_connect()))->restriction($employee, $latest);
            if ($restriction !== '') {
                $data['compensation']['editNote'] = $restriction;
            } else {
                $editAction = ['label' => 'Edit salary structure', 'href' => '#edit-salary-structure', 'icon' => 'edit', 'editor' => true];
                $data['compensation']['edit'] = $presenter->correction(
                    $latest, (new SalaryCorrectionModel())->revision($employee, (int) $latest['id']), max($asOf, $latest['month']),
                );
                if ($current === $latest) {
                    array_unshift($data['compensation']['actions'], $data['salaryAction']);
                    $data['salaryAction'] = $editAction;
                } else {
                    $data['compensation']['editNote'] = 'To edit the latest structure, open its menu in Salary structure history.';
                }
            }
        }
        if ($current && PayrollStatutoryPolicies::supports($data['org'])) {
            $data['compensation']['pt'] = $presenter->professionalTax(
                $current, $employee, $ptPolicy, $asOf, $editors[$current['id']] ?? null,
                SalaryDeductionPresenter::pt($effectiveDefaults),
            );
            $cutoff = (new \DateTimeImmutable($asOf . '-01', $zone))->modify('+1 month')
                ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
            $plans = (new PayrollPreparationModel())->approvedDeductionPlans(
                $employee, (int) $employee['branch_id'], $asOf . '-01', $cutoff, $employeeId,
            );
            $data['compensation']['deductions'] = SalaryDeductionPresenter::summary(
                $current, $effectiveDefaults, (int) $employee['branch_id'], $editors[$current['id']] ?? null,
                $data['compensation']['pt'], $plans, $coverage,
            );
            if ($data['compensation']['pt'] !== null && $data['employeeBranches'] === null
                && in_array('employees', $data['permissions'], true)
                && (! empty($ptPolicy['formula']['automatic']) || ($ptPolicy['coverage'] ?? '') === 'not_applicable')) {
                $data['compensation']['pt']['action'] = [
                    'label' => 'View branch PT policy', 'icon' => 'file', 'quiet' => true,
                    'href' => site_url("organization/$companyId/payroll/statutory/" . $ptPolicy['id']),
                ];
            }
        }
        $links = [];
        if ($data['employeeBranches'] === null) {
            $data['navigationKey'] = 'payroll-salaries';
            $data['payrollMenuMonth'] = $asOf;
            $links[] = ['label' => 'Employee Salaries', 'icon' => 'people', 'current' => false,
                'href' => site_url("organization/$companyId/payroll/salaries") . '?month=' . $asOf];
            if ((int) $employee['user_id'] !== (int) auth()->id()) {
                $links[] = ['label' => 'Salary loans', 'icon' => 'deduction', 'current' => false,
                    'href' => site_url("organization/$companyId/payroll/loans") . '?' . http_build_query([
                        'employee' => $employeeId, 'month' => $asOf,
                    ])];
            }
        }
        $rows = [];
        foreach ($salaries as $salary) {
            $profile = $profilesBySalary[$salary['id']] ?? null;
            $rowEdit = $editAction && $profile === $latest ? [$editAction] : [];
            $rows[] = [
                'name' => display_month(substr($salary['effective_month'], 0, 7)),
                'subtitle' => $profile === null ? 'Fixed pay only' : '',
                'cells' => [
                    EmployeePayrollProfilePresenter::money((int) $salary['monthly_minor'], $salary['currency']),
                    $profile['fields']['Annual CTC'] ?? '',
                    $presenter->versionStatus($salary, $data['compensation']['salaryId'], $asOf),
                ],
                'actions' => $profile === null ? [] : [...$rowEdit, [
                    'label' => 'View breakdown', 'icon' => 'file', 'href' => '#salary-version-' . $profile['id'],
                    'editor' => true, 'quiet' => true,
                ], ...isset($editors[$profile['id']]) ? [[
                    'label' => isset($editors[$profile['id']]['path']) ? 'Edit statutory settings' : 'Statutory settings locked',
                    'icon' => 'edit', 'href' => '#statutory-' . $profile['id'],
                    'editor' => true, 'quiet' => true,
                ]] : []],
            ];
        }
        $collection = [
            'key' => 'employee-payroll-structures', 'heading' => 'Salary structure history', 'nameColumn' => 'Effective month',
            'columns' => ['Monthly fixed pay', 'Annual CTC', 'Status'], 'rows' => $rows, 'responsiveRows' => true, 'readOnly' => $profiles === [],
            'meta' => RecordQuery::countLabel(count($rows), count($rows), 'version', 'versions'),
            'empty' => 'No salary has been recorded.',
        ];
        return $this->page($data + compact('profiles', 'path', 'canManage', 'currency', 'components', 'applicability', 'salaryMonth', 'collection', 'fromDeductionPlans')
            + $this->sectionSummary($data, 'payroll', ['Salary versions' => count($rows)], display: ['note' => $note, 'links' => $links]) + [
                'section' => 'employees', 'pageTitle' => 'Salary & Compensation', 'pageDescription' => '',
                'featureView' => 'App\Modules\Payroll\Views\employee_payroll',
            ]);
    }

    public function statutory(int $companyId, int $employeeId)
    {
        try {
            $data = $this->record($companyId, $employeeId, 'payroll_inputs');
        } catch (DomainException) {
            return $this->denied();
        }
        $input = $this->request->getPost();
        $month = PayrollPreparation::month($input['effective_month'] ?? null, new DateTimeZone($data['org']['timezone']));
        $path = "organization/$companyId/employees/$employeeId/payroll?month=" . ($month?->format('Y-m') ?? '');
        return $this->employeeChange($path, fn () => (new PayrollApplicability(db_connect()))->save(
            $data['scope'], (int) auth()->id(), $input, $data['employee'],
        ), 'Statutory settings saved. Capture a fresh payroll draft to include them.');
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
        if ($this->request->getPost('correction_profile') !== null) {
            $month = PayrollPreparation::month($this->request->getPost('display_month'), new DateTimeZone($data['org']['timezone']));
            return $this->employeeChange(
                $path . '/payroll?month=' . ($month?->format('Y-m') ?? ''),
                fn () => (new SalaryCorrections(db_connect()))->save($data['employee'], (int) auth()->id(), $this->request->getPost()),
                'Salary corrected. Capture a fresh payroll draft to include the changes.',
            );
        }
        $payrollPath = $path . '/payroll' . ($fromDeductionPlans ? '?return_to=deductions#salary-structure' : '');
        return $this->employeeChange($payrollPath, fn () => (new EmployeePayrollProfiles(db_connect()))->save(
            $data['employee'], (int) auth()->id(), $data['org']['currency'], $this->request->getPost(),
        ), 'Salary structure saved.', $fromDeductionPlans ? $path . '/deductions#deduction-form' : null);
    }

}
