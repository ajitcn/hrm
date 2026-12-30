<?php

declare(strict_types=1);

// Uses the synthetic branches and accounts created by the daily work and approval smoke tests.
$monthPage = new App\Modules\Attendance\Controllers\AttendanceMonthController();
$monthReview = new App\Modules\Attendance\Services\AttendanceMonthReview($db);
$receiptModel = new App\Modules\Attendance\Models\AttendanceMonthReviewModel($db);
$month = '2001-05';
$monthStart = App\Modules\Attendance\Services\AttendanceMonthReview::start($month, 'Asia/Kolkata');
$monthDate = $monthStart->format('Y-m-d');
$monthQuery = ['branch' => (string) $workBranch, 'month' => $month];
$fixture = $attendanceScope + ['branch_id' => $workBranch, 'employee_id' => $workEmployee['id']];
$sessionFields = [
    'work_date' => '2001-05-12', 'timezone' => 'Asia/Kolkata', 'in_utc' => '2001-05-12T03:30:00Z',
    'in_key' => bin2hex(random_bytes(16)), 'open_slot' => 1, 'work_report' => 'Private synthetic work evidence',
];
$sessionId = $approvalInsert('hr_attendance_sessions', $fixture + $sessionFields);
$approvalInsert('hr_attendance_sessions', $attendanceScope + ['branch_id' => $private, 'employee_id' => $otherWorkEmployee['id']] + [
    'in_key' => bin2hex(random_bytes(16)), 'in_utc' => '2001-05-12T13:30:00Z',
    'out_utc' => '2001-05-12T14:30:00Z', 'open_slot' => null,
] + $sessionFields);
$breakId = $approvalInsert('hr_attendance_breaks', $attendanceScope + [
    'employee_id' => $workEmployee['id'], 'session_id' => $sessionId, 'start_utc' => '2001-05-12T08:30:00Z',
    'start_key' => bin2hex(random_bytes(16)), 'open_slot' => 1,
]);

$monthLeaveId = $approvalInsert('hr_leave_requests', $fixture + [
    'start_date' => '2001-05-13', 'end_date' => '2001-06-01', 'status' => 'pending',
    'request_key' => bin2hex(random_bytes(16)), 'reason' => 'Private synthetic leave',
] + $leaveRow);
foreach (['2001-05-13', '2001-05-14', '2001-06-01'] as $workDate) {
    $approvalInsert('hr_leave_request_days', $attendanceScope + [
        'request_id' => $monthLeaveId, 'employee_id' => $workEmployee['id'], 'work_date' => $workDate, 'active_slot' => 1, 'units' => 2,
    ]);
}
$adminMonthActor = (int) $orgAdmin->id;
$getReport = static fn (): array => $monthReview->report($attendanceScope, $workBranch, $monthStart, $adminMonthActor, true);
$initial = $getReport();
$db->transBegin();
try {
    $firstId = (int) $workEmployee['id'];
    $secondId = (int) $otherWorkEmployee['id'];
    foreach ([$firstId => 'TEST-101', $secondId => 'TEST-1010'] as $personId => $number) {
        $db->table('hr_employees')->where($attendanceScope + ['id' => $personId])
            ->update(['name' => 'Same Name', 'branch_id' => $workBranch]);
        $db->table('hr_employee_numbers')->insert($attendanceScope + ['employee_id' => $personId, 'number' => $number]);
    }
    $completedId = $approvalInsert('hr_attendance_sessions', ['employee_id' => $secondId, 'in_key' => bin2hex(random_bytes(16)),
        'out_utc' => '2001-05-12T12:00:00Z', 'open_slot' => null] + $fixture + $sessionFields);
    $switchCaseActor($orgAdmin);
    $request->setGlobal('get', $monthQuery);
    $initWork($monthPage);
    $markup = html_entity_decode($monthPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $exact = ['branch' => $workBranch, 'date' => '2001-05-12', 'employee' => $firstId];
    check(str_contains($markup, 'attendance?' . http_build_query($exact)) && str_contains($markup, 'TEST-101')
        && ! str_contains($markup, 'attendance?branch=' . $workBranch . '&date=2001-05-12&q='),
        'Open source targets the exact employee, branch and day');
    $sourcePage = new App\Modules\Attendance\Controllers\AttendanceReviewController();
    $request->setGlobal('get', $exact);
    $initWork($sourcePage);
    $sourceHtml = html_entity_decode($sourcePage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    check(str_contains($sourceHtml, 'TEST-101') && ! str_contains($sourceHtml, 'TEST-1010')
        && str_contains($sourceHtml, 'employee=' . $firstId . '&status=open')
        && str_contains($sourceHtml, 'Show all employees'), 'Employee filter stays visible across status tabs');
    $request->setGlobal('get', ['employee' => $secondId] + $exact);
    $initWork($sourcePage);
    $completedHtml = html_entity_decode($sourcePage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    check(str_contains($completedHtml, 'Correct times') && str_contains($completedHtml, 'value="17:30"'),
        'Completed session shows correction with the local Tap Out');
    $editPage = new App\Modules\Attendance\Controllers\AttendanceResolutionController();
    $editInput = ['session' => (string) $completedId, 'employee' => (string) $secondId, 'in' => '09:00',
        'reason' => 'Synthetic session update', 'key' => bin2hex(random_bytes(16)), 'original_out' => '2001-05-12T12:00:00Z'] + $exact;
    foreach ([['out' => '17:30'], ['out' => '19:30'], ['out' => '18:00', 'original_out' => '']] as $invalidEdit) {
        $request->setGlobal('post', $invalidEdit + $editInput);
        $initWork($editPage);
        $editPage->submit($company);
        check(! $db->table('hr_attendance_corrections')->where('session_id', $completedId)->countAllResults(),
            'Unchanged or stale completed sessions cannot create a proposal');
    }
    $request->setGlobal('post', ['out' => '18:00'] + $editInput);
    $initWork($editPage);
    $editPage->submit($company);
    check($db->table('hr_attendance_corrections')->where(['session_id' => $completedId, 'status' => 'pending',
        'original_out_utc' => $editInput['original_out'], 'request_type' => 'other'])->countAllResults() === 1,
        'A change to a completed session uses independent review and retains the original checkout');
    $listing = new App\Modules\Attendance\Models\AttendanceReviewModel($db);
    $query = $exact + ['page' => 1, 'q' => '', 'status' => ''];
    $matches = $listing->listing($attendanceScope, $query, false, [$workBranch]);
    check(array_column($matches['sessions'], 'employee_number') === ['TEST-101']
        && array_column($listing->listing($attendanceScope, $query, true, [$workBranch]), 'employee_number') === ['TEST-101']
        && $listing->listing($attendanceScope, $query, true, [$private]) === []
        && $listing->listing($attendanceScope, ['employee' => 'invalid'] + $query, true, [$workBranch]) === [],
        'Identical names and overlapping employee numbers stay isolated in results and exports');
    $hrToken = $admin->invite($adminMonthActor, $company, $workBranch, 'hr', 'direct-times@example.test');
    $admin->accept($hrToken, null, bin2hex(random_bytes(16)));
    $directHr = $users->findByCredentials(['email' => 'direct-times@example.test']);
    $directActor = (int) $directHr->id;
    $switchCaseActor($directHr);
    $request->setGlobal('get', $exact);
    $initWork($sourcePage);
    check(str_contains($sourcePage->index($company)->getBody(), 'Save correction'), 'Branch HR sees the direct save action');
    $request->setGlobal('post', ['session' => (string) $sessionId, 'in' => '09:00', 'out' => '18:00',
        'reason' => 'Verified direct checkout', 'key' => bin2hex(random_bytes(16))] + $exact);
    $initWork($editPage);
    $editPage->submit($company);
    $editPage->submit($company);
    check($db->table('hr_attendance_corrections')->where(['session_id' => $sessionId, 'status' => 'approved',
        'reviewer_id' => $directActor, 'staff_submitted_by' => $directActor])->countAllResults() === 1
        && ! in_array('missing_checkout', array_column($getReport()['issues'], 'issue'), true),
        'HR checkout applies immediately, clears the month exception and replays once');
    // Simulate a pending proposal created by this HR account before direct save was introduced.
    $db->table('hr_attendance_corrections')->where('session_id', $completedId)->update(['staff_submitted_by' => $directActor]);
    $legacyId = (int) $db->table('hr_attendance_corrections')->where('session_id', $completedId)->get()->getRow()->id;
    $legacyPage = new App\Modules\Attendance\Controllers\CorrectionReviewController();
    $request->setGlobal('get', ['request' => $legacyId]);
    $initWork($legacyPage);
    check(str_contains($legacyPage->index($company)->getBody(), 'Approve correction'), 'HR can act on their existing submission');
    $request->setGlobal('post', ['request_id' => $legacyId, 'decision' => 'approved', 'reason' => 'Verified existing submission']);
    $initWork($legacyPage);
    $legacyPage->decide($company);
    check($db->table('hr_attendance_corrections')->where(['id' => $legacyId, 'reviewer_id' => $directActor,
        'status' => 'approved'])->countAllResults() === 1, 'HR can finish a previously pending staff correction');
    $switchCaseActor($orgAdmin);
} finally {
    $db->transRollback();
}
check($initial['totals']['issues'] === 3 && array_column($initial['issues'], 'issue') === ['open_break', 'missing_checkout', 'pending_leave']
    && ! str_contains(json_encode($initial, JSON_THROW_ON_ERROR), 'Private synthetic'), 'Monthly exceptions are scoped, deduplicated and exclude private work and leave reasons');

$switchCaseActor($taskManager);
$request->setGlobal('get', $monthQuery);
$initWork($monthPage);
$branchMarkup = $monthPage->index($company)->getBody();
check(str_contains($branchMarkup, 'Attendance exceptions') && str_contains($branchMarkup, 'Missing Tap Out')
    && str_contains($branchMarkup, 'Open break') && str_contains($branchMarkup, 'Leave approval pending')
    && ! str_contains($branchMarkup, 'month-review-reviewed') && ! str_contains($branchMarkup, 'Task fixture two'),
    'Branch managers can inspect their month and exceptions through the standard record collection');
$request->setGlobal('get', ['branch' => (string) $allowed] + $monthQuery);
$initWork($monthPage);
check($monthPage->index($company)->getStatusCode() === 403, 'An unauthorized branch cannot be selected by URL');
$request->setGlobal('post', $monthQuery + ['action' => 'reviewed', 'revision' => '0', 'source_hash' => $initial['hash'], 'reason' => 'Synthetic denied review']);
$initWork($monthPage);
check($monthPage->save($company)->getStatusCode() === 403, 'Branch attendance viewing does not grant month-end review permission');

$switchCaseActor($orgAdmin);
$monthInput = $monthQuery + ['action' => 'reviewed', 'revision' => '0', 'source_hash' => $initial['hash'], 'reason' => 'Reconciled synthetic attendance'];
$request->setGlobal('post', $monthInput);
$initWork($monthPage);
$monthPage->save($company);
check($receiptModel->latest($attendanceScope, $workBranch, $monthDate) === null, 'Open items prevent a review receipt even on direct POST');

$request->setGlobal('get', $monthQuery);
$initWork($monthPage);
$resolveHtml = $monthPage->index($company)->getBody();
check(str_contains($resolveHtml, 'Resolve Tap Out') && str_contains(html_entity_decode($resolveHtml), 'value="09:00"'),
    'The exception editor starts with the recorded local Tap In');
$sessionPage = new App\Modules\Attendance\Controllers\AttendanceReviewController();
$request->setGlobal('get', ['branch' => (string) $workBranch, 'date' => '2001-05-12']);
$initWork($sessionPage);
check(str_contains($sessionPage->index($company)->getBody(), 'resolve-time-' . $sessionId),
    'The source session also offers the exact correction form');
$request->setGlobal('get', $monthQuery);
$resolution = new App\Modules\Attendance\Controllers\AttendanceResolutionController();
$proposal = $monthQuery + [
    'date' => '2001-05-12', 'employee' => (string) $workEmployee['id'], 'session' => (string) $sessionId,
    'in' => '09:00', 'out' => '18:00', 'reason' => 'Verified synthetic time', 'key' => bin2hex(random_bytes(16)), 'origin' => 'month',
];
foreach (['branch' => (string) $private, 'out' => '07:00', 'employee' => (string) $otherWorkEmployee['id']] as $field => $invalid) {
    $request->setGlobal('post', [$field => $invalid] + $proposal);
    $initWork($resolution);
    $resolution->submit($company);
    check($getReport()['totals']['issues'] === 3, 'Invalid attendance proposal rejected for ' . $field);
}
$request->setGlobal('post', $proposal);
$initWork($resolution);
$resolution->submit($company);
$resolution->submit($company);
$pendingTime = $db->table('hr_attendance_corrections')->where($fixture + ['session_id' => $sessionId])->get()->getResultArray();
check(count($pendingTime) === 1 && (int) $pendingTime[0]['staff_submitted_by'] === $adminMonthActor
    && strtotime($pendingTime[0]['out_utc']) === strtotime('2001-05-12T12:30:00Z'), 'Staff submission captures the correct session once');
$initWork($monthPage);
$pendingHtml = $monthPage->index($company)->getBody();
check(str_contains($pendingHtml, 'View correction') && ! str_contains($pendingHtml, 'Resolve Tap Out'),
    'A pending correction replaces the time editor');
$decisionPage = new App\Modules\Attendance\Controllers\CorrectionReviewController();
$request->setGlobal('post', ['request_id' => (string) $pendingTime[0]['id'], 'decision' => 'approved', 'reason' => 'Verified synthetic evidence']);
$initWork($decisionPage);
$decisionPage->decide($company);
check($getReport()['totals']['issues'] === 4, 'Proposer cannot approve the submitted times');
$switchCaseActor($taskManager);
$initWork($decisionPage);
$decisionPage->decide($company);
check($getReport()['totals']['issues'] === 1, 'Independent approval resolves the open break and missing checkout');
check($db->table('hr_attendance_sessions')->where($fixture + ['id' => $sessionId, 'open_slot' => null, 'out_utc' => null])
    ->countAllResults() === 1, 'The original missing punch remains available for audit after approval');
$switchCaseActor($orgAdmin);
$request->setGlobal('post', $monthInput);
$initWork($monthPage);
$db->table('hr_attendance_breaks')->where($attendanceScope + ['id' => $breakId])
    ->update(['end_utc' => '2001-05-12T09:00:00Z', 'open_slot' => null]);
$db->table('hr_leave_requests')->where($attendanceScope + ['id' => $monthLeaveId])->update(['status' => 'rejected']);
$ready = $getReport();
$localCutoff = new DateTimeImmutable('2001-05-31T18:30:00Z');
check($monthReview::payrollState($ready, null, $monthStart, $localCutoff->modify('-1 second')) === 'Month open'
    && $monthReview::payrollState($ready, null, $monthStart, $localCutoff) === 'Ready for payroll'
    && $monthReview::payrollState($ready, null, $monthReview::start($month, 'UTC'), $localCutoff) === 'Month open'
    && $monthReview::payrollState($initial, null, $monthStart, $localCutoff) === 'Unresolved exceptions'
    && $monthReview::payrollState($ready, ['state' => 'reopened'], $monthStart, $localCutoff) === 'Reopened',
    'Automatic branch readiness follows local midnight, unresolved exceptions and deliberate reopening');
check($ready['totals'] === ['recordedDays' => 1, 'intervals' => 1, 'leave' => 0, 'issues' => 0],
    'Monthly totals include recorded days and completed intervals from the selected branch');
check($monthReview->reviewBlock($ready, $monthStart, new DateTimeImmutable('2001-05-31T18:29:59Z')) !== null
    && $monthReview->reviewBlock($ready, $monthStart, new DateTimeImmutable('2001-05-31T18:30:00Z')) === null,
    'Review eligibility changes at the first instant of the next month in the selected branch time zone');
$monthPage->save($company);
check($receiptModel->latest($attendanceScope, $workBranch, $monthDate) === null, 'A stale preview cannot be marked reviewed');
$ownReport = $monthReview->report($attendanceScope, $workBranch, $monthStart, (int) $workAccount->id, true);
check(str_contains($monthReview->reviewBlock($ownReport, $monthStart, new DateTimeImmutable()) ?? '', 'Another reviewer'),
    'The selected month cannot be reviewed by an employee whose own evidence is included');

$request->setGlobal('get', $monthQuery + ['view' => 'employees']);
$initWork($monthPage);
$readyMarkup = $monthPage->index($company)->getBody();
check(str_contains($readyMarkup, 'id="month-review-reviewed" data-record-editor') && str_contains($readyMarkup, 'Employee totals')
    && str_contains(html_entity_decode($readyMarkup, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        '/attendance/verification?' . http_build_query($monthQuery)),
    'Ready months expose the centered review form and employee totals');
$db->transBegin();
try {
    $branchReviewToken = $admin->invite($adminMonthActor, $company, $workBranch, 'hr', 'branch-month-review@example.test');
    $admin->accept($branchReviewToken, null, bin2hex(random_bytes(16)));
    $branchReviewer = $users->findByCredentials(['email' => 'branch-month-review@example.test']);
    $switchCaseActor($branchReviewer);
    $initWork($monthPage);
    $request->setGlobal('post', array_replace($monthInput, ['branch' => (string) $allowed, 'source_hash' => $ready['hash']]));
    check($monthPage->save($company)->getStatusCode() === 403, 'Branch HR cannot record another branch review');
    $request->setGlobal('post', array_replace($monthInput, ['source_hash' => $ready['hash']]));
    $initWork($monthPage);
    $monthPage->save($company);
    check((int) $receiptModel->latest($attendanceScope, $workBranch, $monthDate)['actor_id'] === (int) $branchReviewer->id,
        'Authorized branch HR can save the review offered by the month-end page');
} finally {
    $switchCaseActor($orgAdmin);
    $db->transRollback();
    $initWork($monthPage);
}
$request->setGlobal('post', array_replace($monthInput, ['source_hash' => $ready['hash']]));
$request->setHeader('X-HRM-Form', '1');
$reply = $formFilter->after($request, $monthPage->save($company));
$request->removeHeader('X-HRM-Form');
$monthPage->save($company);
$receipt = $receiptModel->latest($attendanceScope, $workBranch, $monthDate);
check((int) $receipt['revision'] === 1 && $receipt['state'] === 'reviewed'
    && str_contains(json_decode($reply->getBody(), true)['location'], 'attendance/month-end')
    && count($receiptModel->history($attendanceScope, $workBranch, $monthDate, 1)) === 1,
    'The shared AJAX form records one audit-backed review revision on replay');

$db->table('hr_attendance_breaks')->where($attendanceScope + ['id' => $breakId])->update(['end_utc' => '2001-05-12T09:15:00Z']);
$request->setGlobal('get', $monthQuery);
$initWork($monthPage);
check(str_contains($monthPage->index($company)->getBody(), 'changed since the last manual review'), 'Changes to source records make a published review stale');
$request->setGlobal('post', array_replace($monthInput, ['action' => 'reopened', 'revision' => '1', 'reason' => 'Recheck the corrected break']));
$monthPage->save($company);
$request->setGlobal('get', $monthQuery + ['view' => 'history']);
$initWork($monthPage);
$historyMarkup = $monthPage->index($company)->getBody();
check(str_contains($historyMarkup, 'Recheck the corrected break') && str_contains($historyMarkup, 'Reconciled synthetic attendance')
    && count($receiptModel->history($attendanceScope, $workBranch, $monthDate, 1)) === 2
    && $db->table('hr_admin_audit')->where($attendanceScope + ['branch_id' => $workBranch])
        ->whereIn('action', ['attendance_month.reviewed', 'attendance_month.reopened'])->countAllResults() === 2,
    'Reopening appends a reason, retains the prior snapshot, and records its own audit event');

$correctedSession = $approvalInsert('hr_attendance_sessions', $fixture + [
    'work_date' => '2001-05-31', 'in_utc' => '2001-05-31T17:30:00Z', 'in_key' => bin2hex(random_bytes(16)),
] + $sessionFields);
$approvalInsert('hr_attendance_corrections', $fixture + [
    'work_date' => '2001-05-31', 'in_utc' => '2001-05-31T17:30:00Z', 'out_utc' => '2001-05-31T23:30:00Z',
    'session_id' => $correctedSession, 'status' => 'approved', 'approved_slot' => 1, 'pending_slot' => null,
    'request_key' => bin2hex(random_bytes(16)),
] + $correctionRow);
$correctedReport = $getReport();
check($correctedReport['totals'] === ['recordedDays' => 2, 'intervals' => 2, 'leave' => 0, 'issues' => 0],
    'An approved overnight correction supplies the effective interval within its saved work month');
$request->setGlobal('get', []);
echo "Passed attendance month-end scope, exceptions, shared AJAX, stale prevention, and review history.\n";
