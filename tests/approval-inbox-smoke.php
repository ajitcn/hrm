<?php

declare(strict_types=1);

// The main smoke suite supplies an isolated database and synthetic accounts.
$approvalPage = new App\Modules\Approvals\Controllers\ApprovalInboxController();
$myRequests = new App\Modules\Approvals\Controllers\MyRequestsController();
$submissionStamp = '2026-12-13T18:35:00Z';
$privacyFixture = 'Synthetic private inbox details';
$approvalInsert = static function (string $table, array $fields) use ($db): int {
    $db->table($table)->insert($fields);
    return (int) $db->insertID();
};
$workRequester = (int) $workAccount->id;
$approvalScope = $attendanceScope + ['employee_id' => $workEmployee['id']];
$profileFields = [
    'actor_id' => $workRequester, 'created_at' => $submissionStamp, 'status' => 'pending',
    'changes' => json_encode(['personal_phone' => $privacyFixture], JSON_THROW_ON_ERROR), 'previous_values' => '{}',
];
$profileId = $approvalInsert('hr_employee_profile_requests', $approvalScope + $profileFields);
$locationFields = [
    'branch_id' => $workBranch, 'request_key' => bin2hex(random_bytes(16)), 'label' => $privacyFixture,
    'centre_ciphertext' => $privacyFixture, 'status' => 'pending', 'submitted_at' => $submissionStamp,
];
$locationId = $approvalInsert('hr_attendance_location_requests', $approvalScope + $locationFields);
$leaveRow = $db->table('hr_leave_requests')->where($attendanceScope)->get(1)->getRowArray();
unset($leaveRow['id']);
$leaveId = $approvalInsert('hr_leave_requests', $approvalScope + [
    'branch_id' => $workBranch, 'created_at' => $submissionStamp, 'status' => 'pending', 'reason' => $privacyFixture,
    'request_key' => bin2hex(random_bytes(16)), 'route_primary' => (int) $taskManager->id, 'route_secondary' => (int) $orgAdmin->id,
    'route_stage' => 0, 'first_reviewed_at' => null, 'cancel_requested_at' => null,
] + $leaveRow);
$correctionRow = $db->table('hr_attendance_corrections')->where($attendanceScope)->get(1)->getRowArray();
unset($correctionRow['id']);
$correctionIdForInbox = $approvalInsert('hr_attendance_corrections', $approvalScope + [
    'branch_id' => $workBranch, 'created_at' => $submissionStamp, 'status' => 'pending', 'reason' => $privacyFixture,
    'request_key' => bin2hex(random_bytes(16)), 'pending_slot' => 1, 'approved_slot' => null, 'session_id' => null,
] + $correctionRow);

$pendingTaskInput = array_replace($taskInput, ['title' => 'Approval fixture task', 'request_key' => bin2hex(random_bytes(16))]);
$pendingTaskId = $workWorkflow->assign($attendanceScope, [$workBranch], (int) $taskManager->id, $pendingTaskInput);
$workWorkflow->progress($workEmployee, $workRequester, $pendingTaskId, ['revision' => '1', 'status' => 'completed', 'note' => $privacyFixture]);
$workWorkflow->progress($otherWorkEmployee, (int) $otherWorkAccount->id, $foreignTask, [
    'revision' => '2', 'status' => 'completed', 'note' => 'Private branch completion',
]);

$switchCaseActor($taskManager);
$initWork($approvalPage);
$managerInbox = html_entity_decode($approvalPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($managerInbox, 'Pending my review') && str_contains($managerInbox, "?request=$leaveId#review-leave-$leaveId")
    && str_contains($managerInbox, "?request=$correctionIdForInbox#review-correction-$correctionIdForInbox")
    && str_contains($managerInbox, "/tasks/$pendingTaskId#review-task")
    && ! str_contains($managerInbox, "/tasks/$foreignTask#review-task")
    && ! str_contains($managerInbox, "#review-location-$locationId")
    && ! str_contains($managerInbox, "#profile-request-$profileId")
    && ! str_contains($managerInbox, $privacyFixture), 'Manager inbox shares existing leave, correction and task scopes without leaking private details');
check($approvalPage->index($other)->getStatusCode() === 403, 'Inbox access is scoped to the current organization');
$request->setGlobal('get', ['type' => 'correction', 'q' => 'Task fixture branch', 'from' => '2026-12-14', 'to' => '2026-12-14']);
$filteredApprovals = html_entity_decode($approvalPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($filteredApprovals, "#review-correction-$correctionIdForInbox")
    && ! str_contains($filteredApprovals, "#review-leave-$leaveId")
    && str_contains($filteredApprovals, '<details class="filter-panel">'), 'Closed filters preserve branch search, request type and inclusive local dates');
check(str_contains($filteredApprovals, 'aria-label="Pending requests by type"')
    && str_contains($filteredApprovals, 'q=Task+fixture+branch&from=2026-12-14&to=2026-12-14&type=leave')
    && str_contains($filteredApprovals, 'data-org-record-list="approvals" data-responsive-rows')
    && str_contains($filteredApprovals, 'data-status-tone="warning"'),
    'Approvals shows scoped queue shortcuts, keeps other filters when switching type, and supports narrow layouts');

$request->setGlobal('get', ['request' => (string) $correctionIdForInbox, 'page' => '100']);
$approvalCorrection = new App\Modules\Attendance\Controllers\CorrectionReviewController();
$initWork($approvalCorrection);
$focusedCorrection = html_entity_decode($approvalCorrection->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
$correctionEditor = 'review-correction-' . $correctionIdForInbox;
check(str_contains($focusedCorrection, 'id="' . $correctionEditor . '" data-record-editor')
    && str_contains($focusedCorrection, 'href="#' . $correctionEditor . '" data-editor-trigger')
    && str_contains($focusedCorrection, 'name="focused" value="1"')
    && str_contains($focusedCorrection, 'name="request_id" value="' . $correctionIdForInbox . '"'),
    'A correction deep link targets its existing shared AJAX form independently of queue pagination');
$request->setGlobal('get', ['request' => (string) $leaveId]);
$approvalLeave = new App\Modules\Leave\Controllers\LeaveInboxController();
$initWork($approvalLeave);
$focusedLeave = html_entity_decode($approvalLeave->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($focusedLeave, 'id="review-leave-' . $leaveId . '" data-record-editor')
    && str_contains($focusedLeave, 'href="#review-leave-' . $leaveId . '" data-editor-trigger')
    && str_contains($focusedLeave, 'name="leave_id" value="' . $leaveId . '"'),
    'A leave deep link targets the centered review form');
$leaveQueueFilters = ['q' => $workEmployee['name'], 'branch' => (string) $workBranch];
$request->setGlobal('get', $leaveQueueFilters);
$filteredLeave = html_entity_decode($approvalLeave->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($filteredLeave, 'data-org-record-list="leave-approvals"')
    && str_contains($filteredLeave, 'name="branch" value="' . $workBranch . '"')
    && str_contains($filteredLeave, '?view=reviewed&' . http_build_query($leaveQueueFilters)),
    'Leave branch and employee filters carry over to the review form and Reviewed tab');
$request->setGlobal('get', []);

$switchCaseActor($orgAdmin);
$initWork($approvalPage);
$adminInbox = html_entity_decode($approvalPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($adminInbox, "#review-location-$locationId") && str_contains($adminInbox, "#profile-request-$profileId")
    && ! str_contains($adminInbox, "?request=$leaveId#review-leave-$leaveId") && ! str_contains($adminInbox, $privacyFixture),
    'Organization administrators see eligible HR requests while routed leave remains with its assigned reviewer');

$locationGrant = $admin->invite((int) $orgAdmin->id, $company, $private, 'hr', 'work-manager@example.test');
$admin->accept($locationGrant, $taskManager, '');
$otherLocationId = $approvalInsert('hr_attendance_location_requests', $attendanceScope + [
    'employee_id' => $otherWorkEmployee['id'], 'branch_id' => $private,
] + $locationFields);
$switchCaseActor($taskManager);
$initWork($approvalPage);
$request->setGlobal('get', ['type' => 'location']);
$locationInbox = html_entity_decode($approvalPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($locationInbox, "#review-location-$otherLocationId") && ! str_contains($locationInbox, "#review-location-$locationId"),
    'A branch manager grant does not expand a separate HR grant for location reviews');
$request->setGlobal('get', []);

$switchCaseActor($workAccount);
$initWork($myRequests);
$employeeInbox = html_entity_decode($myRequests->index()->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($employeeInbox, "my-attendance/locations?request=$locationId#location-request-$locationId")
    && str_contains($employeeInbox, "my-profile#profile-request-$profileId")
    && str_contains($employeeInbox, "my-tasks/$pendingTaskId")
    && str_contains($employeeInbox, 'Reviewed') && ! str_contains($employeeInbox, 'Private branch task')
    && ! str_contains($employeeInbox, $privacyFixture), 'Employees see only their request statuses, including reviewed task completions');
check(str_contains($employeeInbox, 'aria-label="Filter requests by status"')
    && str_contains($employeeInbox, 'data-org-record-list="my-requests" data-responsive-rows')
    && str_contains($employeeInbox, 'class="my-request-card"') && str_contains($employeeInbox, '<details class="filter-panel">'),
    'My Requests shows responsive List and Cards, status shortcuts and collapsed filters');
check($approvalPage->index($company)->getStatusCode() === 403, 'Employee access cannot open the manager inbox');
$ownReviewGrant = $admin->invite((int) $orgAdmin->id, $company, $workBranch, 'branch_manager', 'work-fixture-one@example.test');
$admin->accept($ownReviewGrant, $workAccount, '');
$initWork($approvalPage);
$selfReviewInbox = html_entity_decode($approvalPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($selfReviewInbox, 'Pending my review') && ! str_contains($selfReviewInbox, "#review-correction-$correctionIdForInbox")
    && ! str_contains($selfReviewInbox, "/tasks/$pendingTaskId#review-task"), 'A branch manager grant does not permit self-review');

$selfReviewService = new App\Modules\Attendance\Services\AttendanceCorrections($db);
$selfReviewModel = new App\Modules\Attendance\Models\AttendanceCorrectionModel($db);
$selfCorrectionIds = [];
foreach (['approved' => '2025-02-05', 'rejected' => '2025-02-06'] as $decision => $date) {
    $key = bin2hex(random_bytes(16));
    $selfReviewService->request($workEmployee, null, $date, $date . 'T09:00', $date . 'T17:00',
        'Synthetic self-service correction', $key, new DateTimeImmutable('2025-02-07T12:00:00Z'), 'missing_day');
    $selfCorrectionIds[$decision] = (int) $selfReviewModel->replay($workEmployee, $key)['id'];
}

$wrongHrGrant = $admin->invite((int) $orgAdmin->id, $company, $private, 'hr', 'work-fixture-one@example.test');
$admin->accept($wrongHrGrant, $workAccount, '');
$request->setGlobal('get', ['type' => 'correction']);
$mixedReviewInbox = html_entity_decode($approvalPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
$selfOverview = new App\Modules\Organizations\Controllers\Organization();
$initWork($selfOverview);
$selfOverviewHtml = static fn () => html_entity_decode($selfOverview->overview($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
$ownerOverview = $selfOverviewHtml();
check(str_contains($mixedReviewInbox, "#correction-request-{$selfCorrectionIds['approved']}")
    && str_contains($mixedReviewInbox, 'Awaiting another reviewer')
    && str_contains($mixedReviewInbox, 'Your HR role must cover both')
    && ! str_contains($ownerOverview, 'my-pending-corrections')
    && preg_match('~approvals\?type=correction"[^>]*>[^<]*<span>Attendance correction</span>.*?<strong>([0-9,]+)</strong>~s', $ownerOverview, $ownerCount)
    && (int) $ownerCount[1] >= 2,
    'Other-branch HR can track their own request without receiving a self-review link');
check(str_contains($ownerOverview, 'class="correction-count">' . (int) $ownerCount[1] . '</strong>')
    && strpos($ownerOverview, 'class="correction-alert"') < strpos($ownerOverview, 'class="org-overview org-dashboard"'),
    'The dashboard correction alert matches the scoped inbox count above the overview');
$personalDashboard = new App\Modules\Attendance\Controllers\EmployeeDashboardController();
$initWork($personalDashboard);
$personalHtml = $personalDashboard->index()->getBody();
check(str_contains($personalHtml, 'My pending attendance corrections')
    && str_contains($personalHtml, 'class="correction-count">' . count($selfReviewModel->pendingForOwner($workEmployee)) . '</strong>'),
    'Employee dashboard counts personal pending corrections');
check(! str_contains($mixedReviewInbox, "#review-correction-{$selfCorrectionIds['approved']}"),
    'An HR grant in another branch does not combine with the employee’s branch manager grant for self-review');
try {
    $selfReviewService->decide($attendanceCompany, $attendanceScope, null, $workRequester, $selfCorrectionIds['approved'],
        'approved', 'Synthetic wrong-branch attempt');
    check(false, 'A direct decision cannot bypass the HR branch restriction');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'cannot review'), 'The write service rejects mixed-grant self-review');
}

$branchHrGrant = $admin->invite((int) $orgAdmin->id, $company, $workBranch, 'hr', 'work-fixture-one@example.test');
$admin->accept($branchHrGrant, $workAccount, '');
$switchCaseActor($workAccount);
$hrReviewAccess = new App\Modules\Attendance\Services\AttendanceReviewAccess($db, $attendanceCompany, $workRequester);
$hrReviewRequest = $selfReviewModel->findRequest($attendanceScope, $selfCorrectionIds['approved']);
check($hrReviewAccess->canReviewCorrection($workEmployee, $hrReviewRequest, null), 'The active branch HR grant allows self-service correction decisions');
$request->setGlobal('get', ['type' => 'correction']);
$hrSelfInbox = html_entity_decode($approvalPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($hrSelfInbox, "#review-correction-{$selfCorrectionIds['approved']}"), 'The filtered approvals inbox includes the HR employee’s correction');
$request->setGlobal('get', ['type' => 'task']);
$hrTaskInbox = html_entity_decode($approvalPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(! str_contains($hrTaskInbox, "/tasks/$pendingTaskId#review-task"),
    'The HR grant does not enable self-review of tasks');
$request->setGlobal('get', ['request' => (string) $selfCorrectionIds['approved']]);
check(str_contains($approvalCorrection->index($company)->getBody(), 'You submitted this correction.'),
    'The focused correction editor identifies the submitter as the reviewer');
$request->setGlobal('get', []);

$workHr = $db->table('hr_access_grants')->where($attendanceScope + [
    'user_id' => $workRequester, 'branch_id' => $workBranch, 'role' => 'hr',
])->get()->getRowArray();
foreach ($selfCorrectionIds as $decision => $id) {
    if ($decision === 'rejected') {
        $admin->revoke((int) $orgAdmin->id, 'hr_access_grants', (int) $workHr['id'], $attendanceScope);
        $companyHrGrant = $admin->invite((int) $orgAdmin->id, $company, null, 'hr', 'work-fixture-one@example.test');
        $admin->accept($companyHrGrant, $workAccount, '');
    }
    $reviewLink = "#review-correction-$id";
    $hrOverviewHtml = $selfOverviewHtml();
    $reviewSources = (new App\Modules\Approvals\Services\ApprovalReviewScope($db))->forOrganization($attendanceCompany, $workRequester);
    $reviewCounts = (new App\Modules\Approvals\Models\ApprovalInboxModel($db))->pendingCounts($attendanceScope, $reviewSources, $workRequester);
    check($reviewCounts['correction'] > 0 && preg_match('~approvals\?type=correction"[^>]*>[^<]*<span>Attendance correction</span>.*?<strong>([0-9,]+)</strong>~s', $hrOverviewHtml, $countMatch)
        && $countMatch[1] === number_format($reviewCounts['correction']), 'Dashboard correction count matches the inbox including HR self-review exactly once');
    $request->setGlobal('get', ['type' => 'correction']);
    $beforeReview = html_entity_decode($approvalPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    check(str_contains($beforeReview, $reviewLink) && ! str_contains($beforeReview, "#correction-request-$id")
        && str_contains($beforeReview, 'Approve or reject') && str_contains($beforeReview, 'You submitted this correction.')
        && str_contains($beforeReview, 'value="approved"') && str_contains($beforeReview, 'value="rejected"')
        && str_contains($beforeReview, 'name="from_inbox"')
        && ! str_contains($hrOverviewHtml, 'my-pending-corrections'), 'HR sees one actionable correction in the shared inbox');
    $request->setGlobal('post', ['from_inbox' => '1', 'type' => 'correction', 'request_id' => (string) $id,
        'decision' => $decision, 'reason' => 'Synthetic HR decision']);
    $decisionResponse = $approvalCorrection->decide($company);
    check(str_contains($decisionResponse->getHeaderLine('Location'), "/approvals?page=1&type=correction"),
        'Self-review returns to the filtered approvals inbox');
    $request->setGlobal('post', []);
    check(! str_contains(html_entity_decode($approvalPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $reviewLink),
        'Decided corrections disappear from the HR inbox');
    $request->setGlobal('get', ['request' => (string) $id]);
    $resolvedLink = html_entity_decode($approvalCorrection->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    check(str_contains($resolvedLink, 'aria-current="page">Reviewed</a>')
        && str_contains($resolvedLink, 'id="review-correction-' . $id . '"')
        && str_contains($resolvedLink, '>' . ucfirst($decision) . '</span>')
        && str_contains($resolvedLink, 'Synthetic HR decision')
        && ! str_contains($resolvedLink, 'name="decision"'),
        'An original pending link opens the saved HR decision without another approval form');
    $request->setGlobal('get', []);
    $auditEvent = $db->table('hr_admin_audit')->where($attendanceScope + [
        'action' => "attendance_correction.$decision", 'subject_id' => $id,
    ])->get()->getRowArray();
    $decisionRow = $selfReviewModel->findRequest($attendanceScope, $id);
    check($decisionRow['status'] === $decision && (int) $decisionRow['reviewer_id'] === $workRequester
        && $decisionRow['decision_reason'] === 'Synthetic HR decision'
        && (int) $auditEvent['actor_id'] === $workRequester
        && json_decode($auditEvent['after_json'], true)['self_review'] === true,
        'Branch HR approval and company HR rejection persist the reason and audit the self-review');
}
$fixtureHrGrants = $db->table('hr_access_grants')->where($attendanceScope + [
    'user_id' => $workRequester, 'role' => 'hr', 'revoked_at' => null,
])->get()->getResultArray();
foreach ($fixtureHrGrants as $grant) {
    $admin->revoke((int) $orgAdmin->id, 'hr_access_grants', (int) $grant['id'], $attendanceScope);
}

$workWorkflow->decide($attendanceScope, [$workBranch], (int) $taskManager->id, $pendingTaskId, [
    'revision' => '2', 'decision' => 'return', 'note' => 'Synthetic follow-up',
]);
$initWork($myRequests);
$returnedTasks = $myRequests->index()->getBody();
check(str_contains($returnedTasks, 'data-status-tone="attention">Returned for follow-up'),
    'Returned tasks remain in employee request history with the changes requested color');
$switchCaseActor($taskManager);
$initWork($approvalPage);
check(! str_contains(html_entity_decode($approvalPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8'), "/tasks/$pendingTaskId#review-task"),
    'The pending queue immediately reflects the source decision');

$switchCaseActor($orgAdmin);
for ($index = 0; $index < 25; $index++) {
    $approvalInsert('hr_employee_profile_requests', $approvalScope + $profileFields);
}
$initWork($approvalPage);
$request->setGlobal('get', ['q' => 'Task fixture one', 'type' => 'profile']);
$firstApprovalPage = html_entity_decode($approvalPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
$request->setGlobal('get', ['q' => 'Task fixture one', 'type' => 'profile', 'page' => '2']);
$secondApprovalPage = html_entity_decode($approvalPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
$firstProfileLink = "#profile-request-$profileId\"";
check(str_contains($firstApprovalPage, '?page=2&q=Task+fixture+one&type=profile')
    && ! str_contains($firstApprovalPage, $firstProfileLink)
    && str_contains($secondApprovalPage, $firstProfileLink), 'Paging retains filters and stable ordering for requests submitted at the same time');
$switchCaseActor($workAccount);
$initWork($myRequests);
$request->setGlobal('get', ['type' => 'profile', 'from' => '2026-12-14', 'to' => '2026-12-14', 'status' => 'review']);
$reviewRequests = html_entity_decode($myRequests->index()->getBody());
check(str_contains($reviewRequests, 'Showing 25 of 26')
    && str_contains($reviewRequests, 'page=2&type=profile&from=2026-12-14&to=2026-12-14&status=review')
    && str_contains($reviewRequests, 'type=profile&from=2026-12-14&to=2026-12-14&status=approved')
    && ! str_contains($reviewRequests, $firstProfileLink), 'Employee status totals cover all matching pages and shortcuts preserve type and date filters');
$request->setGlobal('get', ['q' => "#$profileId", 'type' => 'profile', 'status' => 'review']);
check(str_contains(html_entity_decode($myRequests->index()->getBody()), $firstProfileLink), 'An employee can find a submitted request by its displayed reference');
$request->setGlobal('get', []);

$approvalRoutes = service('routes')->loadRoutes();
check(isset($approvalRoutes->getRoutes('GET')['my-requests'], $approvalRoutes->getRoutes('GET')['organization/([0-9]+)/approvals']),
    'Both approval pages are discovered as authenticated GET routes');
foreach (['GET', 'POST'] as $method) {
    foreach (array_keys($approvalRoutes->getRoutes($method)) as $route) {
        check(! str_contains($route, 'my-shift-swaps') && ! str_contains($route, '/planner/swaps'),
            'Retired shift swaps have no employee or reviewer endpoints');
    }
}
echo "Passed Unified Approvals scope, source links, filtering and employee request tracking.\n";

$pendingWfh = $wfhRecord;
unset($pendingWfh['id']);
$inboxWfh = $approvalInsert('hr_wfh_requests', [
    'work_date' => $operationsLater, 'request_key' => bin2hex(random_bytes(16)), 'reason' => $privacyFixture,
] + $pendingWfh);
$pendingOvertime = $otRecord;
unset($pendingOvertime['id']);
$inboxOvertime = $approvalInsert('hr_overtime_requests', [
    'work_date' => $operationsLater, 'request_key' => bin2hex(random_bytes(16)), 'reason' => $privacyFixture,
] + $pendingOvertime);

$inboxManagerEmail = 'inbox-two-branch-manager@example.test';
check($users->save(new CodeIgniter\Shield\Entities\User(['email' => $inboxManagerEmail, 'password' => bin2hex(random_bytes(16)), 'active' => 1])),
    'Create the inbox branch manager');
$inboxManager = $users->findByCredentials(['email' => $inboxManagerEmail]);
$inboxManagerGrant = $admin->invite((int) $orgAdmin->id, $company, $workBranch, 'branch_manager', $inboxManagerEmail);
$admin->accept($inboxManagerGrant, $inboxManager, '');
$inboxEmployeeModel = new App\Modules\Employees\Models\EmployeeModel($db);
$inboxManagerEmployee = $inboxEmployeeModel->activeForAccount((int) $inboxManager->id);
if ($inboxManagerEmployee === null) {
    $approvalInsert('hr_employees', $attendanceScope + [
        'branch_id' => $workBranch, 'user_id' => (int) $inboxManager->id, 'name' => 'Synthetic inbox manager', 'active' => 1,
    ]);
    $inboxManagerEmployee = $inboxEmployeeModel->activeForAccount((int) $inboxManager->id);
}
$legacySwap = $approvalInsert('hr_shift_swap_requests', $approvalScope + [
    'partner_id' => $inboxManagerEmployee['id'], 'branch_id' => $workBranch, 'work_date' => $operationsTomorrow,
    'from_shift' => '{"name":"Morning"}', 'to_shift' => '{"name":"Afternoon"}', 'forward_revision' => 0, 'partner_revision' => 0,
    'reason' => $privacyFixture, 'status' => 'consented', 'opened_at' => $submissionStamp, 'request_key' => bin2hex(random_bytes(16)),
]);

$inboxDuty = $dutyWorkflow->submit($workEmployee, null, $workRequester, $workOwner, [
    'kind' => 'visit', 'title' => $privacyFixture, 'work_branch_id' => $workBranch, 'starts_on' => $dutyDate, 'ends_on' => $dutyDate,
    'request_key' => bin2hex(random_bytes(16)),
]);
$inboxDestinationGrant = $admin->invite((int) $orgAdmin->id, $company, $dutyBranch, 'branch_manager', $inboxManagerEmail);
$admin->accept($inboxDestinationGrant, $inboxManager, '');
$restrictedDuty = $dutyWorkflow->submit($attendanceScope, [$workBranch, $dutyBranch], (int) $inboxManager->id, null, [
    'kind' => 'visit', 'title' => 'Synthetic two-branch duty', 'work_branch_id' => $dutyBranch, 'starts_on' => $dutyDate, 'ends_on' => $dutyDate,
    'employee_id' => $workOwner, 'request_key' => bin2hex(random_bytes(16)),
]);
$inboxTimesheets = new App\Modules\Work\Services\Timesheets($db);
$inboxTimesheet = $inboxTimesheets->submit($workEmployee, $workRequester, [
    'work_date' => $operationsToday, 'minutes' => '1', 'description' => $privacyFixture, 'request_key' => bin2hex(random_bytes(16)),
], $operationsNow);
$inboxExpense = $expenseWorkflow->create($workEmployee, $workRequester, ['title' => $privacyFixture, 'request_key' => bin2hex(random_bytes(16))]);
$draftInboxExpense = $expenseWorkflow->create($workEmployee, $workRequester, ['title' => 'Unsubmitted inbox expense', 'request_key' => bin2hex(random_bytes(16))]);
$expenseWorkflow->change($expenseModel->record($attendanceScope, $inboxExpense, $workOwner), $workRequester, $workOwner, [], [
    'action' => 'add_item', 'revision' => 1, 'category' => 'travel', 'spent_on' => $dutyDate, 'description' => $privacyFixture, 'amount' => '9.25',
]);
$expenseWorkflow->change($expenseModel->record($attendanceScope, $inboxExpense, $workOwner), $workRequester, $workOwner, [], [
    'action' => 'submit', 'revision' => 2,
]);

$teamInboxMarkup = static function (string $kind) use ($request, $approvalPage, $initWork, $company): string {
    $request->setGlobal('get', ['type' => $kind]);
    $initWork($approvalPage);
    return html_entity_decode($approvalPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
};
$ownInboxMarkup = static function (string $kind) use ($request, $myRequests, $initWork): string {
    $request->setGlobal('get', ['type' => $kind]);
    $initWork($myRequests);
    return html_entity_decode($myRequests->index()->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
};

$switchCaseActor($orgAdmin);
check(! str_contains($teamInboxMarkup(''), 'Shift swap'), 'An archived workflow stays out of the approval inbox even with an old pending row');
$switchCaseActor($workAccount);
check(! str_contains($ownInboxMarkup(''), 'Shift swap')
    && $db->table('hr_shift_swap_requests')->where(['id' => $legacySwap, 'status' => 'consented'])->countAllResults() === 1,
    'Legacy shift swap rows remain intact and stay out of My Requests');
$switchCaseActor($inboxManager);
check(! str_contains($teamInboxMarkup('field-duty'), "duties/$restrictedDuty\""), 'A manager with both branch grants cannot review a duty they submitted');

$extendedTeamLinks = [
    'wfh' => "attendance/wfh?request=$inboxWfh#wfh-$inboxWfh", 'overtime' => "attendance/overtime/$inboxOvertime",
    'field-duty' => "duties/$inboxDuty",
    'timesheet' => "timesheets?request=$inboxTimesheet#timesheet-$inboxTimesheet", 'expense' => "expenses/$inboxExpense",
];
$extendedOwnLinks = [
    'wfh' => "my-wfh?request=$inboxWfh", 'overtime' => "my-overtime/$inboxOvertime",
    'field-duty' => "my-duties/$inboxDuty", 'timesheet' => "my-timesheets?request=$inboxTimesheet", 'expense' => "my-expenses/$inboxExpense",
];
$switchCaseActor($taskManager);
foreach ($extendedTeamLinks as $kind => $link) {
    $markup = $teamInboxMarkup($kind);
    check(str_contains($markup, $link . '"') === ($kind !== 'expense') && ! str_contains($markup, $privacyFixture), "$kind reviewer link uses branch and permission scope");
}
check(! str_contains($teamInboxMarkup('field-duty'), "duties/$restrictedDuty\""), 'A branch reviewer cannot see a duty at an unauthorized destination');
$switchCaseActor($orgAdmin);
check(str_contains($teamInboxMarkup('expense'), "expenses/$inboxExpense\"")
    && str_contains($teamInboxMarkup('field-duty'), "duties/$restrictedDuty\""), 'An eligible organization reviewer can open company-wide expenses and cross-branch duties');
$switchCaseActor($workAccount);
foreach ($extendedOwnLinks as $kind => $link) {
    $markup = $ownInboxMarkup($kind);
    check(str_contains($markup, $link . '"') && ! str_contains($markup, $privacyFixture), "$kind employee link excludes sensitive content");
}
check(! str_contains($ownInboxMarkup('expense'), "my-expenses/$draftInboxExpense\""), 'Unsubmitted expense drafts stay outside request history');
foreach ($extendedTeamLinks as $kind => $link) {
    check(! str_contains($teamInboxMarkup($kind), $link . '"'), "Employee remains unable to review their own $kind request");
}

$switchCaseActor($taskManager);
$reviewTargets = [
    [new App\Modules\Attendance\Controllers\WorkFromHomeController(), $inboxWfh, "wfh-$inboxWfh"],
    [new App\Modules\Work\Controllers\TeamTimesheetsController(), $inboxTimesheet, "timesheet-$inboxTimesheet"],
];
foreach ($reviewTargets as [$target, $targetId, $editorId]) {
    $request->setGlobal('get', ['request' => (string) $targetId, 'page' => '999']);
    $initWork($target);
    check(str_contains($target->index($company)->getBody(), 'id="' . $editorId . '" data-record-editor'), "Deep link opens the scoped $editorId editor");
}
$quickIds = [];
foreach ([1, 2] as $number) {
    $quickIds[] = $inboxTimesheets->submit($workEmployee, $workRequester, [
        'work_date' => $operationsToday, 'minutes' => '1', 'description' => 'Quick review ' . $number, 'request_key' => bin2hex(random_bytes(16)),
    ], $operationsNow);
}
$quickMarkup = $teamInboxMarkup('timesheet');
$selected = [];
foreach ($quickIds as $quickId) {
    check(preg_match('/name="selected\[\]" value="([a-f0-9]{64})">\s*<span><strong>Timesheet #' . $quickId . '<\/strong>/', $quickMarkup, $match) === 1,
        'Quick review includes an eligible timesheet');
    $selected[] = $match[1];
}
$previousMethod = $request->getMethod();
$request->setMethod('POST');
$batchData = ['type' => 'timesheet', 'decision' => 'approve', 'reason' => 'Synthetic batch review', 'selected' => $selected];
$request->setGlobal('post', ['selected' => [$selected[0], 'invalid']] + $batchData);
$approvalPage->decide($company);
check($db->table('hr_timesheets')->whereIn('id', $quickIds)->where('status', 'pending')->countAllResults() === 2,
    'Invalid selections cannot partially approve a batch');
$request->setGlobal('post', $batchData);
$approvalPage->decide($company);
check($db->table('hr_timesheets')->whereIn('id', $quickIds)->where('status', 'approved')->countAllResults() === 2,
    'One eligible reviewer completes both timesheets');
$request->setGlobal('post', ['decision' => 'approved', 'reason' => 'Reviewed the synthetic inbox timesheet.']);
$request->setHeader('X-HRM-Form', '1');
$initWork($timesheetReview = new App\Modules\Work\Controllers\TeamTimesheetsController());
$inboxAjax = $formFilter->after($request, $timesheetReview->review($company, $inboxTimesheet));
$request->removeHeader('X-HRM-Form');
$request->setMethod($previousMethod);
check($inboxAjax->getStatusCode() === 200 && json_decode($inboxAjax->getBody(), true)['location'] === site_url("organization/$company/timesheets")
    && ! str_contains($teamInboxMarkup('timesheet'), "?request=$inboxTimesheet#timesheet-$inboxTimesheet"), 'Shared AJAX review removes the resolved timesheet from Approvals');
$switchCaseActor($workAccount);
$request->setGlobal('get', ['type' => 'timesheet', 'status' => 'approved']);
$initWork($myRequests);
$approvedOwn = html_entity_decode($myRequests->index()->getBody());
check(str_contains($approvedOwn, "my-timesheets?request=$inboxTimesheet")
    && str_contains($approvedOwn, 'data-status-tone="success">Approved')
    && str_contains($approvedOwn, 'value="approved" selected'), 'The approved status filter includes the newly approved timesheet');
$request->setGlobal('get', ['type' => 'timesheet', 'status' => 'review']);
check(! str_contains(html_entity_decode($myRequests->index()->getBody()), "my-timesheets?request=$inboxTimesheet"),
    'Status filters exclude requests outside the selected group');
$switchCaseActor($otherWorkAccount);
foreach ($extendedOwnLinks as $kind => $link) {
    check(! str_contains($ownInboxMarkup($kind), $link . '"'), "Another employee cannot see the $kind request");
}
$request->setGlobal('get', []);
$switchCaseActor($orgAdmin);
echo "Passed extended Approvals and My Requests, branch scope, private summaries, focused editors and shared AJAX decisions.\n";
