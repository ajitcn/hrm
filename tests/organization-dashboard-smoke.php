<?php

declare(strict_types=1);

$overviewOrg = (new App\Modules\Organizations\Models\OrganizationReadModel($db))->activeCompany($company, $tenant);
$managerEmail = 'dashboard-branch-manager@example.test';
$dashboardInvite = $admin->invite((int) $orgAdmin->id, $company, $subjectBranch, 'branch_manager', $managerEmail);
$admin->accept($dashboardInvite, null, bin2hex(random_bytes(16)));
$overviewActor = (int) $users->findByCredentials(['email' => $managerEmail])->id;
$overviewAccess = App\Modules\Access\Services\AdminAccess::organizationAccess($overviewActor, $overviewOrg);
$overviewDate = new DateTimeImmutable('2040-08-18 13:00:00', new DateTimeZone($subject['timezone']));
$workDate = $overviewDate->format('Y-m-d');
$otherStaff = $newEmployeeModel->requireInOrganization($attendanceScope, (int) $otherWorkEmployee['id']);
foreach ([$subject, $subject, $otherStaff] as $index => $row) {
    $db->table('hr_attendance_sessions')->insert($attendanceScope + [
        'branch_id' => $row['branch_id'], 'work_branch_id' => $row['branch_id'], 'employee_id' => $row['id'],
        'timezone' => $subject['timezone'], 'work_date' => $workDate, 'in_utc' => "2040-08-18T0$index:00:00Z",
        'out_utc' => "2040-08-18T0$index:30:00Z", 'in_key' => bin2hex(random_bytes(16)), 'work_report' => 'Synthetic dashboard data.',
    ]);
}
$followups = new App\Modules\Attendance\Models\AttendanceFollowupModel($db);
foreach ([$subjectBranch => 2, (int) $otherStaff['branch_id'] => 8] as $branchKey => $waiting) {
    $followups->capture($attendanceScope, $branchKey, $workDate, [
        'waiting' => $waiting, 'absent' => 1, 'missing_checkout' => 0, 'captured_at' => '2040-08-18T06:30:00Z',
    ]);
    (new App\Modules\Leave\Models\CalendarEventModel($db))->addEvent($attendanceScope + [
        'branch_id' => $branchKey, 'event_date' => '2040-09-01', 'name' => "Briefing $branchKey",
        'description' => 'Private event details', 'created_by' => $orgAdmin->id,
        'created_at' => '2040-08-18T06:30:00Z', 'request_key' => bin2hex(random_bytes(16)),
    ]);
}
foreach ([0, $subjectBranch] as $area) {
    $db->table('hr_leave_holidays')->insert($attendanceScope + [
        'branch_key' => $area, 'work_date' => $workDate, 'name' => "Holiday $area",
        'active_slot' => 1, 'created_at' => '2040-08-01T06:30:00Z',
    ]);
}
$overview = new App\Modules\Organizations\Services\OrganizationDashboard($db);
$managerDashboard = $overview->build($overviewOrg, $attendanceScope, $overviewAccess, $overviewActor, ['days' => '7'], $overviewDate);
$attendance = $managerDashboard['attendance'];
check($managerDashboard['daily']['snapshotCount'] === 1 && $managerDashboard['daily']['exceptions']['waiting'] === 2
    && $managerDashboard['daily']['hasIssues'], 'The manager sees follow-ups only from authorized branches');
check($attendance['average'] === '0.1' && $attendance['activeDays'] === 1 && $attendance['change'] === null,
    'The daily average includes empty dates and no change percentage is shown without a prior baseline');
check($attendance['days'] === 7 && $attendance['rows'][6]['value'] === 1
    && $managerDashboard['daily']['rows'][0]['todayTotals']['in'] === 1 && $managerDashboard['workforce'] === null
    && $managerDashboard['payroll'] === null && ! isset($managerDashboard['filters']['branches'][(int) $otherStaff['branch_id']]),
    'Branch-manager charts count duplicate sessions once and exclude unauthorized branches, headcount and payroll');
$expectInputFailure(fn () => $overview->build($overviewOrg, $attendanceScope, $overviewAccess, $overviewActor,
    ['branch' => (string) $otherStaff['branch_id']], $overviewDate), 'Dashboard rejects an unauthorized branch ID');

$overviewAccess = App\Modules\Access\Services\AdminAccess::organizationAccess((int) $orgAdmin->id, $overviewOrg);
$adminDashboard = $overview->build($overviewOrg, $attendanceScope, $overviewAccess, (int) $orgAdmin->id, ['days' => '30'], $overviewDate);
check($adminDashboard['attendance']['rows'][29]['value'] === 2 && $adminDashboard['workforce'] !== null
    && $adminDashboard['approvals'] !== null && $adminDashboard['payroll'] !== null, 'The organization dashboard derives company-authorized charts and panels');
$comparison = $overview->build($overviewOrg, $attendanceScope,
    App\Modules\Access\Services\AdminAccess::organizationAccess($overviewActor, $overviewOrg),
    $overviewActor, ['days' => '7'], $overviewDate->modify('+7 days'))['attendance'];
check($comparison['previousTotal'] === 1 && $comparison['rows'][6]['previous'] === 1
    && $comparison['peak'] === 0 && $comparison['change'] === '-100.0%',
    'The previous week uses the same branch scope, date alignment and unique employee counts');
$chartPresenter = new App\Modules\Organizations\Services\DashboardCharts();
$leaveSeries = $chartPresenter->trend('leave', ['2040-07-19' => 2, '2040-08-18' => 1],
    $overviewDate->modify('-29 days'), $overviewDate, '/organization/1', 4);
check($leaveSeries['average'] === '0.03' && $leaveSeries['change'] === '-50.0%'
    && $leaveSeries['rows'][29]['previous'] === 2 && $leaveSeries['rows'][29]['value'] === 1,
    'Sparse approved leave remains visible and percentages use the unrounded daily averages');
$distribution = $chartPresenter->workforce([
    ['id' => 8, 'name' => 'Operations', 'people' => 3], ['id' => null, 'name' => null, 'people' => 1],
], '/organization/1', 4);
check($distribution['total'] === 4 && $distribution['rows'][0]['share'] === '75.0%'
    && $distribution['rows'][1]['share'] === '25.0%' && $distribution['rows'][1]['href'] === null,
    'Department shares include unassigned staff without an invalid department link');
$filtered = $overview->build($overviewOrg, $attendanceScope, $overviewAccess, (int) $orgAdmin->id,
    ['branch' => (string) $subjectBranch, 'days' => '7'], $overviewDate);
check(array_column($filtered['calendar']['rows'], 'name') === ["Holiday $subjectBranch", "Briefing $subjectBranch"]
    && str_contains($filtered['calendar']['rows'][1]['url'], 'month=9')
    && ! isset($filtered['calendar']['rows'][1]['description'])
    && str_contains($filtered['filters']['periodLinks'][30], "branch=$subjectBranch&days=30"),
    'Calendar respects branch holiday overrides and scope, and shortcuts keep the selected branch');
$attendanceOnly = ['permissions' => ['attendance'], 'company' => [], 'branchIds' => [$subjectBranch]];
check($overview->build($overviewOrg, $attendanceScope, $attendanceOnly, $overviewActor, [], $overviewDate)['calendar'] === null,
    'Attendance access alone cannot reveal the leave calendar');
check($filtered['daily']['branchCount'] === 1 && $filtered['attendance']['peak'] === 1
    && str_contains($filtered['attendance']['rows'][6]['href'], "branch=$subjectBranch"),
    'The branch filter narrows the data and carries the branch to the daily drill-down');
$switchCaseActor($orgAdmin);
$request->setGlobal('get', ['branch' => (string) $subjectBranch, 'days' => '30']);
$overviewPage = new App\Modules\Organizations\Controllers\Organization();
$initWork($overviewPage);
$html = $overviewPage->overview($company)->getBody();
check(str_contains($html, '<details class="branch-breakdown">')
    && strpos($html, 'data-branch-measure="clocked-in"') < strpos($html, '<details class="branch-breakdown">')
    && strpos($html, 'data-branch-measure="pending"') > strpos($html, '<details class="branch-breakdown">'),
    'Branch cards start with tap totals and keep extra attendance statuses in the expandable breakdown');
check(str_contains($html, 'href="#overview-calendar"') && str_contains($html, 'id="overview-calendar"')
    && str_contains($html, 'href="#overview-payroll"') && str_contains($html, 'id="overview-payroll"'),
    'Overview navigation targets the available calendar and payroll sections');
check(str_contains($html, 'Attendance trend') && str_contains($html, 'Headcount by department')
    && str_contains($html, 'dashboard-period') && ! str_contains($html, 'class="filter-context"')
    && str_contains($html, 'dashboard-calendar') && str_contains($html, 'id="branch-attendance"')
    && str_contains($html, 'Previous average') && str_contains($html, 'View daily counts')
    && str_contains($html, 'Final payroll') && str_contains($html, 'value="30" selected')
    && str_contains($html, 'id="today-attendance"') && str_contains($html, 'name="attendance_status"')
    && str_contains($html, 'Awaiting my review') && ! str_contains($html, 'Attendance corrections awaiting review'),
    'The overview route renders the real dashboard, permitted panels, and selected filters');
check(str_contains($html, 'Attendance by branch')
    && strpos($html, 'class="card record-panel dashboard-snapshot"') < strpos($html, 'id="today-attendance"')
    && strpos($html, 'id="today-attendance"') < strpos($html, 'id="branch-attendance"'),
    'Employee attendance and the branch breakdown render together below the dashboard snapshot');
$request->setGlobal('get', []);
for ($i = 1; $i <= 26; ++$i) {
    $db->table('hr_branches')->insert($attendanceScope + ['name' => "Overview site $i", 'timezone' => 'Asia/Kolkata']);
}
$allSites = (new App\Modules\Reports\Services\OrganizationOperationsOverview($db))
    ->today($attendanceScope, null, [], 0, $overviewDate);
check(count($allSites['rows']) === $allSites['branchCount'] && $allSites['branchCount'] > 25
    && $allSites['rows'][0]['issues'] === 9 && $allSites['rows'][2]['followup'] === null
    && $allSites['snapshotCount'] === 2 && $allSites['exceptions']['waiting'] === 10,
    'All branches remain visible, with the most exceptions first and missing snapshots left unknown');

$liveDate = new DateTimeImmutable('2040-08-20 13:00:00', new DateTimeZone($subject['timezone']));
$schedule = new App\Modules\Employees\Models\EmployeeScheduleModel($db);
check($users->save(new CodeIgniter\Shield\Entities\User([
    'email' => 'dashboard-late@example.test', 'password' => bin2hex(random_bytes(16)), 'active' => 1,
])), 'Create a synthetic employee account for today’s attendance');
$lateId = $approvalInsert('hr_employees', $attendanceScope + [
    'branch_id' => $subjectBranch, 'user_id' => (int) $users->getInsertID(), 'name' => 'Synthetic dashboard late', 'active' => 1,
    'onboarding_profile' => '{"start_date":"2040-08-01"}',
]);
$schedule->append($attendanceScope + [
    'employee_id' => $lateId, 'effective_date' => '2040-08-01', 'timezone' => $subject['timezone'],
    'assignments' => '{"shift":{"name":"Day","details":"09:00 – 17:00"}}',
]);
$db->table('hr_attendance_sessions')->insert($attendanceScope + [
    'branch_id' => $subjectBranch, 'work_branch_id' => $subjectBranch, 'employee_id' => $lateId,
    'timezone' => $subject['timezone'], 'work_date' => $liveDate->format('Y-m-d'),
    'in_utc' => $liveDate->setTime(10, 15)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
    'out_utc' => $liveDate->setTime(12, 0)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
    'in_key' => bin2hex(random_bytes(16)),
]);
$live = $overview->build($overviewOrg, $attendanceScope,
    App\Modules\Access\Services\AdminAccess::organizationAccess($overviewActor, $overviewOrg),
    $overviewActor, ['attendance_status' => 'late', 'attendance_q' => 'Synthetic dashboard late'], $liveDate)['todayAttendance'];
$liveCounts = array_column($live['metrics'], 'count', 'label');
check(array_keys($live['measureLinks']) === [$subjectBranch]
    && str_ends_with($live['measureLinks'][$subjectBranch]['late'], "branch=$subjectBranch&days=14&attendance_status=late#today-attendance")
    && str_ends_with($live['resetList'], '?days=14#today-attendance'),
    'Branch totals link to the full authorized status list without retaining a partial employee search');
$liveRows = $live['collection']['rows'];
check($liveCounts['Tapped in'] === 1 && $liveCounts['Tapped out'] === 1 && $liveCounts['Late arrival'] === 1
    && isset($liveCounts['Awaiting Tap In'], $liveCounts['Correction pending'])
    && array_keys($live['branchLinks']) === [$subjectBranch]
    && str_contains($live['branchLinks'][$subjectBranch], "branch=$subjectBranch&days=14#today-attendance")
    && $liveRows[0]['shift'] === 'Day' && $liveRows[0]['duration'] === '1h 45m'
    && count($liveRows) === 1 && $liveRows[0]['tapIn'] === '10:15 am' && $liveRows[0]['tapOut'] === '12:00 pm'
    && $liveRows[0]['status']['badge'] === 'Tapped out · Late'
    && array_keys($live['branches']) === [$subjectBranch] && array_keys($live['branchTotals']) === [$subjectBranch]
    && $live['branchTotals'][$subjectBranch]['out'] === 1 && $live['branchTotals'][$subjectBranch]['late'] === 1,
    'Today’s attendance counts the employee once, applies the shift rules and keeps results within the manager’s branch');
$liveCards = view('App\Modules\Organizations\Views\dashboard_today_attendance', ['attendanceToday' => $live], ['saveData' => false]);
check(substr_count($liveCards, 'class="dashboard-attendance-card"') === 1
    && str_contains($liveCards, 'Synthetic dashboard late') && str_contains($liveCards, 'Tapped out · Late')
    && str_contains($liveCards, '1h 45m') && str_contains(html_entity_decode($liveCards), 'attendance_status=pending')
    && ! str_contains($liveCards, '<table'), 'Today’s attendance shows the filtered employee in a compact card');
foreach ([$subjectBranch, $subjectBranch, $subjectBranch, $subjectBranch, $otherStaff['branch_id']] as $index => $site) {
    $approvalInsert('hr_employees', $attendanceScope + [
        'branch_id' => $site, 'name' => "Scroll sample $index", 'active' => 1,
        'onboarding_profile' => '{"start_date":"2040-08-01"}',
    ]);
}
$scrollList = $overview->build($overviewOrg, $attendanceScope,
    App\Modules\Access\Services\AdminAccess::organizationAccess($overviewActor, $overviewOrg),
    $overviewActor, ['attendance_q' => 'Scroll sample', 'attendance_page' => '2'], $liveDate)['todayAttendance'];
$scrollHtml = view('App\Modules\Organizations\Views\dashboard_today_attendance', ['attendanceToday' => $scrollList], ['saveData' => false]);
check(count($scrollList['collection']['rows']) === 4 && substr_count($scrollHtml, 'class="dashboard-attendance-card"') === 4
    && ! str_contains($scrollHtml, 'Scroll sample 4') && ! str_contains($scrollHtml, 'attendance_page')
    && str_contains($scrollHtml, 'aria-label="Employee attendance" tabindex="0"')
    && $scrollList['metrics'][0]['selected'] && str_contains($scrollList['metrics'][0]['href'], 'attendance_q=Scroll+sample'),
    'The scrollable list includes all search matches in scope, even for old page bookmarks');
echo "Passed organization overview charts, branch and period filtering, and payroll and headcount authorization.\n";
