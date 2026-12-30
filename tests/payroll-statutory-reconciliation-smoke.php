<?php

declare(strict_types=1);

$statutoryReconciliation = new App\Modules\Payroll\Services\PayrollStatutoryReconciliation($db);
$statutoryAmountModel = new App\Modules\Payroll\Models\PayrollStatutoryReconciliationModel($db);
$statutoryAmountController = new App\Modules\Payroll\Controllers\PayrollStatutoryReconciliationController();

$statutoryService->decide($attendanceScope, $reconActor, $esiVersion, 'approved', 'Synthetic ESI terms verified');
$tdsVersion = $statutoryService->propose($attendanceScope, $reviewer, [
    'scheme' => 'tds', 'effective_month' => $attendancePeriod, 'coverage' => 'configured',
    'terms' => 'Synthetic external withholding calculation', 'source_reference' => 'Synthetic source TDS',
    'request_key' => bin2hex(random_bytes(16)),
]);
$statutoryService->decide($attendanceScope, $reconActor, $tdsVersion, 'approved', 'Synthetic TDS terms verified');
$statSources = $attendanceDrafts->preview($attendanceScope, $draftCompany, $reconMonth);
$statDraftId = $attendanceDrafts->capture(
    $attendanceScope, $reviewer, $attendancePeriod, bin2hex(random_bytes(16)), $attendanceDrafts->hash($statSources), 'Synthetic current statutory sources',
);
$statDraft = (new App\Modules\Payroll\Models\PayrollDraftRunModel($db))->record($attendanceScope, $statDraftId);
$statCalculation = $calcService->preview($attendanceScope, $draftCompany, $statDraft, $reconActor, $testNow);
$statCalcId = $calcService->save(
    $attendanceScope, $statDraftId, $reconActor, $calcService->fingerprint($statCalculation), 'Synthetic statutory reconciliation source', $testNow,
);
$statPath = "organization/$company/payroll/drafts/$statDraftId/calculation/$statCalcId/statutory";
$statForm = [
    'action' => 'submit', 'previous_id' => '0', 'request_key' => bin2hex(random_bytes(16)),
    'reference' => 'SYNTHETIC-STAT-RECON-01',
    'amounts' => [
        'pf' => ['employee' => '125.08', 'employer' => '180.11'], 'esi' => ['employee' => '22.17', 'employer' => '41.22'],
        'tds' => ['employee' => '100.13'],
    ],
];
$statSubmit = fn (array $form, int $actor = 0): int => $statutoryReconciliation->submit(
    $attendanceScope, $statDraftId, $statCalcId, $subject, $actor ?: $reviewer, $form, $testNow,
);
$statDecide = fn (int $id, string $action, int $actor = 0) => $statutoryReconciliation->decide(
    $attendanceScope, $statDraftId, $statCalcId, $subject, $actor ?: $reconActor,
    ['action' => $action, 'entry_id' => (string) $id, 'reason' => 'Synthetic reconciliation decision'], $testNow,
);
$expectInputFailure(fn () => $statSubmit($statForm, $payrollAuthor), 'Payroll input access does not grant statutory amount preparation');
$expectInputFailure(fn () => $statutoryReconciliation->context($otherScope, $statDraftId, $statCalcId),
    'Another organization cannot open the saved calculation by guessed ID');
$missingProfile = $statSources;
$missingProfile['people'][$reconCandidate]['salary']['profile']['applicability']['esi'] = '';
$statutoryTerms = new App\Modules\Payroll\Services\PayrollStatutoryAmounts();
$auto = $statutoryTerms->amounts($statutoryTerms->requirements($statSources, $statCalculation, $subject),
    $statForm['amounts'], 2705107, ['pf' => ['use' => '1', 'wage' => '500.00']], 2720077, $attendancePeriod . '-01');
check($auto['pf']['employee'] === 617 && $auto['pf']['employer'] === 1173 && $auto['pf']['calculation']['wage'] === 50000
    && $auto['tds']['employee'] === 10013, 'Automatic amounts use the captured policy and keep external exceptions available');
$requirements = $statutoryTerms->requirements($missingProfile, $statCalculation, $subject);
check($requirements['esi']['problem'] === 'Employee applicability needs a decision'
    && ! $statutoryTerms->ready($requirements), 'Unresolved employee applicability prevents statutory amount entry');
$expectInputFailure(fn () => $statSubmit(array_replace($statForm, [
    'amounts' => ['pt' => ['employee' => '10.00']] + $statForm['amounts'],
])), 'An inapplicable scheme cannot carry a nonzero draft deduction');
$expectInputFailure(fn () => $statSubmit(array_replace($statForm, [
    'amounts' => ['tds' => ['employee' => '999999.00']] + $statForm['amounts'],
])), 'Employee statutory deductions cannot produce a negative balance');
$expectInputFailure(fn () => $statSubmit(array_replace($statForm, [
    'amounts' => ['pf' => ['employee' => '125.08']] + $statForm['amounts'],
])), 'Applicable contributions require an explicit amount including zero');

$switchCaseActor($orgAdmin);
$request->setMethod('GET');
$request->setGlobal('get', []);
$initWork($statutoryAmountController);
$initialQueue = $statutoryAmountController->index($company, $statDraftId, $statCalcId)->getBody();
$initialEmployee = $statutoryAmountController->employee($company, $statDraftId, $statCalcId, $subject)->getBody();
check(str_contains($initialQueue, '<details class="filter-panel">') && str_contains($initialQueue, 'Needs amounts')
    && str_contains($initialEmployee, 'id="statutory-submit" data-record-editor'),
    'Statutory reconciliation uses standard record filters and a centered editor');
$request->setMethod('POST');
$request->setGlobal('post', $statForm);
$request->setHeader('X-HRM-Form', '1');
$statAjax = $formFilter->after($request, $statutoryAmountController->change($company, $statDraftId, $statCalcId, $subject));
$request->removeHeader('X-HRM-Form');
$entry = $statutoryAmountModel->latest($attendanceScope, $statCalcId, $subject);
$statEntryId = (int) $entry['id'];
check(json_decode($statAjax->getBody(), true)['location'] === site_url("$statPath/$subject")
    && $statSubmit($statForm) === $statEntryId && count($statutoryAmountModel->latestForCalculation($attendanceScope, $statCalcId)) === 1,
    'The shared AJAX form submits exactly one revision and loads it from the scoped queue');
check($statutoryReconciliation->actions($entry, $reviewer, ['payroll_statutory_reconcile'], true) === ['withdrawn'],
    'Preparation alone cannot approve reconciliation');
$preApproval = $statutoryAmountController->index($company, $statDraftId, $statCalcId)->getBody();
check(str_contains($preApproval, 'Awaiting review') && ! str_contains($preApproval, 'INR 26803.69'),
    'Unapproved statutory amounts do not affect the draft balance');
check(str_contains(html_entity_decode($preApproval), '/statutory?status=pending')
    && ! str_contains($preApproval, '>Final payroll</a>'), 'Pending amounts link to their review queue before final payroll');

$switchCaseActor($reconReviewer);
$initWork($statutoryAmountController);
$decisionPage = $statutoryAmountController->employee($company, $statDraftId, $statCalcId, $subject)->getBody();
check(str_contains($decisionPage, 'id="statutory-approved" data-record-editor'), 'A separate reviewer can approve the submitted amounts');
$request->setGlobal('post', ['action' => 'approved', 'entry_id' => (string) $statEntryId, 'reason' => 'Synthetic reconciliation decision']);
$request->setHeader('X-HRM-Form', '1');
$statDecisionAjax = $formFilter->after($request, $statutoryAmountController->change($company, $statDraftId, $statCalcId, $subject));
$request->removeHeader('X-HRM-Form');
$statDecide($statEntryId, 'approved');
$approvedStatMarkup = $statutoryAmountController->index($company, $statDraftId, $statCalcId)->getBody();
check(str_contains($approvedStatMarkup, '>Final payroll</a>')
    && ! str_contains($approvedStatMarkup, 'Outstanding statutory checks for all employees'),
    'Final payroll becomes available when all statutory amounts are approved');
$approvedStat = $statutoryAmountModel->latest($attendanceScope, $statCalcId, $subject);
check(json_decode($statDecisionAjax->getBody(), true)['location'] === site_url("$statPath/$subject")
    && $statutoryTerms->totals($approvedStat, 2705107) === ['employee' => 24738, 'employer' => 22133, 'balance' => 2680369]
    && str_contains($approvedStatMarkup, 'INR 26803.69') && str_contains($approvedStatMarkup, 'INR 221.33')
    && $statutoryTerms->lines($approvedStat)['pf']['policyId'] === $pfReplacement,
    'Approval uses exact amounts and captured policy IDs and keeps employer contributions out of employee deductions');
$guardPayslip = $payslipModel->add($workEmployee, [
    'effective_month' => $statCalculation['month'], 'version' => 1, 'state' => 'pending', 'reference' => 'STATUTORY-GUARD',
    'ciphertext' => 'synthetic status fixture', 'preparer_id' => $reviewer, 'created_at' => '2002-10-11T00:00:00Z',
]);
$expectInputFailure(fn () => $statDecide($statEntryId, 'voided'), 'Approvals supporting a filed payslip cannot be voided');
$payslipModel->review($workEmployee, $guardPayslip, ['state' => 'rejected']);
$statDecide($statEntryId, 'voided');
$newStatEntry = $statSubmit(array_replace($statForm, ['previous_id' => (string) $statEntryId, 'request_key' => bin2hex(random_bytes(16)),
    'submission_state' => 'approved', 'approval_reason' => 'Synthetic reconciliation decision']));
check($statutoryAmountModel->latest($attendanceScope, $statCalcId, $subject)['state'] === 'approved', 'HR can approve reconciliation on submission');
$expectInputFailure(fn () => $statDecide($statEntryId, 'approved'), 'A decision on an earlier revision cannot change the new submission');
$statDecide($newStatEntry, 'approved', $reviewer);
$versions = $statutoryAmountModel->history($attendanceScope, $statCalcId, $subject);
check(count($versions) === 2 && $versions[1]['state'] === 'voided' && $versions[1]['decision_at'] !== null
    && $versions[1]['voided_at'] !== null && $versions[0]['state'] === 'approved',
    'Voiding preserves original approval history and enables an HR-approved replacement');
$switchCaseActor($taskManager);
$initWork($statutoryAmountController);
check($statutoryAmountController->employee($company, $statDraftId, $statCalcId, $subject)->getStatusCode() === 403,
    'Branch team access cannot read statutory reconciliation');
$switchCaseActor($reconReviewer);
$request->setMethod('GET');
$request->setGlobal('get', []);
echo "Passed statutory amount reconciliation, exact reviewed balances, scope, AJAX, revision history and payslip guard.\n";
require __DIR__ . '/payroll-final-run-smoke.php';
require __DIR__ . '/salary-deductions-run-smoke.php';
