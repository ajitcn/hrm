<?php

declare(strict_types=1);

// Reuse the synthetic company, payroll sources and attendance review from the earlier smoke tests.
$draftController = new App\Modules\Payroll\Controllers\PayrollDraftRunController();
$draftRuns = new App\Modules\Payroll\Services\PayrollDraftRuns($db);
$draftModels = new App\Modules\Payroll\Models\PayrollDraftRunModel($db);
$draftPeriod = '2001-05';
$draftPath = "organization/$company/payroll/drafts";
$draftCompany = (new App\Modules\Organizations\Models\OrganizationReadModel($db))->activeCompany($company, $tenant);
$draftMonth = App\Modules\Payroll\Services\PayrollPreparation::month($draftPeriod, new DateTimeZone($draftCompany['timezone']));
$getSources = static fn (): array => $draftRuns->preview($attendanceScope, $draftCompany, $draftMonth);
$priorHash = $draftRuns->hash($getSources());
$runKey = bin2hex(random_bytes(16));
$captureReason = 'Synthetic first reconciliation capture';

$approvedSource = $inputService->create($attendanceScope, $payrollAuthor, array_replace($inputForm, [
    'month' => $draftPeriod, 'reference' => 'DRAFT-FIXTURE-APPROVED', 'request_key' => bin2hex(random_bytes(16)), 'amount' => '700.75',
]));
$inputService->change($attendanceScope, $payrollAuthor, $approvedSource, ['action' => 'submit', 'revision' => '1']);
$inputService->change($attendanceScope, $reviewer, $approvedSource, ['action' => 'approve', 'revision' => '2', 'action_reason' => 'Synthetic verified input']);
$pendingSource = $inputService->create($attendanceScope, $payrollAuthor, array_replace($inputForm, [
    'month' => $draftPeriod, 'reference' => 'DRAFT-FIXTURE-PENDING', 'request_key' => bin2hex(random_bytes(16)),
    'amount' => '919.19', 'input_reason' => 'Private unresolved amount fixture',
]));
$inputService->change($attendanceScope, $payrollAuthor, $pendingSource, ['action' => 'submit', 'revision' => '1']);
$expectInputFailure(fn () => $draftRuns->capture($attendanceScope, $reviewer, $draftPeriod, $runKey, $priorHash, $captureReason),
    'A changed source must invalidate the payroll draft preview');

$sources = $getSources();
$employeeKey = 'employee:' . $subject;
$capturedPerson = $sources['people'][$employeeKey];
check($capturedPerson['salary']['id'] === $payrollSalary && $capturedPerson['salary']['amount'] === 3025250
    && $capturedPerson['salary']['profile']['components']['basic'] === 3025250
    && $capturedPerson['oneTime'][0]['amount'] === 70075 && $capturedPerson['oneTime'][0]['revision'] === 3
    && $capturedPerson['oneTime'][1]['amount'] === null && $capturedPerson['oneTime'][1]['state'] === 'pending'
    && (int) $sources['attendance'][$workBranch]['revision'] > 0 && $sources['attendance'][$workBranch]['receiptId'] !== null
    && ! str_contains(json_encode($sources, JSON_THROW_ON_ERROR), 'Private unresolved amount fixture'),
    'Drafts bind salary and approval versions exactly and keep unresolved amounts and private source notes out of approved evidence');

$switchCaseActor($payrollReader);
$initWork($draftController);
check($draftController->index($company)->getStatusCode() === 403, 'Payroll-only accounts cannot capture company attendance references');
$switchCaseActor($orgAdmin);
$request->setGlobal('get', ['month' => $draftPeriod, 'view' => 'one-time']);
$initWork($draftController);
$previewMarkup = $draftController->index($company)->getBody();
check(str_contains($previewMarkup, 'id="capture-payroll-draft" data-record-editor') && str_contains($previewMarkup, 'INR 700.75')
    && str_contains($previewMarkup, 'Awaiting review') && ! str_contains($previewMarkup, 'INR 919.19'),
    'The live UI uses the shared centered form and displays only approved monetary inputs in its evidence list');

$request->setGlobal('get', ['month' => $draftPeriod, 'view' => 'one-time', 'status' => 'approved']);
$approvedInputs = html_entity_decode($draftController->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($approvedInputs, 'INR 700.75') && ! str_contains($approvedInputs, '>Awaiting review</span>')
    && str_contains($approvedInputs, "payroll/drafts?month=$draftPeriod&view=one-time")
    && str_contains($approvedInputs, 'aria-label="Change payroll month"'), 'Draft status filters preserve the selected payroll month');
$request->setGlobal('get', ['month' => $draftPeriod, 'status' => 'checks']);
$draftChecks = $draftController->index($company)->getBody();
check(str_contains($draftChecks, 'draft-checks') && ! str_contains($draftChecks, '>Inputs recorded</span>'),
    'The draft checks shortcut displays only employees with flagged inputs');
$firstHash = $draftRuns->hash($sources);
$request->setMethod('POST');
$request->setGlobal('post', ['month' => $draftPeriod, 'request_key' => $runKey, 'source_hash' => $firstHash, 'reason' => $captureReason]);
$request->setHeader('X-HRM-Form', '1');
$reply = $formFilter->after($request, $draftController->capture($company));
$request->removeHeader('X-HRM-Form');
$first = $draftModels->latest($attendanceScope, $draftMonth->format('Y-m-d'));
$firstId = (int) $first['id'];
check(json_decode($reply->getBody(), true)['location'] === site_url("$draftPath/$firstId")
    && $draftRuns->capture($attendanceScope, $reviewer, $draftPeriod, $runKey, $firstHash, $captureReason) === $firstId
    && $draftRuns->capture($attendanceScope, $reviewer, $draftPeriod, bin2hex(random_bytes(16)), $firstHash, 'Unchanged sources') === $firstId
    && count($draftModels->history($attendanceScope, $draftMonth->format('Y-m-d'), 0)) === 1,
    'AJAX capture, exact replay and duplicate unchanged capture retain one version');

$inputService->change($attendanceScope, $reviewer, $approvedSource, [
    'action' => 'void', 'revision' => '3', 'action_reason' => 'Synthetic receipt withdrawn after draft capture',
]);
$latestReview = $receiptModel->latest($attendanceScope, $workBranch, $draftMonth->format('Y-m-d'));
$monthReview->save($attendanceScope, $workBranch, $draftPeriod, $reviewer, 'reopened', (int) $latestReview['revision'],
    '', 'Synthetic month-end reopened after draft capture', new DateTimeImmutable());
$updated = $getSources();
$nextId = $draftRuns->capture($attendanceScope, $reviewer, $draftPeriod, bin2hex(random_bytes(16)), $draftRuns->hash($updated), 'Capture after source change');
$oldRecord = $draftModels->record($attendanceScope, $firstId);
$newRecord = $draftModels->record($attendanceScope, $nextId);
$oldSnapshot = $draftRuns->read($oldRecord);
$newSnapshot = $draftRuns->read($newRecord);
check($nextId !== $firstId && (int) $newRecord['revision'] === 2
    && $oldSnapshot['people'][$employeeKey]['oneTime'][0]['amount'] === 70075
    && $oldSnapshot['attendance'][$workBranch]['state'] === 'reviewed'
    && $newSnapshot['people'][$employeeKey]['oneTime'][0]['id'] === $pendingSource
    && $newSnapshot['attendance'][$workBranch]['state'] === 'reopened',
    'A new version captures source changes without rewriting the old financial and attendance evidence');
$expectInputFailure(fn () => $draftRuns->read(['snapshot' => '{"format":1}'] + $oldRecord),
    'Captured payroll evidence must match its stored fingerprint');
$request->setGlobal('get', ['view' => 'changes']);
$initWork($draftController);
$comparison = $draftController->detail($company, $nextId)->getBody();
check(str_contains($comparison, 'Changes from prior draft') && str_contains($comparison, 'One-time inputs')
    && str_contains($comparison, 'Attendance review') && str_contains($comparison, 'Open prior draft'),
    'Saved versions compare employee inputs and attendance references with the prior draft');
$payrollHeadingAction = static function (string $markup): ?string {
    $document = new DOMDocument();
    $document->loadHTML($markup, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);
    $xpath = new DOMXPath($document);
    return $xpath->query('//div[@class="workspace-heading"]/div[@class="workspace-actions"]/a')->item(0)?->getAttribute('href');
};
$nextPayrollAction = $payrollHeadingAction($comparison);
check($nextPayrollAction === site_url("$draftPath/$nextId/attendance"),
    'A captured draft without a compatible lock leads with attendance reconciliation. Actual link: ' . ($nextPayrollAction ?? 'missing'));

$initWork($draftController);
check($draftController->detail($other, $firstId)->getStatusCode() === 403, 'Guessing a draft ID across company scopes does not expose payroll');
check($db->table('hr_admin_audit')->where($attendanceScope + ['action' => 'payroll_draft.captured'])->countAllResults() === 2
    && $db->table('hr_admin_audit')->where($attendanceScope + ['action' => 'payroll_draft.captured'])->like('after_json', '70075')->countAllResults() === 0,
    'Only successful captures are audited, and shared audit omits payroll amounts');
$request->setGlobal('get', []);
echo "Passed payroll draft snapshots, AJAX, exact source versions, replay, comparison, audit and organization scope.\n";
