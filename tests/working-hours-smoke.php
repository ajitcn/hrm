<?php

declare(strict_types=1);

use App\Modules\Attendance\Services\AttendanceDayStatus;
use App\Modules\Attendance\Services\AttendanceRecords;
use App\Modules\Attendance\Services\AttendanceRegisterSummary;
use App\Modules\Attendance\Services\WorkingHoursPolicy;
use App\Modules\Organizations\Services\PolicyDefaults;
use App\Modules\Payroll\Services\PayrollWeeklyOff;

$hoursPolicy = new PolicyDefaults($db);
$hoursInput = [
    'hours_mode' => 'on', 'half_day_hours' => '04:00', 'present_hours' => '08:00',
    'shift_id' => 'inherit', 'weekly_off_id' => 'inherit', 'attendance_id' => 'inherit', 'leave_id' => 'inherit',
    'late_grace_minutes' => '', 'reason' => 'Synthetic hours policy', 'effective_date' => '2040-03-02',
    'revision' => (string) $hoursPolicy->revision($attendanceScope, $dutyBranch, 'work', '2040-03-02')['id'],
];
foreach (['00:00', '08:00', '04:60', '24:00', '9:30'] as $invalidHours) {
    try {
        WorkingHoursPolicy::settings(['half_day_hours' => $invalidHours] + $hoursInput, true, []);
        throw new RuntimeException('Invalid threshold accepted');
    } catch (DomainException) {
    }
}
$hoursPolicy->save($attendanceCompany, $attendanceScope, $registerActor, $dutyBranch, 'work', $hoursInput);
$hoursPage = new App\Modules\Organizations\Controllers\PolicyDefaultsController();
$initWork($hoursPage);
$request->setGlobal('get', ['branch' => (string) $dutyBranch, 'date' => '2040-03-02']);
$hoursMarkup = html_entity_decode($hoursPage->index($company, 'work')->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($hoursMarkup, 'Minimum working hours') && str_contains($hoursMarkup, 'name="half_day_hours" value="04:00"')
    && str_contains($hoursMarkup, 'name="present_hours" value="08:00"'), 'Settings show the saved thresholds');
$request->setGlobal('get', []);
$limits = $hoursPolicy->onDate($attendanceScope, $dutyBranch, 'work', '2040-03-02')['minimum_hours'];
check(WorkingHoursPolicy::settings(['hours_mode' => 'inherit'], true, ['minimum_hours' => $limits]) === []
    && WorkingHoursPolicy::settings(['hours_mode' => 'off'], true, []) === ['minimum_hours' => null],
    'Branch inheritance and explicit opt-out remain distinct');
check($limits === ['half' => 240, 'full' => 480]
    && empty($hoursPolicy->onDate($attendanceScope, $workBranch, 'work', '2040-03-02')['minimum_hours']),
    'Effective hours apply only in the configured branch');
$dayFacts = ['label' => 'Present', 'sessions' => [['id' => 1]], 'leave' => null,
    'hoursDue' => 100, 'hoursEligible' => true, 'emergencyReport' => null];
foreach ([239 => 'Absent', 240 => 'Half-day', 479 => 'Half-day', 480 => 'Present'] as $minutes => $expected) {
    check(WorkingHoursPolicy::apply($dayFacts, $limits, $minutes, 100)['label'] === $expected, 'Inclusive hours boundary');
}
check(WorkingHoursPolicy::apply($dayFacts, $limits, 60, 99)['label'] === 'Work in progress'
    && WorkingHoursPolicy::apply($dayFacts, $limits, null, 101)['absenceUnits'] === null
    && WorkingHoursPolicy::apply(['label' => 'Correction pending'] + $dayFacts, $limits, null, 101)['label'] === 'Correction pending'
    && WorkingHoursPolicy::apply(['leave' => ['portion' => 'first_half']] + $dayFacts, $limits, 60, 101)['absenceUnits'] === 1,
    'Unfinished shifts, invalid intervals, corrections and leave are protected');
$timeFixture = $attendanceScope + ['employee_id' => $controlId, 'branch_id' => $dutyBranch] + $registerTap;
foreach ([
    ['01', '05:30', '06:30'], ['02', '05:30', '06:30'],
    ['03', '03:30', '05:30'], ['03', '06:30', '08:30'],
    ['05', '03:30', '07:30'], ['05', '08:00', '12:00'],
] as [$day, $startTime, $endTime]) {
    $approvalInsert('hr_attendance_sessions', $timeFixture + [
        'work_date' => "2040-03-$day", 'in_utc' => "2040-03-{$day}T{$startTime}:00Z",
        'out_utc' => "2040-03-{$day}T{$endTime}:00Z", 'in_key' => bin2hex(random_bytes(16)),
    ]);
}
$hoursRows = array_column(iterator_to_array($register->rows($attendanceScope, $registerBranches, $march, $presetNow, $controlId)), null, 'date');
foreach (['01' => 'Present', '02' => 'Absent', '03' => 'Half-day', '04' => 'Weekly off', '05' => 'Present'] as $day => $expected) {
    $workDate = "2040-03-$day";
    $live = (new AttendanceDayStatus($db))->evaluate($controlEmployee, $workDate, $presetNow, true);
    check($hoursRows[$workDate]['status'] === $expected && $live['label'] === $expected,
        "Daily and register threshold classification on $workDate");
}
check($hoursRows['2040-03-03']['minutes'] === 240 && $hoursRows['2040-03-05']['minutes'] === 480
    && AttendanceRegisterSummary::matches($hoursRows['2040-03-03'], 'half'), 'Split sessions exclude gaps');
$hoursSheet = static fn (string $status) => ['evidence_json' => json_encode([
    'branches' => [$dutyBranch => ['status' => $status]],
], JSON_THROW_ON_ERROR)];
$hoursService = new PayrollWeeklyOff($db);
check($hoursService->calendar($attendanceScope, $presetMonth, $presetNow, $controlId, $hoursSheet('No recorded activity'))['hours'] === [],
    'An unverified branch does not supply automatic unpaid absence');
$hourCalendar = $hoursService->calendar($attendanceScope, $presetMonth, $presetNow, $controlId, $hoursSheet('Review verified'));
$hourRules = $hourCalendar['hours'][$controlId];
check(! isset($hourRules[1]) && ! isset($hourRules[4]) && $hourRules[2]['code'] === 'absence_full'
    && $hourRules[3]['code'] === 'absence_half' && $hourRules[5]['code'] === 'paid', 'Projected payroll follows register');
$hourAllocation = $dayCalculator->allocation($presetMonth, false, $dayCalculator->applyHours([
    'mode' => 'include', 'fill' => 'outside', 'days' => [2 => 'paid', 3 => 'paid'],
], array_intersect_key($hourRules, array_flip([2, 3, 5]))));
check($hourAllocation['absence_units'] === 3 && $hourAllocation['payable_units'] === 3, 'Three days yield 1.5 payable days');
check($dayCalculator::hoursCode(['leave' => true, 'code' => 'absence_half'], 'leave_half') === 'split'
    && $dayCalculator::hoursCode(['leave' => true, 'code' => 'paid'], 'leave_half') === 'leave_half',
    'Unpaid leave and absence never consume the same half twice');
$net = AttendanceRecords::netMinutes([
    ['id' => 8, 'in_utc' => '2040-03-02T09:00:00Z', 'out_utc' => '2040-03-02T13:00:00Z'],
], [8 => [['start_utc' => '2040-03-02T10:00:00Z', 'end_utc' => '2040-03-02T10:01:00Z']]]);
check($net === 239 && WorkingHoursPolicy::apply($dayFacts, $limits, $net, 101)['label'] === 'Absent',
    'A recorded break is excluded before comparing the threshold');
echo "Passed working-hour thresholds, split sessions, daily reports and payroll allocation.\n";

$contractInput = [
    'hours_mode' => 'contract', 'present_percent' => '100', 'half_percent' => '50',
    'effective_date' => '2040-03-06',
    'revision' => (string) $hoursPolicy->revision($attendanceScope, $dutyBranch, 'work', '2040-03-06')['id'],
] + $hoursInput;
$hoursPolicy->save($attendanceCompany, $attendanceScope, $registerActor, $dutyBranch, 'work', $contractInput);
$controlEmployee['onboarding_profile'] = json_encode(['start_date' => '2040-03-01', 'contracted_hours' => '36.00']);
$db->table('hr_employees')->where($attendanceScope + ['id' => $controlId])
    ->update(['onboarding_profile' => $controlEmployee['onboarding_profile']]);
(new App\Modules\Employees\Models\EmployeeHistoryModel($db))->append(
    $controlEmployee, $registerActor, 'contracted_hours_changed', '2040-03-07', ['from' => '30.00', 'to' => '36.00']
);
foreach (['06' => '07:30', '07' => '10:30'] as $day => $endTime) {
    $approvalInsert('hr_attendance_sessions', $timeFixture + [
        'work_date' => "2040-03-$day", 'in_utc' => "2040-03-{$day}T03:30:00Z",
        'out_utc' => "2040-03-{$day}T{$endTime}:00Z", 'in_key' => bin2hex(random_bytes(16)),
    ]);
}
$contractRows = array_column(iterator_to_array($register->rows($attendanceScope, $registerBranches, $march, $presetNow, $controlId)), null, 'date');
$contractRules = $hoursService->calendar($attendanceScope, $presetMonth, $presetNow, $controlId, $hoursSheet('Review verified'))['hours'][$controlId];
foreach ([6 => ['Half-day', 300, 60, 0, 'absence_half'], 7 => ['Present', 360, 0, 60, 'paid']] as $day => [$label, $target, $shortfall, $extra, $code]) {
    $workDate = "2040-03-0$day";
    $live = (new AttendanceDayStatus($db))->evaluate($controlEmployee, $workDate, $presetNow, true);
    $expectedTime = ['target' => $target, 'worked' => $target - $shortfall + $extra, 'shortfall' => $shortfall, 'extra' => $extra];
    check($live['label'] === $label && $live['hoursComparison'] === $expectedTime
        && $contractRows[$workDate]['hoursComparison'] === $expectedTime
        && $contractRules[$day]['comparison'] === $expectedTime && $contractRules[$day]['code'] === $code,
        "Contract hours agree across reports and payroll on $workDate");
}
$contractExport = iterator_to_array((new App\Modules\Attendance\Services\AttendanceEmployeeMonthPresenter())->excelRows(
    [$contractRows['2040-03-06'], $contractRows['2040-03-07']], $presetMonth, ['q' => '', 'status' => '']
));
check($contractExport !== [] && array_slice(reset($contractExport), -3) === [660, 60, 60], 'Shortfalls and extra work are not netted');
$contractLine = (new App\Modules\Payroll\Services\PayrollAttendancePresenter($company, 1))->line(
    'test', ['name' => 'Test', 'branch' => 'Test', 'branchId' => $dutyBranch, 'joined' => null, 'draft' => false, 'checks' => []],
    ['month' => '2040-03-01', 'timezone' => 'Asia/Kolkata'], ['cycle' => 1], null, [], [], null, [],
    array_intersect_key($contractRules, [6 => true, 7 => true])
);
check(array_values($contractLine['comparison']) === ['11h 0m', '11h 0m', '1h 0m', '1h 0m'], 'Worksheet shows both variances');
$contractLimits = WorkingHoursPolicy::settings($contractInput, true, [])['minimum_hours'];
$weekPattern = App\Modules\Employees\Services\WeeklyOffPattern::SATURDAY_PRESET;
$contractDay = new DateTimeImmutable('2040-03-06');
check(App\Modules\Attendance\Services\ContractWorkday::resolve($contractLimits, 4000, $weekPattern, $contractDay)['target'] === 480
    && App\Modules\Attendance\Services\ContractWorkday::resolve($contractLimits, 4000, $weekPattern, $contractDay->modify('+7 days'))['target'] === 400,
    'Alternating Saturday changes the weekly divisor');
$missingHours = App\Modules\Attendance\Services\ContractWorkday::resolve($contractLimits, null, $weekPattern, $contractDay);
check(WorkingHoursPolicy::apply($dayFacts, $missingHours, 60, 101)['absenceUnits'] === null, 'Missing contract does not cause a deduction');
try {
    WorkingHoursPolicy::settings(['half_percent' => '100'] + $contractInput, true, []);
    throw new RuntimeException('Invalid contract percentages accepted');
} catch (DomainException) {
}
echo "Passed contracted workdays, changes, monthly export and payroll.\n";

// Same worked durations on either side of a policy change, with a second employee's own weekly pattern.
$presetEmployee['onboarding_profile'] = json_encode(['start_date' => '2024-01-01', 'contracted_hours' => '30.00']);
$db->table('hr_employees')->where($attendanceScope + ['id' => $registerEmployeeId])
    ->update(['onboarding_profile' => $presetEmployee['onboarding_profile']]);
$hourCases = [
    // Worked, target, shortfall, extra (minutes), status, payroll code
    2 => [120, 480, 360, 0, 'Absent', 'absence_full'],
    3 => [240, 480, 240, 0, 'Half-day', 'absence_half'],
    5 => [540, 480, 0, 60, 'Present', 'paid'],
    6 => [120, 360, 240, 0, 'Absent', 'absence_full'],
    7 => [240, 360, 120, 0, 'Half-day', 'absence_half'],
    8 => [540, 360, 0, 180, 'Present', 'paid'],
    9 => [360, 360, 0, 0, 'Present', 'paid'],
];
foreach ($hourCases as $day => [$worked]) {
    $date = sprintf('2040-03-%02d', $day);
    $start = new DateTimeImmutable($date . 'T03:30:00Z');
    $approvalInsert('hr_attendance_sessions', ['employee_id' => $registerEmployeeId] + $timeFixture + [
        'work_date' => $date, 'in_utc' => $start->format('Y-m-d\TH:i:s\Z'),
        'out_utc' => $start->modify("+$worked minutes")->format('Y-m-d\TH:i:s\Z'), 'in_key' => bin2hex(random_bytes(16)),
    ]);
}
$secondRows = array_column(iterator_to_array($register->rows($attendanceScope, $registerBranches, $march, $presetNow, $registerEmployeeId)), null, 'date');
$teamCalendar = $hoursService->calendar($attendanceScope, $presetMonth, $presetNow, null, $hoursSheet('Review verified'));
// Personal reports run newest first, while the team report runs oldest first.
ksort($contractRules);
ksort($teamCalendar['hours'][$controlId]);
check($teamCalendar['hours'][$controlId] === $contractRules, 'Second employee does not affect first employee');
$secondRules = array_intersect_key($teamCalendar['hours'][$registerEmployeeId], $hourCases);
foreach ($hourCases as $day => [$worked, $target, $shortfall, $extra, $status, $code]) {
    $date = sprintf('2040-03-%02d', $day);
    $actual = (new AttendanceDayStatus($db))->evaluate($presetEmployee, $date, $presetNow, true);
    $expectedTime = compact('target', 'worked', 'shortfall', 'extra');
    check($actual['label'] === $status && $actual['hoursComparison'] === $expectedTime
        && $secondRows[$date]['status'] === $status && $secondRows[$date]['hoursComparison'] === $expectedTime
        && $secondRules[$day]['code'] === $code && $secondRules[$day]['comparison'] === $expectedTime,
        "Daily report, register and payroll must agree on $date for $status");
}
$secondAllocation = $dayCalculator->allocation($presetMonth, false, $dayCalculator->applyHours([
    'mode' => 'include', 'fill' => 'outside', 'days' => [],
], $secondRules));
check($secondAllocation['payable_units'] === 8 && $secondAllocation['absence_units'] === 6,
    'Seven days with three Present, two Half-day and two Absent give four payable days');
$selectedDays = array_map(static fn (int $day): array => $secondRows[sprintf('2040-03-%02d', $day)], array_keys($hourCases));
$dailyExport = (new App\Modules\Attendance\Services\AttendanceRegisterPresenter())->excelRows($selectedDays, true);
foreach ($dailyExport as $index => $row) {
    $expected = array_values($hourCases)[$index];
    check($row[4] === $expected[4] && $row[8] === $expected[0] && array_slice($row, -3) === array_slice($expected, 1, 3),
        'Register export shows daily status, work, target, shortfall and extra minutes');
}
$secondLine = (new App\Modules\Payroll\Services\PayrollAttendancePresenter($company, 1))->line(
    'test', ['name' => 'Test', 'branch' => 'Test', 'branchId' => $dutyBranch, 'joined' => null, 'draft' => false, 'checks' => []],
    ['month' => '2040-03-01', 'timezone' => 'Asia/Kolkata'], ['cycle' => 1],
    $secondAllocation + ['state' => 'approved', 'revision' => 1], [], [], null, [], $secondRules
);
$worksheetHtml = view('App\Modules\Payroll\Views\payroll_attendance_line', ['line' => $secondLine], ['saveData' => false]);
check(array_values($secondLine['comparison']) === ['48h 0m', '36h 0m', '16h 0m', '4h 0m']
    && str_contains($worksheetHtml, 'Shortfall</dt><dd>16h 0m')
    && str_contains($worksheetHtml, 'Extra hours</dt><dd>4h 0m')
    && str_contains($worksheetHtml, 'Target 8h 0m · Extra 1h 0m')
    && str_contains($worksheetHtml, 'Target 6h 0m · Shortfall 2h 0m'),
    'Payroll renders separate shortfall and extra totals with both types of daily targets');
echo "Passed two-employee fixed and contract comparison, seven daily payroll codes and four payable days.\n";
