<?php

declare(strict_types=1);

$attendancePeriod = '2002-09';
$attendanceDrafts = new App\Modules\Payroll\Services\PayrollDraftRuns($db);
$reconciliation = new App\Modules\Payroll\Services\PayrollAttendanceReconciliation($db);
$sheetModel = new App\Modules\Payroll\Models\PayrollAttendanceSheetModel($db);
$lineModel = new App\Modules\Payroll\Models\PayrollAttendanceLineModel($db);
$eventModel = new App\Modules\Payroll\Models\PayrollAttendanceEventModel($db);
$reconMonth = App\Modules\Payroll\Services\PayrollPreparation::month($attendancePeriod, new DateTimeZone($draftCompany['timezone']));
$reconSources = $attendanceDrafts->preview($attendanceScope, $draftCompany, $reconMonth);
$reconDraftId = $attendanceDrafts->capture(
    $attendanceScope, $reviewer, $attendancePeriod, bin2hex(random_bytes(16)), $attendanceDrafts->hash($reconSources), 'Synthetic attendance draft',
);
$reconController = new App\Modules\Payroll\Controllers\PayrollAttendanceController();
$reconLineController = new App\Modules\Payroll\Controllers\PayrollAttendanceLineController();
$reconCandidate = 'employee:' . $subject;
$reconPath = "organization/$company/payroll/drafts/$reconDraftId/attendance";
$testNow = new DateTimeImmutable('2002-10-08T06:00:00Z');
$reconRole = $approvalInsert('hr_org_catalog', $attendanceScope + [
    'kind' => 'role', 'name' => 'Synthetic attendance payroll reviewer',
    'permissions' => '["employees","payroll_inputs","attendance","leave","payroll_attendance_review","payroll_statutory_review","payroll_statutory_amount_review","payroll_run_approve"]',
]);
$reconEmail = 'payroll-attendance-reviewer@example.test';
$reconInvite = $admin->invite($reviewer, $company, null, "custom_$reconRole", $reconEmail);
$admin->accept($reconInvite, null, bin2hex(random_bytes(16)));
$reconReviewer = $users->findByCredentials(['email' => $reconEmail]);
$reconActor = (int) $reconReviewer->id;
$scopeEmployee = $attendanceScope + ['employee_id' => $subject];
$reconTap = $approvalInsert('hr_attendance_sessions', $scopeEmployee + [
    'branch_id' => $workBranch, 'timezone' => 'Asia/Kolkata', 'work_date' => '2002-09-05',
    'in_utc' => '2002-09-05T03:30:00Z', 'out_utc' => '2002-09-05T12:30:00Z', 'in_key' => bin2hex(random_bytes(16)),
]);
$reviewEvidence = static fn (): array => $monthReview->report($attendanceScope, $workBranch, $reconMonth, $reviewer, true);
$db->table('hr_attendance_sessions')->where(['id' => $reconTap])->update(['out_utc' => null]);
$expectInputFailure(fn () => $reconciliation->workflow($attendanceScope, $reconDraftId, $reviewer, 'open', 0, 'Incomplete attendance', $testNow),
    'A missing checkout prevents payroll reconciliation');
$quick = new App\Modules\Payroll\Services\PayrollQuickStart($db);
$quickForm = $quick->form($attendanceScope, $draftCompany, $reconMonth)['fields'];
$quickRun = static fn (array $form): int => $quick->start($attendanceScope, $reviewer, $attendancePeriod,
    $form['request_key'], $form['source_hash'], 'Open synthetic payroll attendance review');
$expectInputFailure(fn () => $quickRun($quickForm), 'Quick preparation blocks unresolved attendance');
check((new App\Modules\Payroll\Models\PayrollDraftRunModel($db))->byRequest($attendanceScope, $reviewer, $quickForm['request_key']) === null,
    'Blocked preparation does not leave a partial draft');
$db->table('hr_attendance_sessions')->where(['id' => $reconTap])->update(['out_utc' => '2002-09-05T12:30:00Z']);
$quickForm = $quick->form($attendanceScope, $draftCompany, $reconMonth)['fields'];
$reconDraftId = $quickRun($quickForm);
check($quickRun($quickForm) === $reconDraftId, 'Preparing twice reuses the same draft and attendance review');
$reconPath = "organization/$company/payroll/drafts/$reconDraftId/attendance";
$reconciliation->workflow($attendanceScope, $reconDraftId, $reviewer, 'open', 0, 'Open synthetic payroll attendance review', $testNow);
$reconSheet = $sheetModel->forDraft($attendanceScope, $reconDraftId);
$autoBranch = json_decode($reconSheet['evidence_json'], true, flags: JSON_THROW_ON_ERROR)['branches'][$workBranch];
check($autoBranch['status'] === 'Ready for payroll' && $autoBranch['receiptId'] === null,
    'Quick preparation accepts a clean ended branch without inventing a manual review');
check((int) $reconSheet['cycle'] === 1 && count($eventModel->history($attendanceScope, (int) $reconSheet['id'])) === 1,
    'A replayed worksheet opening records one cycle');

$request->setGlobal('get', []);
$switchCaseActor($orgAdmin);
$initWork($reconController);
$sheetHtml = $reconController->index($company, $reconDraftId)->getBody();
check(str_contains($sheetHtml, 'id="remove-payroll-draft"') && str_contains($sheetHtml, 'Payable days review'),
    'Authorized reviewers can remove an open worksheet from its summary page');
$remover = new App\Modules\Payroll\Services\PayrollDraftRemoval($db);
$removeModel = new App\Modules\Payroll\Models\PayrollDraftRunModel($db);
$removeRecord = $removeModel->record($attendanceScope, $reconDraftId);
$removePermissions = App\Modules\Access\Services\AdminAccess::organizationAccess($reconActor, $draftCompany)['company'];
$removeToken = $remover->confirmation($attendanceScope, $removeRecord, $removePermissions)['token'];
$removeReason = 'Synthetic draft replacement';
$expectInputFailure(fn () => $remover->remove($attendanceScope, (int) $payrollReader->id, $reconDraftId, $removeToken, $removeReason),
    'A payroll reader cannot remove a draft');
$expectInputFailure(fn () => $remover->remove($attendanceScope, $reconActor, $reconDraftId, 'stale', $removeReason),
    'A stale worksheet cannot be removed');
$db->transBegin();
try {
    $initWork($draftController);
    $request->setMethod('POST');
    $request->setGlobal('post', ['token' => $removeToken, 'reason' => $removeReason]);
    $request->setHeader('X-HRM-Form', '1');
    foreach ([1, 2] as $attempt) {
        $removeReply = $formFilter->after($request, $draftController->remove($company, $reconDraftId));
        check(json_decode($removeReply->getBody(), true)['location'] === site_url("organization/$company/payroll/drafts") . '?month=' . $attendancePeriod,
            'Removal and exact replay return to the selected payroll month');
    }
    check($removeModel->record($attendanceScope, $reconDraftId) === null
        && $removeModel->latest($attendanceScope, $removeRecord['month_start']) === null
        && $db->table('hr_admin_audit')->where(['action' => 'payroll_draft.removed', 'subject_id' => $reconDraftId])->countAllResults() === 1,
        'Removal hides the draft and writes one audit event');
    $expectInputFailure(fn () => $reconciliation->draft($attendanceScope, $reconDraftId), 'Archived worksheets cannot be opened');
    $expectInputFailure(fn () => $attendanceDrafts->capture($attendanceScope, (int) $removeRecord['prepared_by'], $attendancePeriod,
        $removeRecord['request_key'], $removeRecord['source_hash'], $removeRecord['reason']), 'Old forms cannot resurrect removed drafts');
    $replacementId = $quickRun(array_replace($quickForm, ['request_key' => bin2hex(random_bytes(16))]));
    check((int) $removeModel->record($attendanceScope, $replacementId)['revision'] > (int) $removeRecord['revision'],
        'Recreating the same payroll inputs allocates a new revision');
} finally {
    $request->removeHeader('X-HRM-Form');
    $request->setMethod('GET');
    $db->transRollback();
}
$initWork($reconLineController);
check(str_contains($reconLineController->index($company, $reconDraftId, $reconCandidate)->getBody(), 'id="line-submit" data-record-editor'),
    'The payroll attendance calendar uses the shared centered record editor');
$incomplete = ['action' => 'submit', 'cycle' => '1', 'revision' => '0', 'mode' => 'include', 'reason' => 'Synthetic eligible calendar'];
$expectInputFailure(fn () => $reconciliation->changeLine($attendanceScope, $reconDraftId, $reconCandidate, $reviewer, $incomplete),
    'The calendar does not assume a classification for blank days');
$dayInputs = $incomplete + ['fill' => 'paid', 'days' => [1 => 'outside', 2 => 'leave_half', 3 => 'absence_full', 4 => 'split']];
$request->setMethod('POST');
$request->setGlobal('post', $dayInputs);
$request->setHeader('X-HRM-Form', '1');
$reconResponse = $formFilter->after($request, $reconLineController->change($company, $reconDraftId, $reconCandidate));
$request->removeHeader('X-HRM-Form');
check(json_decode($reconResponse->getBody(), true)['location'] === site_url($reconPath . '/people/' . rawurlencode($reconCandidate)),
    'Payroll attendance submission returns an ordinary shared AJAX redirect to the employee line');
$reconciliation->changeLine($attendanceScope, $reconDraftId, $reconCandidate, $reviewer, $dayInputs);
$latestLine = $lineModel->latest($attendanceScope, $reconSheet, $reconCandidate);
check((int) $latestLine['eligible_units'] === 58 && (int) $latestLine['leave_units'] === 2
    && (int) $latestLine['absence_units'] === 3 && (int) $latestLine['payable_units'] === 53
    && count($lineModel->history($attendanceScope, $reconSheet, $reconCandidate)) === 1,
    'Full and half days are counted exactly and an AJAX replay does not duplicate the classified line');
check($reconciliation->nextCandidate($attendanceScope, $reconDraftId, $reconActor, 'approve') === $reconCandidate
    && $reconciliation->nextCandidate($attendanceScope, $reconDraftId, $reviewer, 'approve') === null
    && $reconciliation->nextCandidate($attendanceScope, $reconDraftId, $reviewer, 'submit') !== $reconCandidate,
    'Next employee separates unprepared records from pending decisions and skips self-review');
$approval = ['action' => 'approve', 'cycle' => '1', 'revision' => '1', 'reason' => 'Verified synthetic day allocations'];
$expectInputFailure(fn () => $reconciliation->changeLine($attendanceScope, $reconDraftId, $reconCandidate, $reviewer, $approval),
    'The preparer cannot approve their own classification');
$expectInputFailure(fn () => $reconciliation->workflow($attendanceScope, $reconDraftId, $reconActor, 'lock', 1, 'Incomplete coverage', $testNow),
    'The month cannot be locked until the entire captured candidate list has been approved');

foreach ($reconSources['people'] as $candidate => $person) {
    if ($candidate !== $reconCandidate) {
        $reconciliation->changeLine($attendanceScope, $reconDraftId, $candidate, $reviewer, [
            'action' => 'submit', 'cycle' => '1', 'revision' => '0', 'mode' => 'exclude', 'reason' => 'Synthetic excluded reconciliation fixture',
        ]);
    }
    $reconciliation->changeLine($attendanceScope, $reconDraftId, $candidate, $reconActor, $approval);
}
$db->table('hr_attendance_sessions')->where($scopeEmployee + ['id' => $reconTap])->update(['out_utc' => '2002-09-05T12:35:00Z']);
$expectInputFailure(fn () => $reconciliation->workflow($attendanceScope, $reconDraftId, $reconActor, 'lock', 1, 'Stale attendance evidence', $testNow),
    'A changed payroll attendance source blocks locking the old review cycle');
$monthReview->save($attendanceScope, $workBranch, $attendancePeriod, $reviewer, 'reviewed', 0, $reviewEvidence()['hash'], 'Reviewed updated check-out', $testNow);
$reconciliation->workflow($attendanceScope, $reconDraftId, $reconActor, 'restart', 1, 'Review the updated attendance evidence', $testNow);
$reconSheet = $sheetModel->forDraft($attendanceScope, $reconDraftId);
check((int) $reconSheet['cycle'] === 2 && $lineModel->current($attendanceScope, $reconSheet) === []
    && count($lineModel->history($attendanceScope, $reconSheet, $reconCandidate)) === 2,
    'Restarting retires the earlier approvals while retaining their history');
foreach ($reconSources['people'] as $candidate => $person) {
    $recordInput = $candidate === $reconCandidate ? $dayInputs : [
        'action' => 'submit', 'revision' => '0', 'mode' => 'exclude', 'reason' => 'Synthetic excluded reconciliation fixture',
    ];
    $reconciliation->changeLine($attendanceScope, $reconDraftId, $candidate, $reviewer, ['cycle' => '2'] + $recordInput);
    $reconciliation->changeLine($attendanceScope, $reconDraftId, $candidate, $reconActor, ['cycle' => '2'] + $approval);
}
$reconciliation->workflow($attendanceScope, $reconDraftId, $reconActor, 'lock', 2, 'Lock reviewed payroll attendance', $testNow);
$sheet = $sheetModel->lockedForMonth($attendanceScope, $reconMonth->format('Y-m-d'));
$locked = $eventModel->lockedVersion($attendanceScope, (int) $sheet['id'], 3);
check($remover->confirmation($attendanceScope, $removeRecord, $removePermissions) === null, 'Locked drafts have no removal action');
$expectInputFailure(fn () => $remover->remove($attendanceScope, $reconActor, $reconDraftId, $removeToken, $removeReason),
    'A prior confirmation cannot remove a locked draft');
$payload = json_decode($locked['payload'], true, flags: JSON_THROW_ON_ERROR);
check((int) $payload['lines'][$reconCandidate]['payable_units'] === 53 && $payload['branches'][$workBranch]['receiptRevision'] === 1,
    'The final lock binds the approved payable days and the precise operational review receipt');
$switchCaseActor($reconReviewer);
$request->setGlobal('get', ['version' => '3']);
$initWork($reconController);
$request->setMethod('POST');
$request->setGlobal('post', [
    'action' => 'lock', 'version' => '2', 'reason' => 'Lock reviewed payroll attendance', 'next' => 'calculation',
]);
$request->setHeader('X-HRM-Form', '1');
$lockResponse = $formFilter->after($request, $reconController->change($company, $reconDraftId));
$request->removeHeader('X-HRM-Form');
check(json_decode($lockResponse->getBody(), true)['location'] === site_url("$draftPath/$reconDraftId/calculation"),
    'Lock and calculate opens the preview without repeating the lock');
$request->setMethod('GET');
$request->setGlobal('post', []);
check(str_contains($reconController->index($company, $reconDraftId)->getBody(), 'Lock version 3'),
    'The saved lock is available as a distinct read-only worksheet');
$initWork($draftController);
$lockedDraftMarkup = $draftController->detail($company, $reconDraftId)->getBody();
check($payrollHeadingAction($lockedDraftMarkup) === site_url("$draftPath/$reconDraftId/calculation"),
    'A captured draft with locked attendance leads directly to the payroll calculation');
require __DIR__ . '/payroll-draft-calculation-smoke.php';
$lastFixturePayslip = $payslipModel->latestForMonth($payrollSubject, $reconMonth->format('Y-m-d'));
$reconPayslip = $payslipModel->add($payrollSubject, [
    'effective_month' => $reconMonth->format('Y-m-d'), 'version' => (int) ($lastFixturePayslip['version'] ?? 0) + 1,
    'state' => 'pending', 'reference' => 'ATTENDANCE-GUARD',
    'ciphertext' => 'synthetic fixture for status only', 'preparer_id' => $reviewer, 'created_at' => '2002-10-11T00:00:00Z',
]);
$expectInputFailure(fn () => $reconciliation->workflow($attendanceScope, $reconDraftId, $reconActor, 'reopen', 3, 'Filed month guard', $testNow),
    'An already filed month cannot reopen payroll attendance');
$payslipModel->review($payrollSubject, $reconPayslip, ['state' => 'rejected']);
$reconciliation->workflow($attendanceScope, $reconDraftId, $reconActor, 'reopen', 3, 'Synthetic further reconciliation', $testNow);
check($sheetModel->lockedForMonth($attendanceScope, $reconMonth->format('Y-m-d')) === null
    && $eventModel->lockedVersion($attendanceScope, (int) $sheet['id'], 3)['payload'] === $locked['payload'],
    'Reopening releases the current lock and preserves the original locked evidence');
$switchCaseActor($taskManager);
$initWork($reconController);
check($reconController->index($company, $reconDraftId)->getStatusCode() === 403, 'Restricted branch users cannot open company payroll attendance');
$switchCaseActor($orgAdmin);
$request->setGlobal('get', []);
require __DIR__ . '/payroll-automatic-days.php';
echo "Passed payroll attendance reconciliation, half-day allocations, AJAX, separate approval, stale evidence, immutable locks and payslip protection.\n";
