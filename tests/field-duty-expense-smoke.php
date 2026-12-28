<?php

declare(strict_types=1);

$dutyModel = new App\Modules\Duties\Models\FieldDutyModel($db);
$dutyWorkflow = new App\Modules\Duties\Services\FieldDuties($db);
$dutyPage = new App\Modules\Duties\Controllers\FieldDutyController();
$expensePage = new App\Modules\Expenses\Controllers\ExpenseClaimsController();
$expenseWorkflow = new App\Modules\Expenses\Services\ExpenseClaims($db);
$expenseModel = new App\Modules\Expenses\Models\ExpenseClaimModel($db);
$workActor = (int) $workAccount->id;
$workOwner = (int) $workEmployee['id'];
$managerActor = (int) $taskManager->id;
$admin->saveOrganization($adminId, 'branch', null, [
    'company_id' => $company, 'name' => 'Synthetic duty destination', 'timezone' => 'Asia/Kolkata',
]);
$dutyBranch = (int) $db->table('hr_branches')->where($attendanceScope + ['name' => 'Synthetic duty destination'])->get()->getRow()->id;
$dutyDate = (new DateTimeImmutable('now', new DateTimeZone($workEmployee['timezone'])))->format('Y-m-d');
$form = [
    'kind' => 'outstation', 'title' => 'Synthetic field visit',
    'destination' => 'Synthetic remote office', 'starts_on' => $dutyDate, 'ends_on' => $dutyDate,
    'request_key' => bin2hex(random_bytes(16)), 'cost_center' => 'OPS-01',
];
$dutyId = $dutyWorkflow->submit($workEmployee, null, $workActor, $workOwner, $form);
check($dutyWorkflow->submit($workEmployee, null, $workActor, $workOwner, $form) === $dutyId
    && $dutyModel->record($attendanceScope, $dutyId, [$private]) === null
    && $dutyModel->record($attendanceScope, $dutyId, null, (int) $otherWorkEmployee['id']) === null,
    'Field duty creation is replay safe and does not expose records outside the branch or owner');

try {
    $dutyWorkflow->transition($workEmployee, null, $workActor, $workOwner, $dutyId, ['revision' => 1, 'action' => 'approve']);
    throw new RuntimeException('The requester approved their own duty.');
} catch (DomainException) {
}
$dutyWorkflow->transition($attendanceScope, null, (int) $orgAdmin->id, null, $dutyId, [
    'revision' => 1, 'action' => 'approve', 'work_branch_id' => $dutyBranch,
]);
check($dutyModel->record($attendanceScope, $dutyId, [$workBranch]) === null
    && isset($dutyModel->attendanceBranches($workEmployee, $dutyDate)[$dutyBranch]),
    'Cross-branch records require both branch grants and give the employee a dated Tap In option');

$switchCaseActor($orgAdmin);
$request->setGlobal('get', ['date' => $dutyDate, 'branch' => (string) $dutyBranch]);
$initWork($workPlanner);
check(str_contains($workPlanner->index($company)->getBody(), $form['title']), 'Planner shows an approved duty in the actual work branch');
$switchCaseActor($workAccount);
$request->setGlobal('get', []);
$initWork($dutyPage);
check(str_contains($dutyPage->detail($dutyId)->getBody(), 'Start travel'), 'The employee can open the duty and its centered progress form');
check(str_contains($dutyPage->index()->getBody(), 'href="' . esc(site_url("my-duties/$dutyId"), 'attr') . '"'),
    'Duty detail links resolve from the self-service directory');
$tapTime = new DateTimeImmutable();
$attendance->tapIn($workEmployee, bin2hex(random_bytes(16)), $tapTime, $dutyBranch);
$dutySession = (int) $attendance->open($workEmployee)['id'];
check($db->table('hr_field_duty_attendance')->where($attendanceScope + ['session_id' => $dutySession, 'duty_id' => $dutyId])->countAllResults() === 1,
    'Tap In links the authorized duty to the saved attendance session');
$attendance->tapOut($workEmployee, $dutySession, bin2hex(random_bytes(16)), 'Completed synthetic field duties.', $tapTime->modify('+1 minute'));
foreach ([2 => 'start', 3 => 'arrive', 4 => 'complete', 5 => 'return'] as $revision => $action) {
    $dutyWorkflow->transition($workEmployee, null, $workActor, $workOwner, $dutyId, compact('action', 'revision'));
}
check($dutyModel->record($attendanceScope, $dutyId, null, $workOwner)['status'] === 'returned'
    && ! isset($dutyModel->attendanceBranches($workEmployee, $dutyDate)[$dutyBranch]), 'Completed travel keeps its history and ends the temporary Tap In option');

$claimId = $expenseWorkflow->create($workEmployee, $workActor, [
    'title' => 'Synthetic duty expenses', 'duty_id' => $dutyId, 'request_key' => bin2hex(random_bytes(16)),
]);
$ownerClaim = static fn (): array => $expenseModel->record($attendanceScope, $claimId, $workOwner);
check($expenseModel->record($attendanceScope, $claimId, null) === null, 'An unsubmitted expense draft stays private to its owner');
$expenseWorkflow->change($ownerClaim(), $workActor, $workOwner, [], [
    'action' => 'add_item', 'revision' => 1, 'category' => 'travel', 'spent_on' => $dutyDate,
    'description' => 'Synthetic field travel fare', 'amount' => '12.37',
], $legacyPdf);
$line = (new App\Modules\Expenses\Models\ExpenseItemModel($db))->lines($ownerClaim())[0];
$stored = $db->table('hr_expense_items')->where('id', $line['id'])->get()->getRowArray();
check((int) $ownerClaim()['total_minor'] === 1237 && $stored['receipt'] !== $legacyPdf, 'Claims hold exact amounts and encrypted receipt bytes');
$initWork($expensePage);
$expenseDetailMarkup = $expensePage->detail($claimId)->getBody();
check($expensePage->receipt($claimId, (int) $line['id']) instanceof CodeIgniter\HTTP\DownloadResponse
    && str_contains($expenseDetailMarkup, 'multipart/form-data')
    && str_contains($expenseDetailMarkup, 'data-org-record-list="expense-claim-items" data-responsive-rows')
    && str_contains($expenseDetailMarkup, 'Download receipt'), 'Responsive expense items preserve private receipt delivery and the shared upload form');
check(str_contains($expensePage->index()->getBody(), 'href="' . esc(site_url("my-expenses/$claimId"), 'attr') . '"'),
    'Expense detail links resolve from the self-service directory');
$switchCaseActor($otherWorkAccount);
check($expensePage->receipt($claimId, (int) $line['id'])->getStatusCode() === 404, 'An employee cannot download another employee’s receipt');
$expenseWorkflow->change($ownerClaim(), $workActor, $workOwner, [], ['action' => 'submit', 'revision' => 2]);
$teamClaim = static fn (): array => $expenseModel->record($attendanceScope, $claimId, null);
$switchCaseActor($orgAdmin);
$initWork($expensePage);
$request->setGlobal('get', ['q' => "EXP-$claimId", 'status' => 'Awaiting review',
    'branch' => (string) $workEmployee['branch_id'], 'spent_from' => $dutyDate, 'spent_to' => $dutyDate]);
$claimRegister = html_entity_decode($expensePage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
$claimDetail = html_entity_decode($expensePage->teamDetail($company, $claimId)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($claimRegister, 'expense-claim-card') && str_contains($claimRegister, "q=EXP-$claimId")
    && str_contains($claimRegister, "spent_from=$dutyDate&spent_to=$dutyDate") && str_contains($claimDetail, 'Receipt attached')
    && str_contains($claimDetail, 'Choose a decision') && str_contains($claimDetail, 'Back to claims'),
    'Expense queue links retain the item date and branch filters, and review displays private receipt actions and an explicit decision');
$request->setGlobal('get', []);
$expenseWorkflow->change($teamClaim(), (int) $orgAdmin->id, null, ['expenses'], [
    'action' => 'approve', 'revision' => 3, 'reason' => 'Receipt checked.',
]);
$financePermissions = ['expenses', 'expense_settle'];
check($expenseWorkflow->actions($teamClaim(), (int) $orgAdmin->id, null, $financePermissions) === [],
    'A reviewer cannot record their own expense approval for payment');
$expenseWorkflow->change($teamClaim(), $managerActor, null, $financePermissions, [
    'action' => 'pay', 'revision' => 4, 'reason' => 'Synthetic transfer reconciled.',
    'paid_on' => $dutyDate, 'payment_reference' => 'TEST-FIELD-CLAIM-01',
]);
check($teamClaim()['status'] === 'paid' && $expenseWorkflow->actions($teamClaim(), $managerActor, null, $financePermissions) === [],
    'An external settlement closes the payment path and cannot be replayed into payroll');
$receiptService = new App\Modules\Expenses\Services\ExpenseReceipt();
$receiptPng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMB/ajcFsAAAAAASUVORK5CYII=', true);
$protectedPng = $receiptService->protect($receiptPng);
$openedPng = $receiptService->download($protectedPng);
check($protectedPng['receipt'] !== $receiptPng && $openedPng['name'] === 'expense-receipt.png' && $openedPng['contents'] === $receiptPng,
    'Receipt photos preserve verified bytes in the private encrypted download workflow');
$switchCaseActor($orgAdmin);
echo "Passed field duty approval and scope, dated attendance access, Planner, encrypted expenses, approvals and separate settlement.\n";
