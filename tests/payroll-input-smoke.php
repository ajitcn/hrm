<?php

declare(strict_types=1);

// Exercise the same workspace routes and services with the synthetic payroll accounts.
$inputController = new App\Modules\Payroll\Controllers\PayrollInputController();
$inputModel = new App\Modules\Payroll\Models\PayrollInputModel($db);
$inputHistory = new App\Modules\Payroll\Models\PayrollInputEventModel($db);
$inputService = new App\Modules\Payroll\Services\PayrollInputs($db);
$payrollAuthor = (int) $payrollReader->id;
$reviewer = (int) $orgAdmin->id;
$subject = (int) $workEmployee['id'];
$inputPath = "organization/$company/payroll/inputs";
$inputForm = [
    'employee_id' => (string) $subject, 'month' => '2001-07', 'category' => 'bonus', 'reference' => 'TEST-BONUS-01',
    'amount' => '850.25', 'input_reason' => 'Private synthetic one-time bonus reason', 'request_key' => bin2hex(random_bytes(16)),
];

$switchCaseActor($payrollReader);
$expectInputFailure = static function (callable $operation, string $message): void {
    try {
        $operation();
    } catch (DomainException) {
        return;
    }
    throw new RuntimeException($message);
};
$instantInput = array_replace($inputForm, [
    'month' => '2001-01', 'reference' => 'IMMEDIATE-TEST', 'request_key' => bin2hex(random_bytes(16)),
    'submission_state' => 'approved', 'approval_reason' => 'Synthetic checked amount',
]);
$expectInputFailure(fn () => $inputService->create($attendanceScope, $payrollAuthor, $instantInput), 'Input permission alone cannot auto approve');
$expectInputFailure(fn () => $inputService->create($attendanceScope, $reviewer, ['approval_reason' => ''] + $instantInput), 'Approval needs a reason');
$instantId = $inputService->create($attendanceScope, $reviewer, $instantInput);
check($inputService->create($attendanceScope, $reviewer, $instantInput) === $instantId
    && $inputModel->record($attendanceScope, $instantId)['state'] === 'approved'
    && count($inputHistory->history($attendanceScope, $instantId)) === 3, 'Immediate HR approval preserves all transitions and replays safely');
$request->setGlobal('get', ['month' => '2001-07']);
$initWork($inputController);
$list = $inputController->index($company)->getBody();
if (class_exists(ZipArchive::class) && class_exists(XMLWriter::class)) {
    check(str_contains($list, 'Import monthly adjustments'), 'Open month offers a draft-only import');
    $request->setGlobal('get', ['month' => '2001-07', 'sheet' => '1', 'find' => 'PAY-MAY']);
    $gridHtml = $inputController->index($company)->getBody();
    check(str_contains($gridHtml, 'data-adjustment-grid') && str_contains($gridHtml, 'PAY-MAY'), 'Numbered employees can be located on the worksheet');
    $request->setGlobal('get', ['month' => '2001-07']);
    $batchPage = new App\Modules\Payroll\Controllers\PayrollBatchController();
    $initWork($batchPage);
    $request->setMethod('POST')->setGlobal('post', ['operation' => 'manual', 'month' => '2001-07',
        'entries' => [['PAY-MAY', '', '12.50', '', 'Sample adjustment']]]);
    check(str_contains($batchPage->submit($company)->getHeaderLine('Location'), '#batch-preview'), 'Worksheet preview returns to the input list');
    $request->setMethod('GET');
    check(str_contains($inputController->index($company)->getBody(), 'Sample adjustment')
        && ! $inputModel->monthEvidence($attendanceScope, '2001-07-01'), 'Preview does not commit a draft');
    check(App\Modules\Payroll\Services\PayrollBatch::pending($attendanceScope, $reviewer) === null,
        'A different actor cannot reuse the session preview');
    session()->remove('payroll_sheet');
    $batchService = new App\Modules\Payroll\Services\PayrollBatch($db);
    $headers = App\Modules\Payroll\Services\PayrollBatch::HEADERS;
    $sheetBytes = (new App\Modules\Reports\Services\ExcelReport())->render($headers,
        [['PAY-MAY', '10.05', '20.25', '', 'Synthetic input']]);
    $fixture = tempnam(WRITEPATH, 'sheet-test-');
    try {
        file_put_contents($fixture, $sheetBytes);
        $batchRows = (new App\Modules\Employees\Services\EmployeeWorkbook())->rows($fixture, template: $headers);
    } finally {
        unlink($fixture);
    }
    $reviewSheet = fn (array $rows): array => $batchService->preview($attendanceScope, $payrollAuthor, '2001-09', 'INR', $rows);
    $batchPreview = $reviewSheet($batchRows);
    check(! $batchPreview['errors'] && count($batchPreview['items']) === 2
        && $batchPreview['totals']['Bonus'] === 'INR 20.25', 'Excel preview matches employee and preserves exact amounts');
    check($reviewSheet([...$batchRows, ...$batchRows])['errors'] !== [], 'Duplicate employee rows are rejected');
    check($reviewSheet([['Employee Number' => 'MISSING'] + $batchRows[2]])['errors'] !== [], 'Unknown employees fail closed');
    check($reviewSheet([['Bonus' => '1.234'] + $batchRows[2]])['errors'] !== [], 'Fractional minor units are rejected');
    $db->transBegin();
    try {
        $batchService->apply($attendanceScope, $payrollAuthor, $batchPreview);
        $batchEvidence = $inputModel->monthEvidence($attendanceScope, '2001-09-01');
        check(count($batchEvidence) === 2 && array_unique(array_column($batchEvidence, 'state')) === ['draft'],
            'Batch inputs are drafts and preserve the existing review path');
        $expectInputFailure(fn () => $batchService->apply($attendanceScope, $payrollAuthor, $batchPreview), 'Replaying the sheet is refused');
    } finally {
        $db->transRollback();
    }
    check(! $inputModel->monthEvidence($attendanceScope, '2001-09-01'), 'Batch respects transaction rollback');
}
check(str_contains($list, 'No one-time adjustments for July 2001')
    && str_contains(html_entity_decode($list), '/payroll/salaries?month=2001-07'), 'Empty adjustments link to the selected salary month');
$request->setGlobal('get', ['month' => '2001-07', 'q' => 'no matching adjustment']);
$filteredInputs = html_entity_decode($inputController->index($company)->getBody());
check(str_contains($filteredInputs, 'Clear filters') && str_contains($filteredInputs, '/payroll/inputs?month=2001-07'),
    'An empty search can be cleared without changing payroll month');
$request->setGlobal('get', ['month' => '2001-07']);
check(str_contains($list, 'id="new-payroll-input" data-record-editor') && str_contains($list, '<details class="filter-panel">'),
    'One-time payroll input creation uses the standard record page and centered editor');
$request->setGlobal('get', ['month' => '2001-07', 'employee_id' => (string) $subject]);
$selectedInput = $inputController->index($company)->getBody();
check(preg_match('~<select name="employee_id"[^>]*>(.*?)</select>~s', $selectedInput, $inputOptions)
    && str_contains($inputOptions[1], '<option value="' . $subject . '" selected>'),
    'Direct payroll input links preselect the eligible employee in the selected month');
$request->setGlobal('get', ['month' => '2001-07']);
$request->setMethod('POST');
$request->setGlobal('post', $inputForm);
$request->setHeader('X-HRM-Form', '1');
$ajaxCreate = $formFilter->after($request, $inputController->create($company));
$request->removeHeader('X-HRM-Form');
$inputRecord = $inputModel->byRequest($attendanceScope, $payrollAuthor, $inputForm['request_key']);
$inputId = (int) $inputRecord['id'];
check(json_decode($ajaxCreate->getBody(), true)['location'] === site_url("$inputPath/$inputId")
    && $inputRecord['state'] === 'draft' && (int) $inputRecord['amount_minor'] === 85025,
    'The shared AJAX form saves a scoped draft with exact minor units and redirects to its detail');
check($inputService->create($attendanceScope, $payrollAuthor, $inputForm) === $inputId
    && count($inputHistory->history($attendanceScope, $inputId)) === 1, 'Create retries are idempotent');

$expectInputFailure(fn () => $inputService->create($attendanceScope, $payrollAuthor, array_replace($inputForm, [
    'reference' => 'test-bonus-01', 'request_key' => bin2hex(random_bytes(16)), 'month' => '2001-08',
])), 'A normalized source reference must not be counted twice for the same employee');
$expectInputFailure(fn () => $inputService->create($attendanceScope, $payrollAuthor, array_replace($inputForm, ['amount' => '850.26'])),
    'A replay key cannot change the original amount');
$expectInputFailure(fn () => $inputService->create($attendanceScope, $payrollAuthor, array_replace($inputForm, [
    'employee_id' => (string) $leaverId, 'reference' => 'SELF', 'request_key' => bin2hex(random_bytes(16)),
])), 'A payroll user must not prepare their own input');

$request->setGlobal('post', ['action' => 'submit', 'revision' => '1']);
$request->setHeader('X-HRM-Form', '1');
$ajaxSubmit = $formFilter->after($request, $inputController->change($company, $inputId));
$request->removeHeader('X-HRM-Form');
$inputController->change($company, $inputId);
check(json_decode($ajaxSubmit->getBody(), true)['location'] === site_url("$inputPath/$inputId")
    && count($inputHistory->history($attendanceScope, $inputId)) === 2
    && $inputModel->record($attendanceScope, $inputId)['state'] === 'pending', 'Submission and its exact AJAX replay append only one event');
$expectInputFailure(fn () => $inputService->change($attendanceScope, $payrollAuthor, $inputId, [
    'action' => 'approve', 'revision' => '2', 'action_reason' => 'Tried to approve the same input',
]), 'The preparer cannot approve their own entry');

$orgInput = $inputService->create($attendanceScope, $reviewer, array_replace($inputForm, [
    'reference' => 'TEST-REVIEWER-PREPARED', 'request_key' => bin2hex(random_bytes(16)),
]));
$inputService->change($attendanceScope, $reviewer, $orgInput, ['action' => 'submit', 'revision' => '1']);
$expectInputFailure(fn () => $inputService->change($attendanceScope, $reviewer, $orgInput, [
    'action' => 'approve', 'revision' => '2', 'action_reason' => 'Tried to approve a reviewer-prepared entry',
]), 'An authorized reviewer remains prohibited from approving their own preparation');
$expectInputFailure(fn () => $inputService->change($attendanceScope, $payrollAuthor, $orgInput, [
    'action' => 'approve', 'revision' => '2', 'action_reason' => 'Tried to approve without a reviewer grant',
]), 'Payroll access alone does not grant approval of another preparer’s entry');

$switchCaseActor($orgAdmin);
$initWork($inputController);
$reviewMarkup = $inputController->detail($company, $inputId)->getBody();
check(str_contains($reviewMarkup, 'One-time addition') && str_contains($reviewMarkup, '07-2001')
    && str_contains($reviewMarkup, 'data-status-tone="warning"') && str_contains($reviewMarkup, '2 revisions'),
    'The input summary identifies the adjustment, payroll month, pending status and revision count');
check(str_contains($reviewMarkup, 'id="input-approve" data-record-editor') && str_contains($reviewMarkup, 'id="input-return" data-record-editor')
    && ! str_contains($reviewMarkup, 'id="input-edit"'), 'A separate reviewer can approve or return the entry through the centered forms');
$inputService->change($attendanceScope, $reviewer, $inputId, ['action' => 'return', 'revision' => '2', 'action_reason' => 'Verify the source amount']);
$returnedDetail = $inputController->detail($company, $inputId)->getBody();
check(str_contains($returnedDetail, 'Latest action note') && str_contains($returnedDetail, 'Verify the source amount')
    && str_contains($returnedDetail, 'data-status-tone="danger"'), 'Returned inputs show the reviewer note above history');
$inputService->change($attendanceScope, $payrollAuthor, $inputId, [
    'action' => 'edit', 'revision' => '3', 'month' => '2001-08', 'category' => 'bonus',
    'amount' => '870.50', 'input_reason' => 'Corrected private bonus reason',
]);
$expectInputFailure(fn () => $inputService->change($attendanceScope, $reviewer, $inputId, [
    'action' => 'approve', 'revision' => '2', 'action_reason' => 'Stale open tab',
]), 'A stale reviewer cannot approve terms that changed after return');
$inputService->change($attendanceScope, $payrollAuthor, $inputId, ['action' => 'submit', 'revision' => '4']);
$inputService->change($attendanceScope, $reviewer, $inputId, ['action' => 'approve', 'revision' => '5', 'action_reason' => 'Verified source amount']);
$approved = $inputModel->record($attendanceScope, $inputId);
check($approved['state'] === 'approved' && $approved['month_start'] === '2001-08-01' && (int) $approved['amount_minor'] === 87050
    && (int) $inputHistory->version($attendanceScope, $inputId, 1)['amount_minor'] === 85025,
    'Returning, editing and approving preserve the original amount and the new payroll month');
$request->setGlobal('get', ['month' => '2001-08', 'branch' => (string) $workBranch]);
$prep = new App\Modules\Payroll\Controllers\PayrollPreparationController();
$initWork($prep);
$prepMarkup = html_entity_decode($prep->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(preg_match('~<dt>Approved</dt>\s*<dd>1</dd>~', $prepMarkup) === 1
    && str_contains($prepMarkup, "payroll/inputs?month=2001-08&branch_id=$workBranch")
    && str_contains($prepMarkup, 'href="#prepare-month" data-editor-trigger')
    && str_contains($prepMarkup, site_url("organization/$company/payroll/drafts") . '?month=2001-08'),
    'Payroll preparation offers direct preparation and draft history and keeps the adjustment link scoped to the selected period and branch');
check(str_contains($prepMarkup, 'aria-label="Payroll pages"')
    && str_contains($prepMarkup, 'href="' . site_url("organization/$company/payroll/preparation") . '?month=2001-08" aria-current="page"'),
    'Payroll navigation identifies the current page and preserves the month');

$payslipModel = new App\Modules\Payroll\Models\EmployeePayslipModel($db);
$payrollSubject = $attendanceScope + ['id' => $subject];
$slip = $payslipModel->add($payrollSubject, [
    'effective_month' => '2001-08-01', 'version' => 1, 'state' => 'pending', 'reference' => 'SYNTHETIC-PAYSLIP',
    'ciphertext' => 'synthetic fixture for status only', 'preparer_id' => $reviewer, 'created_at' => '2001-08-31T00:00:00Z',
]);
$voidInput = ['action' => 'void', 'revision' => '6', 'action_reason' => 'Source document withdrawn'];
$expectInputFailure(fn () => $inputService->change($attendanceScope, $reviewer, $inputId, $voidInput),
    'A pending payslip prevents voiding approved inputs for its month');
$expectInputFailure(fn () => $inputService->create($attendanceScope, $payrollAuthor, array_replace($inputForm, [
    'reference' => 'LATE-ENTRY', 'month' => '2001-08', 'request_key' => bin2hex(random_bytes(16)),
])), 'A pending payslip prevents adding a draft for its month');
$payslipModel->review($payrollSubject, $slip, ['state' => 'rejected']);
$inputService->change($attendanceScope, $reviewer, $inputId, $voidInput);
check($inputModel->record($attendanceScope, $inputId)['state'] === 'voided'
    && $inputHistory->version($attendanceScope, $inputId, 6)['state'] === 'approved'
    && count($inputHistory->history($attendanceScope, $inputId)) === 7,
    'Voiding an unused approval retains all seven revisions');

$request->setGlobal('get', ['month' => '2001-08', 'state' => 'voided', 'q' => 'TEST-BONUS-01']);
$initWork($inputController);
$filteredInputs = $inputController->index($company)->getBody();
$inputMarkup = html_entity_decode($filteredInputs, ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(preg_match('~<a href="[^"]*month=2001-08[^"]*q=TEST-BONUS-01[^"]*state=voided" aria-current="page">Voided</a>~', $inputMarkup) === 1,
    'Voided input status remains visibly selected and preserves the period and search');
check(str_contains($filteredInputs, 'INR 870.50') && str_contains($filteredInputs, 'TEST-BONUS-01')
    && ! str_contains($filteredInputs, 'Corrected private bonus reason')
    && $db->table('hr_admin_audit')->like('action', 'payroll_input.', 'after')->like('after_json', 'Private synthetic')->countAllResults() === 0,
    'Filtered input summaries and general audit omit free-text financial evidence');
check($inputController->detail($other, $inputId)->getStatusCode() === 403, 'Direct links cannot load input details across organizations');
$expectInputFailure(fn () => $inputService->change(['company_id' => $other, 'tenant_id' => $tenant], $reviewer, $inputId, $voidInput),
    'A guessed input ID cannot be mutated through another company scope');
$historyPage = new App\Modules\Employees\Controllers\EmployeeDeductionDraftsController();
$initWork($historyPage);
$request->setGlobal('get', []);
$deductionReference = 'TEST-REVIEWED-DEDUCTION';
$deductionInputId = $inputService->create($attendanceScope, $payrollAuthor, array_replace($inputForm, [
    'month' => '2002-09', 'category' => 'deduction', 'reference' => $deductionReference, 'request_key' => bin2hex(random_bytes(16)),
]));
$inputService->change($attendanceScope, $payrollAuthor, $deductionInputId, ['action' => 'submit', 'revision' => '1']);
$pendingHistory = $historyPage->index($company, $subject)->getBody();
check(str_contains($pendingHistory, 'Planning draft') && str_contains($pendingHistory, 'Cancelled deduction fixture')
    && str_contains($pendingHistory, $deductionReference) && str_contains($pendingHistory, '>Awaiting review</span>')
    && ! str_contains($pendingHistory, 'TEST-BONUS-01'),
    'Deduction history distinguishes planning estimates from reviewed payroll inputs and excludes earnings');
$inputService->change($attendanceScope, $reviewer, $deductionInputId, [
    'action' => 'approve', 'revision' => '2', 'action_reason' => 'Verified synthetic deduction',
]);
$request->setGlobal('get', ['status' => 'Approved']);
$approvedHistory = html_entity_decode($historyPage->index($company, $subject)->getBody());
check(str_contains($approvedHistory, $deductionReference) && str_contains($approvedHistory, '>Approved</span>')
    && str_contains($approvedHistory, "/payroll/inputs/$deductionInputId")
    && str_contains($approvedHistory, '<details class="filter-panel">') && str_contains($approvedHistory, '>1 active</span>')
    && str_contains($approvedHistory, 'class="button quiet record-search-reset"')
    && ! str_contains($approvedHistory, 'Private deduction fixture')
    && ! str_contains($historyPage->index($company, (int) $otherWorkEmployee['id'])->getBody(), $deductionReference)
    && $historyPage->index($other, $subject)->getStatusCode() === 403,
    'Deduction history shows the recorded approval and source link with a scoped status filter');
$inputService->change($attendanceScope, $reviewer, $deductionInputId, [
    'action' => 'void', 'revision' => '3', 'action_reason' => 'Voided synthetic deduction',
]);
$request->setGlobal('get', ['status' => 'Voided']);
$voidedHistory = $historyPage->index($company, $subject)->getBody();
check(str_contains($voidedHistory, $deductionReference) && str_contains($voidedHistory, '>Voided</span>'),
    'Voiding an approval updates its recorded status in deduction history');
$request->setGlobal('get', []);
$planModel = new App\Modules\Employees\Models\EmployeeDeductionPlanModel($db);
$planScope = $attendanceScope + ['employee_id' => $subject];
$legacyPlanId = (int) $planModel->insert($planScope + [
    'label' => 'Previously linked plan', 'first_month' => '2002-09-01', 'months' => 1,
    'amount_minor' => 85025, 'currency' => 'INR', 'created_at' => '2002-09-01T00:00:00Z',
]);
$planLinks = new App\Modules\Payroll\Models\PayrollDeductionPlanInputModel($db);
$planLinks->insert($planScope + [
    'input_id' => $deductionInputId, 'plan_id' => $legacyPlanId, 'month_start' => '2002-09-01',
    'authorization_reference' => 'LEGACY-SYNTHETIC-AUTHORIZATION',
], false);
check(str_contains($historyPage->index($company, $subject)->getBody(), 'Previously linked plan'),
    'Previously linked payroll inputs retain their source and payroll status');

$request->setGlobal('get', []);
$planInputsBefore = $db->table('hr_payroll_inputs')->where($planScope)->countAllResults();
$planStart = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m');
$planForm = [
    'action' => 'deduction-plan', 'label' => 'Directly approved synthetic plan', 'first_month' => $planStart,
    'months' => '10', 'percentage' => '10', 'plan_status' => 'approved',
];
$planMarkup = $historyPage->index($company, $subject)->getBody();
check(str_contains($planMarkup, 'name="plan_status"') && str_contains($planMarkup, '<option value="approved">Approved</option>')
    && ! str_contains($planMarkup, 'Submit for payroll review')
    && ! str_contains(html_entity_decode($planMarkup), site_url("organization/$company/payroll/inputs") . '?category=deduction'),
    'The deduction form offers direct plan status without a monthly submission step or one-time payroll shortcut');
$request->setGlobal('post', $planForm);
$request->setHeader('X-HRM-Form', '1');
$planSaved = $formFilter->after($request, $historyPage->save($company, $subject));
$request->removeHeader('X-HRM-Form');
$newPlan = $planModel->findByReference($planScope, $planForm['label'], $planStart . '-01');
check(json_decode($planSaved->getBody(), true)['location'] === site_url("organization/$company/employees/$subject/deductions")
    && ! empty($newPlan['approved_at']) && empty($newPlan['closed_at'])
    && $db->table('hr_payroll_inputs')->where($planScope)->countAllResults() === $planInputsBefore,
    'Saving Approved from the shared AJAX form changes the plan status without posting a payroll input');
$request->setGlobal('post', ['action' => 'close-deduction', 'plan_id' => (string) $newPlan['id']]);
$historyPage->save($company, $subject);
check(empty($planModel->findForEmployee($planScope, (int) $newPlan['id'])['closed_at']), 'A plan cannot close during its schedule');

$duePlan = $planModel->findByReference($planScope, 'Private deduction fixture', '2001-04-01');
$duePlanId = (int) $duePlan['id'];
$request->setGlobal('post', ['action' => 'approve-deduction', 'plan_id' => (string) $duePlanId]);
$historyPage->save($company, $subject);
$duePlan = $planModel->findForEmployee($planScope, $duePlanId);
check($duePlan['final_month'] === '2001-05-01' && ! empty($duePlan['approved_at']), 'An existing draft can be marked Approved directly');

$deductionDashboard = new App\Modules\Organizations\Controllers\Organization();
$initWork($deductionDashboard);
$request->setGlobal('get', ['branch' => (string) $workBranch, 'days' => '7']);
$dueMarkup = $deductionDashboard->overview($company)->getBody();
check(str_contains($dueMarkup, 'Deduction plans ready to close') && str_contains($dueMarkup, 'Private deduction fixture')
    && str_contains($dueMarkup, 'id="close-plan-' . $duePlanId . '" data-record-editor')
    && ! str_contains($dueMarkup, $planForm['label']), 'The dashboard offers closure for approved plans past their final month');
$switchCaseActor($taskManager);
$initWork($deductionDashboard);
check(! str_contains($deductionDashboard->overview($company)->getBody(), 'Private deduction fixture'),
    'Dashboard deduction plans require payroll access');
$switchCaseActor($orgAdmin);
$initWork($historyPage);
$request->setGlobal('post', [
    'action' => 'close-deduction', 'plan_id' => (string) $duePlanId,
    'return_to' => 'dashboard', 'branch' => (string) $workBranch, 'days' => '7',
]);
$request->setHeader('X-HRM-Form', '1');
$closedResponse = $formFilter->after($request, $historyPage->save($company, $subject));
$request->removeHeader('X-HRM-Form');
$historyPage->save($company, $subject);
$closedPlan = $planModel->findForEmployee($planScope, $duePlanId);
$initWork($deductionDashboard);
check(! empty($closedPlan['closed_at'])
    && json_decode($closedResponse->getBody(), true)['location'] === site_url("organization/$company/overview") . "?branch=$workBranch&days=7"
    && ! str_contains($deductionDashboard->overview($company)->getBody(), 'Private deduction fixture')
    && $db->table('hr_admin_audit')->where($attendanceScope + ['action' => 'employee_deduction.closed', 'subject_id' => $duePlanId])->countAllResults() === 1,
    'Dashboard closure is scoped, preserves filters and records one closing event on replay');
$request->setGlobal('get', ['status' => 'Closed']);
$closedHistory = $historyPage->index($company, $subject)->getBody();
check(str_contains($closedHistory, 'Private deduction fixture') && str_contains($closedHistory, '>Closed</span>')
    && $db->table('hr_payroll_inputs')->where($planScope)->countAllResults() === $planInputsBefore,
    'Closed plans remain in employee history without changing existing payroll inputs');
$switchCaseActor($taskManager);
$initWork($inputController);
check($inputController->index($company)->getStatusCode() === 403 && $inputController->create($company)->getStatusCode() === 403,
    'Branch attendance reviewers receive no payroll input access');
$switchCaseActor($orgAdmin);
$request->setGlobal('get', []);
echo "Passed one-time payroll inputs, exact amounts, AJAX, scope, separate review, history, duplicate protection and payslip guards.\n";
