<?php

declare(strict_types=1);

$registerEmail = 'attendance-register@example.test';
check($users->save(new CodeIgniter\Shield\Entities\User([
    'email' => $registerEmail, 'password' => bin2hex(random_bytes(16)), 'active' => 1,
])), 'Create a synthetic attendance history account');
$registerAccount = $users->findByCredentials(['email' => $registerEmail]);
$registerEmployee = $attendanceScope + ['id' => $approvalInsert('hr_employees', $attendanceScope + [
    'branch_id' => $dutyBranch, 'user_id' => (int) $registerAccount->id, 'name' => '=Synthetic register employee', 'active' => 1,
    'onboarding_profile' => '{"start_date":"2024-01-01"}',
])];
$registerEmployeeId = (int) $registerEmployee['id'];
$registerActor = (int) $orgAdmin->id;
$registerHistory = new App\Modules\Employees\Models\EmployeeHistoryModel($db);
$registerHistory->append($registerEmployee, $registerActor, 'assignment', '2024-01-01', ['branch_id' => ['from' => null, 'to' => $workBranch]]);
$registerHistory->append($registerEmployee, $registerActor, 'assignment', '2024-01-12', ['branch_id' => ['from' => $workBranch, 'to' => $dutyBranch]]);
$registerHistory->append($registerEmployee, $registerActor, 'exited', '2024-01-16', ['reason' => 'Synthetic exit']);
$registerHistory->append($registerEmployee, $registerActor, 'rehired', '2024-01-20', ['reason' => 'Synthetic rehire']);
$registerFixture = $attendanceScope + ['employee_id' => $registerEmployeeId, 'branch_id' => $workBranch];
$approvalInsert('hr_employee_numbers', $attendanceScope + ['employee_id' => $registerEmployeeId, 'number' => '00045']);
$scheduleStore->append($attendanceScope + [
    'employee_id' => $registerEmployeeId, 'effective_date' => '2024-01-01', 'timezone' => 'Asia/Kolkata',
    'assignments' => json_encode([
        'shift' => ['name' => 'Day shift', 'details' => '09:00 – 17:00'],
        'weekly_off' => ['name' => 'Weekend', 'details' => 'Saturday, Sunday'],
    ], JSON_THROW_ON_ERROR),
]);
$approvalInsert('hr_shift_roster', $registerFixture + [
    'work_date' => '2024-01-08', 'shift_snapshot' => '{"name":"Night shift","details":"22:00 – 06:00"}',
    'revision' => 1, 'actor_id' => $registerActor, 'recorded_at' => '2024-01-01T12:00:00Z',
]);
$approvalInsert('hr_leave_holidays', $attendanceScope + [
    'branch_key' => $workBranch, 'work_date' => '2024-01-03', 'name' => 'Synthetic register holiday',
    'active_slot' => 1, 'created_at' => '2024-01-01T12:00:00Z',
]);
$approvalInsert('hr_attendance_leave_days', $registerFixture + [
    'work_date' => '2024-01-04', 'portion' => 'full', 'reference' => 'Private synthetic leave reference',
    'request_key' => bin2hex(random_bytes(16)), 'actor_id' => $registerActor, 'active_slot' => 1, 'created_at' => '2024-01-01T12:00:00Z',
]);
$registerTap = [
    'timezone' => 'Asia/Kolkata', 'open_slot' => null, 'work_report' => 'Private synthetic register work',
];
$registerSession = $approvalInsert('hr_attendance_sessions', $registerFixture + $registerTap + [
    'work_date' => '2024-01-01', 'in_utc' => '2024-01-01T03:30:00Z', 'out_utc' => '2024-01-01T11:30:00Z', 'in_key' => bin2hex(random_bytes(16)),
]);
$approvalInsert('hr_attendance_sessions', $registerFixture + $registerTap + [
    'work_date' => '2024-01-09', 'in_utc' => '2024-01-08T18:45:00Z', 'out_utc' => '2024-01-09T00:30:00Z', 'in_key' => bin2hex(random_bytes(16)),
]);
$approvalInsert('hr_attendance_corrections', $registerFixture + [
    'work_date' => '2024-01-01', 'in_utc' => '2024-01-01T03:45:00Z', 'out_utc' => '2024-01-01T11:30:00Z', 'session_id' => $registerSession,
    'status' => 'approved', 'approved_slot' => 1, 'pending_slot' => null, 'request_key' => bin2hex(random_bytes(16)), 'reason' => 'Private synthetic correction',
] + $correctionRow);
$approvalInsert('hr_attendance_corrections', $registerFixture + [
    'work_date' => '2024-01-05', 'in_utc' => '2024-01-05T03:30:00Z', 'out_utc' => '2024-01-05T11:30:00Z',
    'session_id' => null, 'status' => 'pending', 'approved_slot' => null, 'pending_slot' => 1,
    'request_key' => bin2hex(random_bytes(16)), 'reason' => 'Private synthetic unresolved correction',
] + $correctionRow);
$approvalInsert('hr_attendance_breaks', $attendanceScope + [
    'employee_id' => $registerEmployeeId, 'session_id' => $registerSession, 'start_utc' => '2024-01-01T07:30:00Z',
    'end_utc' => '2024-01-01T08:00:00Z', 'start_key' => bin2hex(random_bytes(16)), 'open_slot' => null,
]);

$register = new App\Modules\Attendance\Services\AttendanceRegister($db);
$registerBranches = array_column((new App\Modules\Attendance\Models\AttendanceMonthModel($db))->branches($attendanceScope, null), null, 'id');
$registerPeriod = ['from' => '2024-01-01', 'to' => '2024-01-31'];
$registerNow = new DateTimeImmutable('2024-02-01T00:00:00Z');
$ownDays = array_column(iterator_to_array($register->rows($attendanceScope, $registerBranches, $registerPeriod, $registerNow, $registerEmployeeId)), null, 'date');
check($ownDays['2024-01-01']['minutes'] === 435 && str_contains($ownDays['2024-01-01']['details'], 'Approved correction')
    && $ownDays['2024-01-02']['status'] === 'Absent' && $ownDays['2024-01-03']['status'] === 'Holiday'
    && $ownDays['2024-01-04']['status'] === 'On approved leave' && $ownDays['2024-01-06']['status'] === 'Weekly off'
    && $ownDays['2024-01-08']['minutes'] === 345 && $ownDays['2024-01-09']['minutes'] === null,
    'Attendance history uses corrected punches, completed breaks, overnight rosters and standard day statuses');
check($ownDays['2024-01-11']['branch'] === $registerBranches[$workBranch]['name']
    && $ownDays['2024-01-12']['branch'] === $registerBranches[$dutyBranch]['name']
    && ! isset($ownDays['2024-01-16'], $ownDays['2024-01-19']) && isset($ownDays['2024-01-20']),
    'The register uses dated branch assignments and excludes the gap after exit');

$registerPage = new App\Modules\Attendance\Controllers\AttendanceRegisterController();
$historyPage = new App\Modules\Attendance\Controllers\MyAttendanceHistoryController();
$oldBranchQuery = $registerPeriod + ['branch' => (string) $workBranch];
$newBranchQuery = $registerPeriod + ['branch' => (string) $dutyBranch];
$switchCaseActor($registerAccount);
$initWork($historyPage);
$request->setGlobal('get', $oldBranchQuery);
$historyHtml = $historyPage->index()->getBody();
check(str_contains($historyHtml, 'Attendance history') && str_contains($historyHtml, 'Approved correction')
    && str_contains($historyHtml, '435') && ! str_contains($historyHtml, 'Private synthetic')
    && str_contains($historyHtml, '<details class="filter-panel">')
    && $historyPage->export() instanceof CodeIgniter\HTTP\DownloadResponse, 'Self-service history filters and exports only the signed-in employee');
$request->setGlobal('get', $oldBranchQuery + ['view' => 'calendar']);
$personalCalendar = html_entity_decode($historyPage->index()->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($personalCalendar, 'Attendance verification summary') && str_contains($personalCalendar, 'Attendance calendar')
    && str_contains($personalCalendar, '13h 0m') && str_contains($personalCalendar, '7h 15m')
    && str_contains($personalCalendar, '<dt>Tap In</dt><dd>9:15 am</dd>') && str_contains($personalCalendar, '<dt>Tap Out</dt><dd>5:00 pm</dd>')
    && str_contains($personalCalendar, '09-01-2024, 6:00 am')
    && str_contains($personalCalendar, 'Correction pending') && str_contains($personalCalendar, 'View attendance for Fri, 05-01-2024')
    && ! str_contains($personalCalendar, 'Private synthetic'), 'Personal calendar and summary show scoped day evidence and completed time');
$request->setGlobal('get', $registerPeriod + ['branch' => (string) $private, 'employee_id' => (string) $otherWorkEmployee['id']]);
check($historyPage->export()->getStatusCode() === 403, 'An employee cannot select an unrelated branch or another employee for export');
$request->setGlobal('get', []);
$initWork($registerPage);
check($registerPage->index($company)->getStatusCode() === 403, 'Employees need attendance review access to open the HR register');

$switchCaseActor($taskManager);
$initWork($registerPage);
$request->setGlobal('get', $oldBranchQuery + ['view' => 'grid']);
$gridHtml = $registerPage->index($company)->getBody();
check(str_contains($gridHtml, 'class="month-matrix"') && str_contains($gridHtml, 'Monthly attendance')
    && ! str_contains($gridHtml, 'Private synthetic'), 'Monthly grid inherits register branch scope');
$request->setGlobal('get', $newBranchQuery);
check($registerPage->export($company)->getStatusCode() === 403 && $registerPage->index($other)->getStatusCode() === 403,
    'Team attendance filters and downloads fail closed outside the permitted branch or organization');
$request->setGlobal('get', $oldBranchQuery);
$registerHtml = $registerPage->index($company)->getBody();
check(str_contains($registerHtml, 'Attendance register') && str_contains($registerHtml, 'Download Excel')
    && ! str_contains($registerHtml, 'Private synthetic'), 'Authorized staff can view and download their branch register');
check(str_contains($registerHtml, 'attendance-register-card') && str_contains($registerHtml, '<dt>Tap In</dt>')
    && str_contains($registerHtml, '<dt>Tap Out</dt>') && str_contains($registerHtml, '<dt>Working hours</dt>'),
    'The team register shows compact punch times and readable working hours in Cards');
check(str_contains($registerHtml, 'aria-label="Attendance register months"')
    && str_contains($registerHtml, 'aria-current="page">Records</a>'),
    'The register shows month navigation and identifies the active records view');
$request->setGlobal('get', $oldBranchQuery + ['view' => 'calendar']);
$teamCalendar = html_entity_decode($registerPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($teamCalendar, 'Worked 1') && str_contains($teamCalendar, 'Leave 1')
    && str_contains($teamCalendar, 'To verify ') && str_contains($teamCalendar, 'Month-end review')
    && str_contains($teamCalendar, 'from=2024-01-05&to=2024-01-05&branch=' . $workBranch)
    && str_contains($teamCalendar, '<dt>Total work</dt><dd>7h 15m</dd>')
    && ! str_contains($teamCalendar, '<dt>Tap In</dt>'), 'HR calendar shows branch totals without mixing different employees’ tap times');
$request->setGlobal('get', $oldBranchQuery + ['view' => 'calendar', 'employee' => (string) $registerEmployeeId]);
$employeeCalendar = html_entity_decode($registerPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($employeeCalendar, '<dt>Tap Out</dt><dd>5:00 pm</dd>')
    && str_contains($employeeCalendar, 'from=2024-01-05&to=2024-01-05&branch=' . $workBranch . '&employee=' . $registerEmployeeId),
    'Employee-filtered HR calendar carries the employee and branch to the selected day');
check(str_contains($employeeCalendar, 'aria-label="Calendar status colors"')
    && str_contains($employeeCalendar, 'Needs verification · Correction pending')
    && str_contains($employeeCalendar, 'data-day-tone="success"')
    && str_contains($employeeCalendar, 'data-day-tone="danger"')
    && str_contains($employeeCalendar, 'data-day-tone="info"')
    && str_contains($employeeCalendar, 'data-day-tone="warning"'),
    'The team calendar identifies worked, absent, leave, and verification days with a legend and named evidence');
foreach (['worked' => '2024-01-01', 'absent' => '2024-01-02', 'leave' => '2024-01-04', 'review' => '2024-01-05'] as $status => $date) {
    $dayFilters = ['from' => $date, 'to' => $date, 'branch' => $workBranch, 'employee' => $registerEmployeeId, 'status' => $status];
    $filteredDayUrl = site_url("organization/$company/attendance/register") . '?' . http_build_query($dayFilters);
    check(str_contains($employeeCalendar, 'class="attendance-calendar-status-link" href="' . $filteredDayUrl . '"'),
        'Calendar status badge preserves the employee and branch on ' . $status . ' day records');
}
$branchDayQuery = http_build_query(['from' => '2024-01-04', 'to' => '2024-01-04', 'branch' => $workBranch, 'status' => 'leave']);
check(str_contains($teamCalendar, '/attendance/register?' . $branchDayQuery . '"'),
    'Branch calendar links to filtered day records without adding an employee filter');
$request->setGlobal('get', $oldBranchQuery + ['status' => 'review']);
$verificationHtml = $registerPage->index($company)->getBody();
check(str_contains($verificationHtml, 'value="review" selected') && str_contains($verificationHtml, 'Correction pending')
    && str_contains($verificationHtml, 'Show all statuses')
    && str_contains(html_entity_decode($verificationHtml, ENT_QUOTES | ENT_HTML5), 'status=review" aria-current="true"')
    && str_contains($verificationHtml, '13h 0m')
    && ! str_contains($verificationHtml, 'Approved correction') && $registerPage->export($company) instanceof CodeIgniter\HTTP\DownloadResponse,
    'Verification filters the record list and workbook while keeping period totals complete');
$request->setGlobal('get', ['from' => '2024-01-11', 'to' => '2024-01-11', 'branch' => (string) $workBranch]);
$formerBranchHtml = $registerPage->index($company)->getBody();
check(str_contains($formerBranchHtml, '=Synthetic register employee') && str_contains($formerBranchHtml, 'Absent'),
    'A branch manager sees a dated historical assignment even when no attendance evidence exists for the selected dates');

$switchCaseActor($orgAdmin);
$initWork($registerPage);
$request->setGlobal('get', ['from' => '2024-01-01', 'to' => '2024-02-01']);
check($registerPage->export($company)->getStatusCode() === 422, 'The export validates the inclusive date limit');
$request->setGlobal('get', $registerPeriod);
check($registerPage->export($company) instanceof CodeIgniter\HTTP\DownloadResponse, 'An authorized HR user can export the full filtered register');
$exportAudit = $db->table('hr_admin_audit')->where($attendanceScope + [
    'action' => 'attendance_register.exported', 'actor_id' => $registerActor,
])->orderBy('id', 'DESC')->get(1)->getRowArray();
check($exportAudit !== null && json_decode($exportAudit['after_json'], true) === $registerPeriod,
    'The export audit records approved scope and date range without attendance evidence');
$registerPresenter = new App\Modules\Attendance\Services\AttendanceRegisterPresenter();
$employeeWorkbookRows = iterator_to_array($registerPresenter->excelRows(
    $register->rows($attendanceScope, $registerBranches, $registerPeriod, $registerNow), true, '', $registerEmployeeId,
), false);
check($employeeWorkbookRows !== [] && array_unique(array_column($employeeWorkbookRows, 1)) === ['00045'],
    'Employee-filtered Excel reads from the branch-scoped register and exports only the selected employee');
$verificationRows = iterator_to_array($registerPresenter->excelRows(
    $register->rows($attendanceScope, $registerBranches, $registerPeriod, $registerNow, $registerEmployeeId), false, 'review',
), false);
check(count($verificationRows) === 1 && $verificationRows[0][0] === '2024-01-05'
    && in_array('Correction pending', $verificationRows[0], true), 'Status-filtered Excel includes the reason and excludes completed rows');
$registerWorkbook = (new App\Modules\Reports\Services\ExcelReport())->render(
    $registerPresenter->excelColumns(true), $registerPresenter->excelRows(
        $register->rows($attendanceScope, $registerBranches, $registerPeriod, $registerNow), true,
    ),
);
$registerZipPath = tempnam(WRITEPATH, 'test-register-');
file_put_contents($registerZipPath, $registerWorkbook);
$registerZip = new ZipArchive();
try {
    check($registerZip->open($registerZipPath) === true, 'The register is a valid Excel archive');
    $sheet = $registerZip->getFromName('xl/worksheets/sheet1.xml');
    check(str_contains($sheet, '<row r="33">') && str_contains($sheet, '00045')
        && preg_match('/t="inlineStr"><is><t>=Synthetic register employee<\/t>/', $sheet) === 1
        && ! str_contains($sheet, 'Private synthetic'), 'Excel includes rows beyond the first page and preserves employee numbers and text safely');
    $registerZip->close();
} finally {
    unlink($registerZipPath);
}
$request->setGlobal('get', []);
$monthlyEmployeePage = new App\Modules\Attendance\Controllers\AttendanceEmployeeMonthController();
$monthEmployeeFilter = ['month' => '2024-01', 'branch' => (string) $workBranch, 'q' => '00045'];
$request->setGlobal('get', $monthEmployeeFilter);
$initWork($monthlyEmployeePage);
$monthlyEmployeeHtml = html_entity_decode($monthlyEmployeePage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($monthlyEmployeeHtml, 'Monthly verification summary') && str_contains($monthlyEmployeeHtml, '13h 0m')
    && str_contains($monthlyEmployeeHtml, 'attendance-verification-card')
    && str_contains($monthlyEmployeeHtml, '1 to verify') && str_contains($monthlyEmployeeHtml, 'January 2024 verification')
    && str_contains($monthlyEmployeeHtml, 'branch=' . $workBranch . '&employee=' . $registerEmployeeId . '&status=review')
    && str_contains($monthlyEmployeeHtml, 'branch=' . $workBranch . '&employee=' . $registerEmployeeId . '&view=calendar'),
    'The branch-filtered monthly employee summary shows completed hours and links to the employee’s scoped evidence');
check(str_contains($monthlyEmployeeHtml, '/attendance/verification/export?month=2024-01&q=00045&branch=' . $workBranch),
    'The summary provides a download with its active month, branch and employee search');
$monthlySheet = static function (CodeIgniter\HTTP\DownloadResponse $download): string {
    ob_start();
    try {
        $download->sendBody();
        $workbook = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $file = tempnam(WRITEPATH, 'test-employee-month-');
    file_put_contents($file, $workbook);
    $zip = new ZipArchive();
    try {
        check($zip->open($file) === true, 'Monthly verification download is a valid Excel workbook');
        try {
            return $zip->getFromName('xl/worksheets/sheet1.xml');
        } finally {
            $zip->close();
        }
    } finally {
        unlink($file);
    }
};
$summaryDownload = $monthlyEmployeePage->export($company);
check($summaryDownload instanceof CodeIgniter\HTTP\DownloadResponse, 'Authorized staff can download a monthly verification workbook');
$summarySheet = $monthlySheet($summaryDownload);
check(substr_count($summarySheet, '<row ') === 2 && str_contains($summarySheet, '00045')
    && str_contains($summarySheet, '13h 0m') && str_contains($summarySheet, '<v>780</v>')
    && str_contains($summarySheet, '1 to verify') && ! str_contains($summarySheet, '<f>'),
    'Monthly verification Excel preserves exact minutes, display hours, employee number and verification status');
$monthExportAudit = $db->table('hr_admin_audit')->where($attendanceScope + [
    'action' => 'attendance_employee_verification.exported', 'branch_id' => $workBranch, 'actor_id' => $registerActor,
])->get(1)->getRowArray();
check($monthExportAudit !== null && json_decode($monthExportAudit['after_json'], true) === ['month' => '2024-01', 'search_applied' => true],
    'The download audit keeps the selected month and branch without the employee search text');

$request->setGlobal('get', $monthEmployeeFilter + ['status' => 'review']);
$initWork($monthlyEmployeePage);
$reviewSummary = html_entity_decode($monthlyEmployeePage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($reviewSummary, 'value="review" selected') && str_contains($reviewSummary, '13h 0m')
    && str_contains($reviewSummary, '/attendance/verification/export?month=2024-01&q=00045&branch=' . $workBranch . '&status=review'),
    'The verification filter preserves all working hours and reaches the Excel link');
$reviewWorkbook = $monthlySheet($monthlyEmployeePage->export($company));
check(str_contains($reviewWorkbook, '<v>780</v>') && str_contains($reviewWorkbook, '1 to verify'),
    'The verification workbook uses the selected status without excluding unflagged hours');
$request->setGlobal('get', $monthEmployeeFilter + ['status' => 'clear']);
$initWork($monthlyEmployeePage);
check(str_contains($monthlyEmployeePage->index($company)->getBody(), 'No employees match the selected filters.')
    && substr_count($monthlySheet($monthlyEmployeePage->export($company)), '<row ') === 1,
    'Employees with open flags are excluded from the clear filter in the summary and workbook');
$emptyVerification = html_entity_decode($monthlyEmployeePage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($emptyVerification, 'aria-label="Employee verification status"')
    && str_contains($emptyVerification, 'month=2024-01&q=00045&branch=' . $workBranch . '&status=clear" aria-current="page"')
    && str_contains($emptyVerification, '<span>Days to verify</span><strong class="badge badge-neutral">1</strong>'),
    'Verification shortcuts keep the current period and search and show other status counts when the chosen view is empty');

for ($index = 1; $index <= 27; $index++) {
    $approvalInsert('hr_employees', $attendanceScope + [
        'name' => "Workbook branch fixture $index", 'branch_id' => $index === 27 ? $dutyBranch : $workBranch,
        'user_id' => 8700000 + $index, 'active' => 1, 'onboarding_profile' => '{"start_date":"2024-03-01"}',
    ]);
}
$request->setGlobal('get', ['month' => '2024-03', 'branch' => (string) $workBranch, 'q' => 'Workbook branch fixture', 'page' => '2']);
$pageTwoWorkbook = $monthlySheet($monthlyEmployeePage->export($company));
check(substr_count($pageTwoWorkbook, '<row ') === 27 && str_contains($pageTwoWorkbook, '>Workbook branch fixture 26<')
    && ! str_contains($pageTwoWorkbook, '>Workbook branch fixture 27<')
    && ! str_contains($pageTwoWorkbook, 'Synthetic register employee'), 'Download ignores pagination while preserving branch and employee search filters');
$request->setGlobal('get', ['month' => 'invalid', 'branch' => (string) $workBranch]);
check($monthlyEmployeePage->export($company)->getStatusCode() === 422, 'The download requires a valid month');
$request->setGlobal('get', ['month' => '2024-01', 'branch' => (string) $dutyBranch, 'q' => '00045']);
$initWork($monthlyEmployeePage);
$newBranchEmployeeHtml = $monthlyEmployeePage->index($company)->getBody();
check(str_contains($newBranchEmployeeHtml, '=Synthetic register employee') && ! str_contains($newBranchEmployeeHtml, '13h 0m'),
    'Historical work hours stay with their recorded branch when an employee transfers');
$switchCaseActor($taskManager);
$initWork($monthlyEmployeePage);
check($monthlyEmployeePage->index($company)->getStatusCode() === 403 && $monthlyEmployeePage->export($company)->getStatusCode() === 403,
    'Branch reviewers cannot open or download another branch’s monthly verification');
$switchCaseActor($registerAccount);
$initWork($monthlyEmployeePage);
$request->setGlobal('get', []);
check($monthlyEmployeePage->index($company)->getStatusCode() === 403 && $monthlyEmployeePage->export($company)->getStatusCode() === 403,
    'Self-service does not grant employee-wide verification or downloads');

$approvalInsert('hr_attendance_sessions', $attendanceScope + ['employee_id' => $registerEmployeeId, 'branch_id' => $dutyBranch] + [
    'timezone' => 'Asia/Kolkata', 'work_date' => '2024-02-01', 'in_utc' => '2024-02-01T03:30:00Z',
    'in_key' => bin2hex(random_bytes(16)), 'open_slot' => 1, 'work_report' => '',
]);
$initWork($historyPage);
$request->setGlobal('get', ['from' => '2024-02-01', 'to' => '2024-02-01', 'view' => 'calendar']);
$openCalendar = $historyPage->index()->getBody();
check(str_contains($openCalendar, '<dt>Tap Out</dt><dd>Open</dd>') && str_contains($openCalendar, '<dt>Total work</dt><dd>—</dd>'),
    'An open session displays its Tap In while Tap Out and completed hours remain unresolved');
$switchCaseActor($orgAdmin);
$initWork($monthlyEmployeePage);
foreach (['open', 'attention'] as $status) {
    $request->setGlobal('get', ['month' => '2024-02', 'branch' => (string) $dutyBranch, 'q' => '00045', 'status' => $status]);
    $openWorkbook = $monthlySheet($monthlyEmployeePage->export($company));
    check(substr_count($openWorkbook, '<row ') === 2 && str_contains($openWorkbook, '1 open'),
        'An employee with an open session matches the open and any open flag filters');
}
$request->setGlobal('get', []);
$preset = App\Modules\Employees\Services\WeeklyOffPattern::fromInput([
    'pattern_mode' => App\Modules\Employees\Services\WeeklyOffPattern::SATURDAY_MODE,
]);
$request->setGlobal('post', [
    'kind' => 'weekly_off', 'view_kind' => 'weekly_off', 'name' => 'Synthetic selected weekend',
    'pattern_mode' => App\Modules\Employees\Services\WeeklyOffPattern::SATURDAY_MODE,
]);
$organization->save($company, 'masters');
$savedWeekend = $db->table('hr_org_catalog')->where($attendanceScope + ['name' => 'Synthetic selected weekend'])->get()->getRowArray();
check($savedWeekend !== null && $savedWeekend['details'] === $preset
    && ! isset((new App\Modules\Organizations\Services\PolicyDefaults($db))->catalog($attendanceScope)['weekly_off'][$savedWeekend['id']]),
    'The master form creates the preset and leaves it out of organization and branch defaults');
$presetMonth = new DateTimeImmutable('2040-03-01', new DateTimeZone('Asia/Kolkata'));
$verificationShift = $approvalInsert('hr_org_catalog', $attendanceScope + [
    'kind' => 'shift', 'name' => 'Synthetic weekend verification shift', 'details' => '09:00 – 17:00', 'permissions' => '[]',
]);
$sundayPattern = $approvalInsert('hr_org_catalog', $attendanceScope + [
    'kind' => 'weekly_off', 'name' => 'Synthetic Sunday-only pattern', 'details' => 'Sunday', 'permissions' => '[]',
]);
$controlEmail = 'weekly-off-control@example.test';
check($users->save(new CodeIgniter\Shield\Entities\User([
    'email' => $controlEmail, 'password' => bin2hex(random_bytes(16)), 'active' => 1,
])), 'Create the synthetic control employee account');
$controlId = $approvalInsert('hr_employees', $attendanceScope + [
    'branch_id' => $dutyBranch, 'user_id' => (int) $users->getInsertID(), 'name' => 'Weekly-off control employee',
    'onboarding_profile' => '{"start_date":"2040-03-01"}', 'active' => 1,
]);
$employeeDetails = new App\Modules\Employees\Controllers\EmployeeDetailsController();
$initWork($employeeDetails);
foreach ([$registerEmployeeId => $savedWeekend['id'], $controlId => $sundayPattern] as $personId => $patternId) {
    $request->setGlobal('post', [
        'action' => 'schedule', 'effective_date' => '2040-03-01', 'reason' => 'Synthetic monthly weekly-off verification',
        'shift_id' => (string) $verificationShift, 'weekly_off_id' => (string) $patternId,
    ]);
    $employeeDetails->save($company, $personId);
    check(session()->getFlashdata('admin_notice') === 'Dated work assignment saved.', 'Save the test assignment through the employee details endpoint');
}
$presetNow = new DateTimeImmutable('2040-04-01T00:00:00+05:30');
$march = ['from' => '2040-03-01', 'to' => '2040-03-31'];
$presetRows = array_column(iterator_to_array($register->rows($attendanceScope, $registerBranches, $march, $presetNow, $registerEmployeeId)), null, 'date');
$controlRows = array_column(iterator_to_array($register->rows($attendanceScope, $registerBranches, $march, $presetNow, $controlId)), null, 'date');
$saturdays = ['2040-03-03', '2040-03-10', '2040-03-17', '2040-03-24', '2040-03-31'];
$statuses = static fn (array $rows): array => array_map(static fn (string $date): string => $rows[$date]['status'], $saturdays);
check($statuses($presetRows) === ['Absent', 'Weekly off', 'Absent', 'Weekly off', 'Absent']
    && $statuses($controlRows) === array_fill(0, 5, 'Absent')
    && $presetRows['2040-03-25']['status'] === 'Weekly off' && $controlRows['2040-03-25']['status'] === 'Weekly off',
    'Only the assigned employee has the second and fourth Saturdays off. Both retain all Sundays off.');
$presetEmployee = $newEmployeeModel->requireInOrganization($attendanceScope, $registerEmployeeId) + ['timezone' => 'Asia/Kolkata'];
$controlEmployee = $newEmployeeModel->requireInOrganization($attendanceScope, $controlId) + ['timezone' => 'Asia/Kolkata'];
$leaveSchedule = new App\Modules\Leave\Services\LeaveSchedule($db);
$leave = $leaveSchedule->allocate($presetEmployee, '2040-03-09', '2040-03-12', 'full', $presetNow);
$controlLeave = $leaveSchedule->allocate($controlEmployee, '2040-03-09', '2040-03-12', 'full', $presetNow);
check($leave === ['2040-03-09' => 2, '2040-03-12' => 2]
    && $controlLeave === ['2040-03-09' => 2, '2040-03-10' => 2, '2040-03-12' => 2],
    'Leave counts two days for the assigned employee and three days for the Sunday-only control');
$payrollOff = (new App\Modules\Payroll\Services\PayrollWeeklyOff($db))->days($attendanceScope, $presetMonth, $presetNow);
check(array_keys($payrollOff) === [$registerEmployeeId] && array_keys($payrollOff[$registerEmployeeId]) === [4, 10, 11, 18, 24, 25],
    'Only the assigned employee supplies the special weekly-off dates to payroll');
$dayCalculator = new App\Modules\Payroll\Services\PayrollAttendanceDays();
$classified = $dayCalculator->applyWeeklyOff(['mode' => 'include', 'fill' => 'paid', 'days' => [4 => 'outside']], $payrollOff[$registerEmployeeId]);
$allocated = $dayCalculator->allocation($presetMonth, false, $classified);
check($classified['days'][4] === 'outside' && $classified['days'][10] === 'weekly_off'
    && $allocated['payable_units'] === 60 && $allocated['leave_units'] === 0 && $allocated['absence_units'] === 0,
    'Payroll preclassifies scheduled days off without unpaid deductions or overwriting outside-employment days');
echo "Passed two-employee March 2040 weekly-off verification through employee assignment, Attendance Register, leave allocation and payroll.\n";
echo "Passed attendance register and employee history, historical branches, overnight work, filters, authorization and full Excel.\n";
