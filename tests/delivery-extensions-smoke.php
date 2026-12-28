<?php

declare(strict_types=1);

$extensionOrgActor = (int) $orgAdmin->id;
$extensionReviewActor = (int) $reconReviewer->id;
$extensionPayActor = (int) $payrollReader->id;
$extensionMonth = $operationsNow->modify('first day of next month')->format('Y-m');
$extensionCaseModel = new App\Modules\Employees\Models\EmployeeOffboardingModel($db);
$exitService = new App\Modules\Payroll\Services\ExitSettlements($db);
$loanService = new App\Modules\Payroll\Services\SalaryLoans($db);
$loanForm = [
    'employee_id' => $workOwner, 'reference' => 'SYNTHETIC-LOAN', 'reason' => 'Reviewed synthetic loan terms.',
    'principal' => '900.00', 'recoverable' => '950.17', 'regular' => '300.00', 'disbursed_on' => $operationsToday,
    'starts_month' => $extensionMonth,
];
$loanId = $loanService->record($attendanceScope, $office, $extensionOrgActor, $loanForm);
$loan = (new App\Modules\Payroll\Models\SalaryLoanModel($db))->record($attendanceScope, $loanId);
$loanLines = (new App\Modules\Payroll\Models\LoanInstallmentModel($db))->forLoan($loan);
check($loanService->record($attendanceScope, $office, $extensionOrgActor, $loanForm) === $loanId
    && array_map('intval', array_column($loanLines, 'amount_minor')) === [30000, 30000, 30000, 5017],
    'A salary loan uses exact approved installments including a smaller residual and is safe to replay');
$installment = (int) $loanLines[0]['id'];
$recoveryId = $loanService->draft($attendanceScope, $loanId, $installment, $extensionOrgActor, $extensionMonth);
check($loanService->draft($attendanceScope, $loanId, $installment, $extensionOrgActor, $extensionMonth) === $recoveryId
    && $inputModel->record($attendanceScope, $recoveryId)['category'] === 'loan_recovery'
    && App\Modules\Payroll\Services\PayrollInputs::isDeduction('loan_recovery'),
    'An installment enters the existing payroll review path once with its deduction category');
$expectInputFailure(fn () => $inputService->change($attendanceScope, $extensionOrgActor, $recoveryId, [
    'action' => 'edit', 'revision' => 1, 'month' => $extensionMonth, 'category' => 'loan_recovery', 'amount' => '301.00',
    'input_reason' => 'Trying a different amount',
]), 'A linked loan installment cannot be increased by editing its payroll input');
$following = (new DateTimeImmutable("$extensionMonth-01"))->modify('+1 month')->format('Y-m');
check($loanService->draftMonth($attendanceScope, $office, $extensionOrgActor, $following) === 1
    && $loanService->draftMonth($attendanceScope, $office, $extensionOrgActor, $following) === 0,
    'The monthly loan operation drafts scheduled installments and skips those already linked to payroll');

$releaseClaim = $expenseWorkflow->create($workEmployee, $workActor, [
    'title' => 'Synthetic payroll expense', 'request_key' => bin2hex(random_bytes(16)),
]);
$releaseClaimRecord = static fn (?int $owner): array => $expenseModel->record($attendanceScope, $releaseClaim, $owner);
$expenseWorkflow->change($releaseClaimRecord($workOwner), $workActor, $workOwner, [], [
    'action' => 'add_item', 'revision' => 1, 'category' => 'travel', 'spent_on' => $operationsToday, 'description' => 'Synthetic train fare', 'amount' => '1.39',
]);
$expenseWorkflow->change($releaseClaimRecord($workOwner), $workActor, $workOwner, [], ['action' => 'submit', 'revision' => 2]);
$expenseWorkflow->change($releaseClaimRecord(null), $extensionReviewActor, null, ['expenses'], [
    'action' => 'approve', 'revision' => 3, 'reason' => 'Synthetic approved claim.',
]);
$expenseWorkflow->change($releaseClaimRecord(null), $extensionOrgActor, null, ['expenses', 'expense_settle', 'employees', 'payroll_inputs'], [
    'action' => 'payroll', 'revision' => 4, 'month' => $extensionMonth, 'reason' => 'Synthetic payroll handoff.',
]);
$expenseInput = $inputModel->record($attendanceScope, (int) $releaseClaimRecord(null)['payroll_input_id']);
check($expenseInput['category'] === 'reimbursement' && (int) $expenseInput['amount_minor'] === 139, 'Approved expense claims hand off their exact amount to payroll');

$overtime->change($office, $otModel->byDay($workEmployee, $operationsToday), null,
    ['employees', 'payroll_inputs', 'attendance'], $extensionOrgActor, [
        'action' => 'payroll', 'revision' => 2, 'month' => $extensionMonth, 'reason' => 'Approved hourly rate fixture.', 'rate' => '120.60',
    ]);
$otInput = $inputModel->record($attendanceScope, (int) $otModel->byDay($workEmployee, $operationsToday)['payroll_input_id']);
check($otInput['category'] === 'overtime' && (int) $otInput['amount_minor'] === 201, 'Overtime handoff preserves exact hourly-rate rounding and reviewed minutes');

$exitEmployee = (int) $otherWorkEmployee['id'];
$exitCase = $extensionCaseModel->createNotice($otherWorkEmployee, ['resigned_on' => $operationsToday, 'last_working_day' => $operationsToday]);
$pendingCase = $extensionCaseModel->latest($otherWorkEmployee);
$extensionCaseModel->revise($otherWorkEmployee, $pendingCase, ['state' => 'exited', 'clearance' => 7]);
$db->table('hr_employees')->where($attendanceScope + ['id' => $exitEmployee])->update(['active' => 0]);
$exitForm = [
    'version' => 0, 'basis_reference' => 'SYNTHETIC-EXIT-BASIS', 'reason' => 'Reconciled synthetic exit components.',
    'gratuity' => '210.55', 'loan' => '50.03', 'statutory' => '1.01',
    'calculation' => ['leave' => ['units' => '2.00', 'rate' => '52.52']],
];
$expectInputFailure(fn () => $exitService->submit($attendanceScope, $exitEmployee, $extensionOrgActor, $exitForm + ['leave' => '105.04']),
    'The same settlement component cannot use both a fixed amount and a calculated amount');
$exitService->submit($attendanceScope, $exitEmployee, $extensionOrgActor, $exitForm);
$exitService->submit($attendanceScope, $exitEmployee, $extensionOrgActor, $exitForm);
$exitRecords = new App\Modules\Payroll\Models\ExitSettlementModel($db);
$workpaper = $exitRecords->history($otherWorkEmployee, $exitCase)[0];
$exitAction = ['workpaper' => $workpaper['id'], 'action' => 'approved', 'reason' => 'Independently verified synthetic calculation.'];
$basis = json_decode($workpaper['calculation_evidence'], true, flags: JSON_THROW_ON_ERROR);
check((int) $workpaper['balance_minor'] === 26455 && count($exitRecords->history($otherWorkEmployee, $exitCase)) === 1
    && $basis['lines']['leave'] === ['units_hundredths' => 200, 'rate_minor' => 5252, 'amount_minor' => 10504],
    'Full and final settlement records exact calculation evidence, subtracts recoveries, and safely replays the submission');
$expectInputFailure(fn () => $exitService->change($attendanceScope, $exitEmployee, $extensionOrgActor,
    ['payroll_input_review'], $exitAction), 'The preparer cannot approve their own workpaper');
$exitService->change($attendanceScope, $exitEmployee, $extensionReviewActor, ['payroll_input_review'], array_replace($exitAction, [
    'action' => 'returned', 'reason' => 'Synthetic <return reason>.',
]));
$switchCaseActor($orgAdmin);
$initWork($exitSettlementPage = new App\Modules\Payroll\Controllers\ExitSettlementController());
$request->setGlobal('post', array_replace($exitForm, [
    'action' => 'submit', 'version' => '1', 'reason' => 'Synthetic revised submission.',
]));
$exitRequestMethod = $request->getMethod();
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
$resubmittedExit = $formFilter->after($request, $exitSettlementPage->save($company, $exitEmployee));
$request->removeHeader('X-HRM-Form')->setMethod($exitRequestMethod);
check($resubmittedExit?->getStatusCode() === 200
    && json_decode($resubmittedExit->getBody(), true)['location'] === site_url("organization/$company/payroll/exit-settlement/$exitEmployee"),
    'Resubmitting a returned settlement through shared AJAX opens the same employee workpaper');
$workpaper = $exitRecords->history($otherWorkEmployee, $exitCase)[0];
$exitAction['workpaper'] = $workpaper['id'];
$exitService->change($attendanceScope, $exitEmployee, $extensionReviewActor, ['payroll_input_review'], $exitAction);
$exitService->change($attendanceScope, $exitEmployee, $extensionPayActor, ['payroll_run_settle'], [
    'workpaper' => $workpaper['id'], 'action' => 'settled', 'reason' => 'External settlement confirmed.',
    'confirmed_amount' => '264.55', 'direction' => 'paid', 'payment_reference' => 'TEST-EXIT-01',
]);
check($extensionCaseModel->latest($otherWorkEmployee)['settlement'] === 'closed', 'An independently reconciled workpaper closes the associated offboarding case');
$exitHistoryMarkup = $exitSettlementPage->index($company, $exitEmployee)->getBody();
foreach ([$exitForm['reason'], 'Synthetic &lt;return reason&gt;.', 'Synthetic revised submission.', $exitAction['reason'], 'External settlement confirmed.'] as $expectedReason) {
    check(substr_count($exitHistoryMarkup, $expectedReason) === 2,
        'Every saved settlement reason is visible in List and Cards, including reasons from returned versions');
}
$switchCaseActor($checkoutHr);
$initWork($exitSettlementPage);
check($exitSettlementPage->index($company, $exitEmployee)->getStatusCode() === 403,
    'Branch-only HR cannot read company payroll settlement reasons');

$helpdesk = new App\Modules\Helpdesk\Services\Helpdesk($db);
$ticket = $helpdesk->create($workEmployee, $workActor, [
    'category' => 'policy', 'subject' => 'Synthetic policy question', 'message' => 'Where is the synthetic HR policy?',
    'request_key' => bin2hex(random_bytes(16)),
]);
$ticketModel = new App\Modules\Helpdesk\Models\SupportTicketModel($db);
$ticketRow = $ticketModel->visible($attendanceScope, null)->where('hr_support_tickets.id', $ticket)->get()->getRowArray();
check($ticketRow['subject'] !== 'Synthetic policy question' && $ticketModel->visible($attendanceScope, $exitEmployee)->countAllResults() === 0,
    'Helpdesk subjects are encrypted and requests are inaccessible to unrelated employees');
$helpdesk->respond($ticketRow, $extensionOrgActor, null, ['revision' => 1, 'status' => 'resolved', 'message' => 'See the test policy folder.']);
$deskPage = new App\Modules\Helpdesk\Controllers\HelpdeskController();
$switchCaseActor($orgAdmin);
$initWork($deskPage);
$request->setGlobal('get', ['q' => "HR-$ticket", 'category' => 'policy', 'branch' => (string) $workEmployee['branch_id'], 'status' => 'Resolved']);
$helpdeskRegister = html_entity_decode($deskPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
$helpdeskDetail = html_entity_decode($deskPage->teamDetail($company, $ticket)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($helpdeskRegister, 'helpdesk-request-card') && str_contains($helpdeskRegister, "q=HR-$ticket&status=Resolved&category=policy")
    && preg_match('~href="[^"]*status=Open[^"]*category=policy~', $helpdeskRegister) === 1 && str_contains($helpdeskDetail, 'data-sender="hr"')
    && str_contains($helpdeskDetail, 'data-sender="employee"') && str_contains($helpdeskDetail, "q=HR-$ticket&status=Resolved&category=policy"),
    'Helpdesk reference search, responsive cards, status shortcuts, and conversation links preserve the queue context');
$request->setGlobal('get', []);
$switchCaseActor($workAccount);
$initWork($deskPage);
check(str_contains($deskPage->detail($ticket)->getBody(), 'See the test policy folder.'), 'The requester can read authorized helpdesk replies');
$initWork($localeController = new App\Modules\Access\Controllers\WorkspaceLanguageController());
$previousMethod = $request->getMethod();
$request->setMethod('POST');
$request->setGlobal('post', ['locale' => 'hi', 'path' => 'my-attendance']);
$request->setHeader('X-HRM-Form', '1');
$languageReply = $formFilter->after($request, $localeController->save());
$request->removeHeader('X-HRM-Form');
$request->setMethod($previousMethod);
check($languageReply->getStatusCode() === 200
    && json_decode($languageReply->getBody(), true)['location'] === site_url('my-attendance'),
    'Saving a reference language tag through the shared form returns to the current page');
$initWork($workDashboard);
$attendanceMarkup = $workDashboard->index()->getBody();
check(str_contains($attendanceMarkup, 'data-reference-language="hi">Hindi')
    && str_contains($attendanceMarkup, '<html lang="en">')
    && str_contains($attendanceMarkup, 'My attendance'),
    'The attendance workspace shows the selected tag and uses English');
session()->remove('workspace_language');
$switchCaseActor($users->findById($adminId));
$platformProfile = new App\Modules\Platform\Services\TenantDelivery($db);
$tenant = (int) $attendanceScope['tenant_id'];
$platformProfile->save($tenant, ['plan_code' => 'SYNTHETIC', 'revision' => 0, 'billing_cycle' => 'monthly', 'seat_limit' => 10,
    'channels' => ['email'], 'reason' => 'Synthetic delivery preparation.']);
$delivery = (new App\Modules\Platform\Models\TenantDeliveryModel($db))->current($tenant);
check($delivery !== null && $delivery['channels'] === '["email"]', 'Platform delivery preferences are scoped to the selected tenant and versioned');
$switchCaseActor($orgAdmin);
echo "Passed salary loan schedules, expense and overtime payroll handoffs, independent exit settlement, helpdesk, language and tenant delivery preferences.\n";
