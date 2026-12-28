<?php

declare(strict_types=1);

$advances = new App\Modules\Payroll\Services\EmployeeAdvances($db);
$advanceModel = new App\Modules\Payroll\Models\EmployeeAdvanceModel($db);
$recoveryModel = new App\Modules\Payroll\Models\PayrollInputModel($db);
$advances->record($workEmployee, $reviewer, 'INR', '2002-09-01', 'CALC-ADV-PAID', '500.00', 'Synthetic advance payment');
$advanceId = (int) $advanceModel->versionsForReference($workEmployee, 'CALC-ADV-PAID')[0]['id'];

$switchCaseActor($orgAdmin);
$request->setMethod('GET');
$request->setGlobal('get', []);
$employmentController = new App\Modules\Employees\Controllers\EmploymentController();
$initWork($employmentController);
check(str_contains($employmentController->index($company, $subject)->getBody(), 'Schedule recovery'),
    'Employment history links an active advance to the recovery editor');
$request->setGlobal('get', ['employee_id' => (string) $subject, 'advance_id' => (string) $advanceId, 'month' => $attendancePeriod]);
$initWork($inputController);
$recoveryMarkup = $inputController->index($company)->getBody();
check(str_contains($recoveryMarkup, 'Schedule advance recovery') && str_contains($recoveryMarkup, 'CALC-ADV-PAID')
    && str_contains($recoveryMarkup, 'INR 500.00') && str_contains($recoveryMarkup, 'name="advance_id"'),
    'The recovery editor binds the employee and source payment and displays the available balance');

$recoveryForm = array_replace($inputForm, [
    'month' => $attendancePeriod, 'category' => 'advance_recovery', 'advance_id' => (string) $advanceId,
    'reference' => 'CALC-ADV-RECOVERY', 'request_key' => bin2hex(random_bytes(16)), 'amount' => '250.00',
]);
$expectInputFailure(fn () => $inputService->create($attendanceScope, $payrollAuthor, array_replace($recoveryForm, ['month' => '2002-08'])),
    'Advance recovery cannot precede the payment month');
$expectInputFailure(fn () => $inputService->create($attendanceScope, $payrollAuthor, array_replace($recoveryForm, ['employee_id' => (string) $employeeId])),
    'A payment recorded against another employee cannot back a recovery');
$expectInputFailure(fn () => $inputService->create($attendanceScope, $payrollAuthor, array_replace($recoveryForm, ['category' => 'deduction'])),
    'Only an advance recovery can carry a payment link');

$switchCaseActor($payrollReader);
$initWork($inputController);
$request->setMethod('POST');
$request->setGlobal('post', $recoveryForm);
$request->setHeader('X-HRM-Form', '1');
$recoveryAjax = $formFilter->after($request, $inputController->create($company));
$request->removeHeader('X-HRM-Form');
$recoveryRow = $recoveryModel->byRequest($attendanceScope, $payrollAuthor, $recoveryForm['request_key']);
$recoveryId = (int) $recoveryRow['id'];
check(json_decode($recoveryAjax->getBody(), true)['location'] === site_url("organization/$company/payroll/inputs/$recoveryId")
    && (int) $inputHistory->version($attendanceScope, $recoveryId, 1)['advance_id'] === $advanceId,
    'The shared AJAX form creates a recovery draft with the payment link in its revision history');
$otherInstallment = $inputService->create($attendanceScope, $payrollAuthor, array_replace($recoveryForm, [
    'month' => '2002-10', 'amount' => '300.00', 'reference' => 'CALC-ADV-RECOVERY-2', 'request_key' => bin2hex(random_bytes(16)),
]));
$expectInputFailure(fn () => $inputService->change($attendanceScope, $payrollAuthor, $recoveryId, array_replace($recoveryForm, [
    'action' => 'edit', 'revision' => '1', 'advance_id' => (string) ($advanceId + 1),
])), 'Editing a recovery cannot reassign its payment');
foreach ([$recoveryId, $otherInstallment] as $installment) {
    $inputService->change($attendanceScope, $payrollAuthor, $installment, ['action' => 'submit', 'revision' => '1']);
}
$approveRecovery = ['action' => 'approve', 'revision' => '2', 'action_reason' => 'Synthetic advance recovery evidence verified'];
$inputService->change($attendanceScope, $reviewer, $recoveryId, $approveRecovery);
$expectInputFailure(fn () => $inputService->change($attendanceScope, $reviewer, $otherInstallment, $approveRecovery),
    'Approval rechecks the combined recovery limit across payroll months');
$expectInputFailure(fn () => $advances->void($workEmployee, $reviewer, $advanceId, 'Synthetic payment correction'),
    'The source payment stays active while an approved recovery uses it');
check($recoveryModel->approvedRecoveryTotals($workEmployee) === [$advanceId => 25000]
    && $inputService->create($attendanceScope, $payrollAuthor, $recoveryForm) === $recoveryId,
    'Only approved installments reserve the advance balance and the original form remains replayable');

$deductionId = $inputService->create($attendanceScope, $payrollAuthor, array_replace($inputForm, [
    'month' => $attendancePeriod, 'category' => 'deduction', 'amount' => '100.25',
    'reference' => 'CALC-AUTH-DEDUCT', 'request_key' => bin2hex(random_bytes(16)),
]));
$inputService->change($attendanceScope, $payrollAuthor, $deductionId, ['action' => 'submit', 'revision' => '1']);
$inputService->change($attendanceScope, $reviewer, $deductionId, [
    'action' => 'approve', 'revision' => '2', 'action_reason' => 'Synthetic authorization verified',
]);
$switchCaseActor($reconReviewer);
$request->setMethod('GET');
$request->setGlobal('get', []);
echo "Passed advance recovery scope, shared AJAX, immutable payment linkage and approval limits.\n";
