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
    'in_key' => bin2hex(random_bytes(16)), 'out_utc' => '2001-05-12T12:30:00Z', 'open_slot' => null,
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

$db->table('hr_attendance_sessions')->where($fixture + ['id' => $sessionId])
    ->update(['out_utc' => '2001-05-12T12:30:00Z', 'open_slot' => null]);
$db->table('hr_attendance_breaks')->where($attendanceScope + ['id' => $breakId])
    ->update(['end_utc' => '2001-05-12T09:00:00Z', 'open_slot' => null]);
$db->table('hr_leave_requests')->where($attendanceScope + ['id' => $monthLeaveId])->update(['status' => 'rejected']);
$ready = $getReport();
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
check(str_contains($monthPage->index($company)->getBody(), 'Recheck required'), 'Changes to source records make a published review stale');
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
