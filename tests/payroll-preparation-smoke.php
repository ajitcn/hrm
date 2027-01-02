<?php

declare(strict_types=1);

// Use the synthetic employee and branches from the attendance month-end fixture.
$payrollPage = new App\Modules\Payroll\Controllers\PayrollPreparationController();
$payrollMonth = '2001-05';
$payrollQuery = ['month' => $payrollMonth, 'branch' => (string) $workBranch];
$employeeScope = $attendanceScope + ['employee_id' => $workEmployee['id']];
$payrollTime = '2001-05-01T00:00:00Z';
$db->table('hr_employees')->where($attendanceScope + ['id' => $workEmployee['id']])
    ->update(['onboarding_profile' => json_encode(['start_date' => '2001-05-10'], JSON_THROW_ON_ERROR)]);
$db->table('hr_employee_numbers')->insert($employeeScope + ['number' => 'PAY-MAY']);
$payrollSalary = $approvalInsert('hr_employee_salary_details', $employeeScope + [
    'effective_month' => '2001-05-01', 'monthly_minor' => 3025250, 'currency' => 'INR', 'created_at' => $payrollTime,
]);
$approvalInsert('hr_employee_salary_details', $employeeScope + [
    'effective_month' => '2001-06-01', 'monthly_minor' => 4999900, 'currency' => 'INR', 'created_at' => $payrollTime,
]);
$approvalInsert('hr_employee_payroll_profiles', $employeeScope + [
    'effective_month' => '2001-05-01', 'salary_id' => $payrollSalary, 'components' => '{"basic":3025250,"housing":0,"other":0}',
    'applicability' => '{"pf":"yes","esi":"no","pt":""}', 'created_at' => $payrollTime,
]);
$newDraft = $approvalInsert('hr_employee_onboarding', $attendanceScope + [
    'branch_id' => $workBranch, 'name' => 'Payroll setup fixture', 'email' => 'payroll-setup@example.test',
    'onboarding_profile' => '{"start_date":"2001-05-23"}',
]);
$approvalInsert('hr_employee_onboarding_salary', $attendanceScope + [
    'onboarding_id' => $newDraft, 'effective_month' => '2001-05-01', 'monthly_minor' => 1980015, 'currency' => 'INR',
]);
$approvalInsert('hr_employee_onboarding', $attendanceScope + [
    'branch_id' => $workBranch, 'name' => 'Future payroll starter', 'email' => 'payroll-future@example.test',
    'onboarding_profile' => '{"start_date":"2001-06-01"}',
]);
$newPayscope = $attendanceScope + ['employee_id' => $otherWorkEmployee['id']];
$approvalInsert('hr_employee_salary_details', $newPayscope + [
    'effective_month' => '2001-05-01', 'monthly_minor' => 8888899, 'currency' => 'INR', 'created_at' => $payrollTime,
]);

$draftFields = $employeeScope + [
    'first_month' => '2001-04-01', 'months' => 2, 'currency' => 'INR', 'created_at' => $payrollTime,
];
$approvalInsert('hr_employee_deduction_plans', $draftFields + ['label' => 'Private deduction fixture', 'amount_minor' => 35025]);
$approvalInsert('hr_employee_deduction_plans', $draftFields + ['label' => 'Cancelled deduction fixture', 'amount_minor' => 7110020, 'cancelled_at' => $payrollTime]);
$approvalInsert('hr_employee_deduction_plans', $employeeScope + [
    'first_month' => '2001-03-01', 'label' => 'Expired deduction fixture', 'amount_minor' => 7120020,
] + $draftFields);
$advanceFields = $employeeScope + [
    'paid_on' => '2001-05-31', 'currency' => 'INR', 'reason' => 'Private advance fixture',
    'recorded_by' => $adminMonthActor, 'created_at' => $payrollTime, 'revision' => 1,
];
$approvalInsert('hr_employee_advances', $advanceFields + ['reference' => 'PAY-MAY1', 'amount_minor' => 72050]);
$approvalInsert('hr_employee_advances', $advanceFields + ['reference' => 'PAY-MAY2', 'amount_minor' => 14025]);
$approvalInsert('hr_employee_advances', $advanceFields + ['reference' => 'PAY-VOID', 'amount_minor' => 7130020, 'voided_at' => $payrollTime]);
$approvalInsert('hr_employee_advances', ['currency' => 'BDT'] + $advanceFields + ['reference' => 'PAY-BDT', 'amount_minor' => 3500]);

$payrollRole = $approvalInsert('hr_org_catalog', $attendanceScope + [
    'kind' => 'role', 'name' => 'Synthetic payroll preparation role', 'permissions' => '["employees","payroll_inputs"]',
]);
$payrollEmail = 'payroll-prep@example.test';
$payrollInvite = $admin->invite($adminMonthActor, $company, null, "custom_$payrollRole", $payrollEmail);
$admin->accept($payrollInvite, null, bin2hex(random_bytes(16)));
$payrollReader = $users->findByCredentials(['email' => $payrollEmail]);
$leaverId = $approvalInsert('hr_employees', $attendanceScope + [
    'branch_id' => $workBranch, 'user_id' => (int) $payrollReader->id, 'name' => 'Payroll leaver fixture', 'active' => 0,
    'onboarding_profile' => '{"start_date":"2001-04-11"}',
]);
(new App\Modules\Employees\Models\EmployeeHistoryModel($db))->append($attendanceScope + ['id' => $leaverId], $adminMonthActor, 'exited', '2001-05-22', []);

$switchCaseActor($orgAdmin);
$request->setGlobal('get', $payrollQuery);
$initWork($payrollPage);
$markup = html_entity_decode($payrollPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($markup, 'aria-label="Monthly payroll steps"') && str_contains($markup, 'aria-current="step">Salaries')
    && str_contains($markup, 'class="pay-stage-track"') && str_contains($markup, 'class="pay-stage-steps"')
    && str_contains($markup, 'All records') && str_contains($markup, 'Linked employees')
    && str_contains($markup, 'Check inputs') && str_contains($markup, 'Calculate pay') && str_contains($markup, 'Review & pay')
    && str_contains($markup, 'Payroll Settings') && str_contains($markup, 'Payslips & Payments'),
    'Process Payroll exposes guided steps and the authorized menus');
$salariesHtml = html_entity_decode($payrollPage->salaries($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($salariesHtml, 'aria-label="Find employee pay"')
    && str_contains($salariesHtml, 'Full-month estimate')
    && str_contains($salariesHtml, 'aria-label="Previous month')
    && str_contains($salariesHtml, 'aria-label="Next month')
    && str_contains($markup, 'Branch filters change the list only.')
    && str_contains($markup, 'Needs review · '),
    'Salary search, period navigation, estimate labels and payroll run scope are visible');
$workspaceController = new App\Modules\Payroll\Controllers\PayrollWorkspaceController();
$initWork($workspaceController);
$dashboardHtml = html_entity_decode($workspaceController->dashboard($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($dashboardHtml, 'Monthly checklist') && str_contains($dashboardHtml, 'Complete earlier steps'),
    'Monthly checklist shows unavailable steps without granting actions');
$settingsHtml = html_entity_decode($workspaceController->settings($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(substr_count($dashboardHtml, "payroll/settings?month=$payrollMonth") >= 2
    && str_contains($salariesHtml, 'status=other-review') && str_contains($salariesHtml, 'status=employees')
    && str_contains($markup, 'aria-current="step">Salaries</a>'),
    'Payroll navigation carries the month and salary checks open filtered lists');
check(str_contains($dashboardHtml, 'aria-label="Payroll stages"')
    && str_contains($dashboardHtml, 'aria-current="step"')
    && ! str_contains($settingsHtml, 'aria-label="Payroll stages"')
    && str_contains($dashboardHtml, "payroll/salaries?month=$payrollMonth&status=missing")
    && str_contains($dashboardHtml, 'Start · Attendance') && str_contains($settingsHtml, 'Salary & tax')
    && str_contains($dashboardHtml, 'Loans & Deductions') && str_contains($settingsHtml, '#statutory-defaults')
    && str_contains($settingsHtml, 'id="statutory-defaults"') && str_contains($settingsHtml, 'name="pt_amount"')
    && str_contains($settingsHtml, 'name="return_to"')
    && str_contains($settingsHtml, 'Bank layouts'), 'Payroll dashboard and settings link to scoped tools');
$loanDirectory = new App\Modules\Payroll\Controllers\SalaryLoanController();
$initWork($loanDirectory);
$request->setGlobal('get', $payrollQuery + ['employee' => (string) $workEmployee['id']]);
$personalLoans = html_entity_decode($loanDirectory->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($personalLoans, "/employees/{$workEmployee['id']}/payroll?month=$payrollMonth")
    && str_contains($personalLoans, 'All loans') && ! str_contains($personalLoans, 'id="loan-month"'),
    'Employee loan page keeps the selected month and omits organization-wide recoveries');
$request->setGlobal('get', ['employee' => '999999999']);
check($loanDirectory->index($company)->getStatusCode() === 403, 'An unknown employee cannot open a company-wide loan list');
$request->setGlobal('get', $payrollQuery);
check(str_contains($salariesHtml, 'Employee Salaries') && str_contains($salariesHtml, 'INR 30252.50')
    && str_contains($salariesHtml, 'Linked employees') && str_contains($salariesHtml, 'Login not linked')
    && str_contains($salariesHtml, 'salary-deduction-total')
    && str_contains($salariesHtml, 'Basic pay') && str_contains($salariesHtml, 'Salary history')
    && str_contains($salariesHtml, "?month=$payrollMonth#salary-structure")
    && ! str_contains($salariesHtml, 'Monthly payroll steps'), 'Salary directory is separate from monthly processing');
check(str_contains($markup, 'INR 30252.50') && str_contains($markup, 'Statutory settings need review')
    && str_contains($markup, 'INR 19800.15') && str_contains($markup, 'Employee login not linked')
    && str_contains($markup, 'View onboarding')
    && str_contains($markup, "/employees/onboarding/$newDraft")
    && str_contains($markup, "/employees/{$workEmployee['id']}/deductions")
    && str_contains($markup, 'INR 350.25 (1)') && str_contains($markup, 'INR 860.75 (2)') && str_contains($markup, 'BDT 35.00 (1)')
    && str_contains($markup, 'Payroll leaver fixture') && str_contains($markup, 'Exit · 22-05-2001')
    && ! str_contains($markup, 'Future payroll starter') && ! str_contains($markup, 'INR 49999.00')
    && ! str_contains($markup, 'INR 88888.99') && ! str_contains($markup, 'INR 71100.20')
    && ! str_contains($markup, 'INR 71200.20') && ! str_contains($markup, 'INR 71300.20')
    && ! str_contains($markup, 'Private advance fixture') && ! str_contains($markup, 'Private deduction fixture'),
    'Payroll preparation shows effective salary, pending employee setup and separate totals for active drafts and non-voided advances');
check(str_contains($markup, 'id="prepare-month"') && str_contains($markup, 'name="source_hash"')
    && str_contains($markup, 'Prepare & review days'), 'Quick preparation uses a source-bound confirmation');
check(str_contains($markup, 'data-pay-editor') && str_contains($markup, 'Deduction breakdown')
    && str_contains($markup, 'Est. net') && str_contains($markup, '#edit-salary-structure'),
    'The monthly list exposes full-month estimates, deduction breakdown and inline salary editing.');
check(str_contains($markup, 'aria-label="Change payroll month"')
    && str_contains($markup, "/payroll/inputs?month=$payrollMonth")
    && str_contains($markup, "/payroll/final?month=$payrollMonth")
    && str_contains($markup, "/payroll/loans?month=$payrollMonth")
    && str_contains($markup, "/payroll/drafts?month=$payrollMonth")
    && str_contains($markup, '#payroll-preparation-records'),
    'The payroll menu and preparation shortcuts carry the selected month');
check(str_contains($markup, 'href="#payroll-setup-guide" data-editor-trigger')
    && str_contains($markup, 'id="payroll-setup-guide" data-record-editor')
    && str_contains($markup, 'class="payroll-preparation-money"')
    && str_contains($markup, 'class="payroll-preparation-deductions"'),
    'Payroll preparation offers an on-demand setup guide and groups salary and deduction values in the list');
check(str_contains($markup, 'data-status-tone="warning">Employee login not linked')
    && str_contains($markup, 'data-status-tone="danger">Salary missing')
    && str_contains($markup, 'data-payroll-tone="danger"'),
    'Payroll preparation distinguishes missing salaries from pending account setup');
$request->setGlobal('get', $payrollQuery + ['q' => 'PAY-MAY', 'status' => 'advances']);
$filtered = $payrollPage->index($company)->getBody();
check(str_contains(html_entity_decode($filtered), "branch=$workBranch&view=inputs&q=PAY-MAY&status=advances"),
    'Changing months retains the selected branch, employee query and status');
check(str_contains($filtered, 'PAY-MAY') && str_contains($filtered, 'Remove filter PAY-MAY')
    && ! str_contains($filtered, 'Payroll setup fixture') && str_contains($filtered, '<details class="filter-panel">'),
    'The payroll input filters use employee number and keep the standard closed filter panel');
$request->setGlobal('get', ['month' => '2001-06', 'q' => 'PAY-MAY'] + $payrollQuery);
$june = $payrollPage->index($company)->getBody();
check(str_contains($june, 'INR 49999.00') && str_contains($june, 'Salary structure missing for this version')
    && ! str_contains($june, 'INR 350.25'), 'New salary versions do not inherit an older structure, and expired installments leave the month');
$request->setGlobal('get', ['month' => '2001-06'] + $payrollQuery);
check(! str_contains($payrollPage->index($company)->getBody(), 'Payroll leaver fixture'), 'A former employee without selected-month inputs stays out of later periods');

$request->setGlobal('get', ['month' => $payrollMonth]);
$salaryPage = new App\Modules\Payroll\Controllers\EmployeePayrollController();
$initWork($salaryPage);
$salaryMarkup = html_entity_decode($salaryPage->index($company, (int) $workEmployee['id'])->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($salaryMarkup, 'data-pay-tone="pay"') && str_contains($salaryMarkup, 'data-pay-tone="applies"')
    && str_contains($salaryMarkup, 'data-pay-tone="review"') && str_contains($salaryMarkup, 'data-pay-tone="neutral"')
    && str_contains($salaryMarkup, 'In effect') && str_contains($salaryMarkup, 'Scheduled'),
    'The selected payroll month distinguishes salary versions and statutory coverage');
check(str_contains($salaryMarkup, 'name="salary_month" value="2001-05"'),
    'Payroll preparation carries the month into the existing salary editor');
check(str_contains($salaryMarkup, 'href="#salary-structure" data-editor-trigger'),
    'The salary history toolbar opens the salary structure editor');
$bankPage = new App\Modules\Employees\Controllers\EmployeeSensitiveRecordsController();
$initWork($bankPage);
check(str_contains(html_entity_decode($bankPage->index($company, (int) $workEmployee['id'], 'bank')->getBody()),
    "/employees/{$workEmployee['id']}/payroll#salary-structure"), 'Bank details deep-link to the authorized salary editor');
check(App\Modules\Payroll\Services\EmployeePayrollProfiles::readOnlyReason(['active' => 1]) === ''
    && str_contains(App\Modules\Payroll\Services\EmployeePayrollProfiles::readOnlyReason(
        ['active' => 0]), 'inactive'), 'Active salary records are editable and inactive ones stay read-only');
$request->setGlobal('get', $payrollQuery + ['view' => 'attendance']);
$attendanceMarkup = html_entity_decode($payrollPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($attendanceMarkup, 'Reopened') && str_contains($attendanceMarkup, "/attendance/month-end?branch=$workBranch&month=$payrollMonth")
    && ! str_contains($attendanceMarkup, 'Recheck the corrected break'), 'The branch tab links to the existing operational review without disclosing its notes');
$reviewNow = new DateTimeImmutable('2001-06-01T03:30:00Z');
$monthReview->save($attendanceScope, $workBranch, $payrollMonth, $adminMonthActor, 'reviewed', 2, $correctedReport['hash'], 'Payroll fixture review', $reviewNow);
$db->table('hr_attendance_breaks')->where($attendanceScope + ['id' => $breakId])->update(['end_utc' => '2001-05-12T09:20:00Z']);
check(str_contains($payrollPage->index($company)->getBody(), 'Ready for payroll'),
    'A clean change to recorded attendance does not force a second manual branch review');

$request->setGlobal('get', ['branch' => '2147483647'] + $payrollQuery);
$initWork($payrollPage);
check($payrollPage->index($company)->getStatusCode() === 403, 'Unknown branches cannot be supplied to the payroll preparation route');
$request->setGlobal('get', $payrollQuery);
$initWork($payrollPage);
check($payrollPage->index($other)->getStatusCode() === 403, 'Payroll preparation requires a grant in the selected organization');
check($payrollPage->salaries($other)->getStatusCode() === 403, 'Salary management enforces organization scope');
check($workspaceController->dashboard($other)->getStatusCode() === 403, 'Payroll dashboard rejects other companies');
$switchCaseActor($taskManager);
$initWork($workspaceController);
check($workspaceController->settings($company)->getStatusCode() === 403, 'Branch management cannot configure company payroll');
$initWork($payrollPage);
check($payrollPage->index($company)->getStatusCode() === 403, 'Branch manager attendance access never grants salary access');
$switchCaseActor($users->findById($adminId));
$initWork($payrollPage);
check($payrollPage->index($company)->getStatusCode() === 403, 'Platform technical access never grants salary access');
$switchCaseActor($payrollReader);
$initWork($payrollPage);
$request->setGlobal('get', $payrollQuery + ['status' => 'missing']);
$missing = $payrollPage->index($company)->getBody();
check(! str_contains($missing, 'id="prepare-month"'), 'Limited payroll users cannot start a worksheet');
check(str_contains($missing, 'Payroll leaver fixture') && ! str_contains($missing, 'PAY-MAY') && ! str_contains($missing, 'Branch attendance'),
    'A payroll role can follow up on missing salary records without receiving attendance privileges');
$request->setGlobal('get', $payrollQuery + ['view' => 'attendance']);
$initWork($payrollPage);
check($payrollPage->index($company)->getStatusCode() === 403, 'The branch attendance tab checks its own permission on a direct GET');
$request->setGlobal('get', $payrollQuery + ['view' => 'summary']);
check($payrollPage->index($company)->getStatusCode() === 403, 'Individual pay summary requires attendance and leave access');
$switchCaseActor($orgAdmin);
$request->setGlobal('get', []);
echo "Passed payroll preparation month and scope, salary versions, onboarding, drafts, advances, and operational review status.\n";
