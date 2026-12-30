<?php

declare(strict_types=1);

$operationsZone = new DateTimeZone($workEmployee['timezone']);
$operationsNow = new DateTimeImmutable('now', $operationsZone);
$operationsToday = $operationsNow->format('Y-m-d');
$operationsTomorrow = $operationsNow->modify('+1 day')->format('Y-m-d');
$operationsLater = $operationsNow->modify('+2 days')->format('Y-m-d');
$office = $db->table('hr_companies')->where(['id' => $company])->get()->getRowArray();
$orgActor = (int) $orgAdmin->id;
$shiftRoster = new App\Modules\Planner\Services\ShiftRoster($db);
$shiftCatalog = new App\Modules\Organizations\Models\OrganizationReadModel($db);
$assignments = [
    'shift' => ['id' => 0, 'name' => 'Synthetic short overtime shift', 'details' => '09:00 – 09:01'],
    'weekly_off' => ['id' => 0, 'name' => 'Synthetic rota', 'details' => 'Sunday'],
];
// Keep all synthetic future work dates on working days.
$off = array_diff(['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'], [
    $operationsNow->modify('+1 day')->format('l'), $operationsNow->modify('+2 days')->format('l'),
]);
$assignments['weekly_off']['details'] = reset($off);
$scheduleStore = new App\Modules\Employees\Models\EmployeeScheduleModel($db);
$scheduleStore->append($attendanceScope + [
    'employee_id' => $workOwner, 'effective_date' => $operationsToday, 'timezone' => $workEmployee['timezone'],
    'assignments' => json_encode($assignments, JSON_THROW_ON_ERROR),
]);
$options = $shiftCatalog->catalog($attendanceScope, 'shift');
$fixtureShift = $options[0];
$shiftRoster->assign($attendanceScope, [$workBranch], $orgActor, [
    'employee_id' => $workOwner, 'shift_id' => $fixtureShift['id'], 'reason' => 'Synthetic day roster', 'work_date' => $operationsTomorrow, 'revision' => 0,
]);
check((new App\Modules\Employees\Services\EmployeeSchedule($db))->onDate($workEmployee, $operationsTomorrow)['shift']['name'] === $fixtureShift['name'],
    'A future roster revision overrides the effective shift for one date');
$rosterPage = new App\Modules\Planner\Controllers\ShiftRosterController();
$switchCaseActor($orgAdmin);
$initWork($rosterPage);
$request->setGlobal('get', ['date' => $operationsTomorrow, 'branch' => (string) $workBranch]);
$rosterMarkup = html_entity_decode($rosterPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($rosterMarkup, 'Edit selected day') && str_contains($rosterMarkup, 'aria-current="date"')
    && str_contains($rosterMarkup, 'Previous week') && str_contains($rosterMarkup, 'Next week')
    && str_contains($rosterMarkup, '<nav class="page-tabs attendance-status-tabs" aria-label="Work & scheduling">'),
    'The roster exposes the centered daily editor, selected date, week navigation, and workspace links');

$db->table('hr_policy_defaults')->insert($attendanceScope + [
    'branch_id' => $workBranch, 'kind' => 'work', 'effective_date' => $operationsToday,
    'settings' => '{"wfh_monthly_half_days":2}', 'created_by' => $orgActor, 'created_at' => App\Modules\Organizations\Services\Administration::now(),
]);
$wfh = new App\Modules\Attendance\Services\WorkFromHome($db);
$wfhModel = new App\Modules\Attendance\Models\WorkFromHomeModel($db);
$wfhForm = ['work_date' => $operationsTomorrow, 'portion' => 'full', 'reason' => 'Synthetic remote work', 'request_key' => bin2hex(random_bytes(16))];
$wfh->request($workEmployee, $workActor, $wfhForm);
$wfh->request($workEmployee, $workActor, $wfhForm);
$wfhRecord = $wfhModel->activeDay($workEmployee, $operationsTomorrow);
$wfh->decide($attendanceScope, $office, [$workBranch], null, $managerActor, (int) $wfhRecord['id'], [
    'decision' => 'approved', 'reason' => 'Reviewed synthetic remote work.',
]);
$facts = (new App\Modules\Attendance\Services\AttendanceDayStatus($db))->evaluate($workEmployee, $operationsTomorrow, $operationsNow);
check($facts['remotePortion'] === 'full' && $facts['firstIn'] === null, 'Approved WFH is visible independently of recorded attendance');

$db->table('hr_policy_defaults')->insert($attendanceScope + [
    'branch_id' => $workBranch, 'kind' => 'leave', 'effective_date' => $operationsToday,
    'settings' => '{"floating_holiday_limit":1}', 'created_by' => $orgActor, 'created_at' => App\Modules\Organizations\Services\Administration::now(),
]);
$floating = new App\Modules\Leave\Services\FloatingHolidays($db);
$floating->publish($attendanceScope, $office, $orgActor, ['name' => 'Synthetic floating holiday', 'branch' => $workBranch, 'work_date' => $operationsLater]);
$floatingOption = (new App\Modules\Leave\Models\FloatingHolidayModel($db))
    ->options($attendanceScope, (int) substr($operationsLater, 0, 4), $workBranch)->get()->getRowArray();
$floating->choose($workEmployee, $workActor, (int) $floatingOption['id']);
$floating->choose($workEmployee, $workActor, (int) $floatingOption['id']);
$holidayFacts = (new App\Modules\Attendance\Services\AttendanceDayStatus($db))->evaluate($workEmployee, $operationsLater, $operationsNow);
check($holidayFacts['holiday'] === 'Synthetic floating holiday'
    && (new App\Modules\Attendance\Services\AttendanceDayStatus($db))->evaluate($otherWorkEmployee, $operationsLater, $operationsNow)['holiday'] !== 'Synthetic floating holiday',
    'A floating holiday applies only to the employee who chose it');

$floatingYear = (int) substr($operationsLater, 0, 4);
$nextFloatingYear = $floatingYear + 1;
(new App\Modules\Leave\Models\FloatingHolidayModel($db))->add($attendanceScope + [
    // The later fixture can already be in January while 31 December is still selectable.
    'branch_key' => $workBranch, 'work_date' => ($floatingYear - 1) . '-01-01', 'name' => 'Synthetic older holiday',
    'active_slot' => 1, 'created_at' => App\Modules\Organizations\Services\Administration::now(),
]);
$floatingPage = new App\Modules\Leave\Controllers\FloatingHolidaysController();
$initWork($floatingPage);
$request->setGlobal('get', ['from_year' => '', 'to_year' => '']);
$currentFloatingYear = (new DateTimeImmutable('today', new DateTimeZone($office['timezone'])))->format('Y');
$defaultFloatingPage = $floatingPage->index($company)->getBody();
check(str_contains($defaultFloatingPage, 'name="from_year" value="' . $currentFloatingYear . '"')
    && str_contains($defaultFloatingPage, 'name="to_year" value="' . $currentFloatingYear . '"')
    && str_contains($defaultFloatingPage, '0 active'),
    'Floating holiday filter inputs show the default year without counting it as an active filter');
$request->setGlobal('get', ['from_year' => (string) $floatingYear]);
check(str_contains($floatingPage->index($company)->getBody(), 'name="to_year" value=""'),
    'An open-ended floating holiday filter keeps the unused field empty');
$rangeFields = ['from_year' => (string) $floatingYear, 'to_year' => (string) $nextFloatingYear, 'q' => 'Synthetic'];
$request->setGlobal('post', $rangeFields + [
    'name' => 'Synthetic next year holiday', 'branch' => (string) $workBranch, 'work_date' => "$nextFloatingYear-01-10",
]);
$published = $floatingPage->publish($company);
check(str_contains($published->getHeaderLine('Location'), '?' . http_build_query($rangeFields)),
    'Publishing a floating holiday retains the year range and search');
$request->setGlobal('get', $rangeFields);
$adminFloatingRange = $floatingPage->index($company)->getBody();
check(str_contains($adminFloatingRange, 'Synthetic next year holiday') && str_contains($adminFloatingRange, 'Synthetic floating holiday')
    && ! str_contains($adminFloatingRange, 'Synthetic older holiday') && str_contains($adminFloatingRange, 'name="from_year"'),
    'The organization queue includes both endpoint years and excludes earlier options');
check(str_contains($adminFloatingRange, '<th class="record-action-column"')
    && str_contains($adminFloatingRange, 'aria-label="No available action"') && str_contains($adminFloatingRange, 'Archive'),
    'The organization queue keeps the Actions column for rows with and without actions');
$request->setGlobal('get', ['from_year' => (string) $nextFloatingYear, 'to_year' => (string) $floatingYear]);
check(str_contains($floatingPage->index($company)->getBody(), 'To year must be the same as or later than From year'),
    'A reversed floating holiday range reports a validation error');
$switchCaseActor($users->findById($workActor));
$initWork($floatingPage);
$request->setGlobal('get', []);
$selfFloatingYear = (new DateTimeImmutable('today', $operationsZone))->format('Y');
$selfFloatingDefault = $floatingPage->index()->getBody();
check(str_contains($selfFloatingDefault, 'name="from_year" value="' . $selfFloatingYear . '"')
    && str_contains($selfFloatingDefault, 'name="to_year" value="' . $selfFloatingYear . '"')
    && str_contains($selfFloatingDefault, '0 active'),
    'My Floating Holidays shows the default year in both filter fields');
$request->setGlobal('get', $rangeFields);
$selfFloatingRange = $floatingPage->index()->getBody();
check(str_contains($selfFloatingRange, 'My floating holidays') && str_contains($selfFloatingRange, '1 selected')
    && str_contains($selfFloatingRange, '0 selected') && str_contains($selfFloatingRange, 'Available · 1 left'),
    'Self-service keeps quotas and selected counts separate across years');
check(str_contains($selfFloatingRange, 'my-floating-holiday-card') && str_contains($selfFloatingRange, 'record-action-column')
    && str_contains($selfFloatingRange, 'Withdraw') && str_contains($selfFloatingRange, 'Choose holiday')
    && str_contains($selfFloatingRange, 'data-action-tone="danger"') && str_contains($selfFloatingRange, 'data-action-tone="success"'),
    'My Floating Holidays has clear actions in List and Cards with centered editor triggers');
$pastFloatingYear = (string) ($floatingYear - 1);
$request->setGlobal('get', ['from_year' => $pastFloatingYear, 'to_year' => $pastFloatingYear]);
$pastFloatingPage = $floatingPage->index()->getBody();
check(str_contains($pastFloatingPage, 'Synthetic older holiday')
    && str_contains($pastFloatingPage, '<th class="record-action-column"')
    && str_contains($pastFloatingPage, 'record-action-column record-action-empty')
    && str_contains($pastFloatingPage, 'aria-label="No available action"'),
    'My Floating Holidays keeps the Actions column when all displayed holidays have no action');
$currentPick = (new App\Modules\Leave\Models\FloatingHolidayPickModel($db))->year($workEmployee, $floatingYear)[0];
$priorMethod = $request->getMethod();
$request->setMethod('POST')->setHeader('X-HRM-Form', '1')->setGlobal('post', $rangeFields);
$withdrawReply = $formFilter->after($request, $floatingPage->withdraw((int) $currentPick['id']));
$chooseReply = $formFilter->after($request, $floatingPage->choose((int) $floatingOption['id']));
$request->removeHeader('X-HRM-Form')->setMethod($priorMethod);
$expectedFloatingPath = site_url('my-floating-holidays') . '?' . http_build_query($rangeFields);
check((json_decode($withdrawReply->getBody(), true)['location'] ?? null) === $expectedFloatingPath
    && (json_decode($chooseReply->getBody(), true)['location'] ?? null) === $expectedFloatingPath
    && count((new App\Modules\Leave\Models\FloatingHolidayPickModel($db))->year($workEmployee, $floatingYear)) === 1,
    'Choose and Withdraw use shared AJAX and retain the active year range and search');
$switchCaseActor($orgAdmin);
$request->setGlobal('get', []);
$request->setGlobal('post', []);

$emergencyTime = $tapTime->modify('+10 minutes')->setTimezone(new DateTimeZone('UTC'));
$attendance->tapIn($workEmployee, bin2hex(random_bytes(16)), $emergencyTime, $workBranch);
$emergencySession = (int) $attendance->open($workEmployee)['id'];
$legacyBreak = (int) (new App\Modules\Attendance\Models\AttendanceBreakModel($db))->insert($attendanceScope + [
    'employee_id' => $workOwner, 'session_id' => $emergencySession, 'start_utc' => $emergencyTime->modify('+5 minutes')->format(DATE_ATOM),
    'start_key' => bin2hex(random_bytes(16)), 'open_slot' => 1,
]);
$emergencyKey = bin2hex(random_bytes(16));
$checkoutTime = $emergencyTime->modify('+10 minutes');
$attendance->tapOut($workEmployee, $emergencySession, $emergencyKey, '', $checkoutTime);
$attendance->tapOut($workEmployee, $emergencySession, $emergencyKey, '', $checkoutTime->modify('+1 minute'));
$legacyBreakRow = $db->table('hr_attendance_breaks')->where('id', $legacyBreak)->get()->getRowArray();
check($legacyBreakRow['end_utc'] === $checkoutTime->format(DATE_ATOM) && $legacyBreakRow['open_slot'] === null
    && $attendance->open($workEmployee) === null, 'Tap Out closes a legacy break and preserves its checkout time on retry');
$db->table('hr_emergency_checkouts')->insert($attendanceScope + [
    'employee_id' => $workOwner, 'branch_id' => $workBranch, 'session_id' => $emergencySession,
    'work_date' => $operationsToday, 'reason' => 'Synthetic legacy emergency checkout', 'open_break_id' => $legacyBreak,
    'checked_out_at' => $checkoutTime->format(DATE_ATOM), 'report_due_at' => $checkoutTime->modify('+1 day')->format(DATE_ATOM),
]);
$emergencyModel = new App\Modules\Attendance\Models\EmergencyCheckoutModel($db);
$attendance->emergencyReport($workEmployee, $emergencySession, 'Synthetic work report complete.', $emergencyTime->modify('+11 minutes'));
check($emergencyModel->record($workEmployee, $emergencySession)['report_submitted_at'] !== null
    && (new App\Modules\Attendance\Models\AttendanceSessionModel($db))->findForEmployee($workEmployee, $emergencySession)['work_report'] === 'Synthetic work report complete.',
    'The delayed report resolves the emergency follow-up without changing the checkout timestamp');
$overtime = new App\Modules\Attendance\Services\OvertimeRequests($db);
// The earlier shared-AJAX task fixture may tap in and out in the same wall-clock second.
$db->table('hr_attendance_sessions')->where($attendanceScope + ['id' => $workSession])->update([
    'in_utc' => $tapTime->modify('-3 minutes')->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM),
    'out_utc' => $tapTime->modify('-1 minute')->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM),
]);
$overtime->submit($workEmployee, $workActor, [
    'work_date' => $operationsToday, 'minutes' => 1, 'reason' => 'Synthetic after-shift request', 'request_key' => bin2hex(random_bytes(16)),
]);
$otModel = new App\Modules\Attendance\Models\OvertimeRequestModel($db);
$otRecord = $otModel->byDay($workEmployee, $operationsToday);
$overtime->change($office, $otRecord, [$workBranch], ['attendance'], $managerActor, [
    'action' => 'approve', 'reason' => 'Completed attendance reviewed.', 'revision' => 1,
]);
check($otModel->byDay($workEmployee, $operationsToday)['status'] === 'approved', 'Overtime requires completed attendance and independent approval');

$notices = new App\Modules\Communications\Services\Announcements($db);
$noticeModel = new App\Modules\Communications\Models\AnnouncementModel($db);
$noticeKey = bin2hex(random_bytes(16));
$notices->publish($attendanceScope, $office['timezone'], $orgActor, [
    'title' => 'Synthetic branch notice', 'message' => 'A synthetic branch announcement.', 'branch_id' => $workBranch, 'request_key' => $noticeKey,
]);
$notice = $noticeModel->existing($attendanceScope, $orgActor, $noticeKey);
$notices->markRead($workEmployee, $workActor, (int) $notice['id']);
$notices->markRead($workEmployee, $workActor, (int) $notice['id']);
$instant = App\Modules\Organizations\Services\Administration::now();
check($noticeModel->inbox($workEmployee, $instant)->get()->getRowArray()['read_at'] !== null
    && $noticeModel->inbox($otherWorkEmployee, $instant)->countAllResults() === 0, 'Notice acknowledgement is replay safe and the branch audience is enforced');

$reportPage = new App\Modules\Reports\Controllers\OperationsReportController();
$switchCaseActor($orgAdmin);
$initWork($reportPage);
foreach (array_keys(App\Modules\Reports\Services\OperationsReports::OPTIONS) as $reportType) {
    $request->setGlobal('get', ['report' => $reportType, 'from' => $operationsToday, 'to' => $operationsToday, 'branch' => (string) $workBranch]);
    $reportResponse = $reportPage->index($company);
    check($reportResponse->getStatusCode() === 200 && str_contains($reportResponse->getBody(), 'records</p>'),
        "Operations report $reportType renders scoped data");
}
$request->setGlobal('get', ['report' => 'overtime', 'from' => $operationsToday, 'to' => $operationsToday, 'format' => 'xlsx']);
$excelResponse = $reportPage->index($company);
check($excelResponse instanceof CodeIgniter\HTTP\DownloadResponse && $excelResponse->getContentLength() > 0, 'An operations report exports a workbook');
$request->setGlobal('get', []);
echo "Passed roster changes, WFH approval, floating holiday choices, emergency reports, overtime, notices and scoped reports.\n";
