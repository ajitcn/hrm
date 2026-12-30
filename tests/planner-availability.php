<?php

declare(strict_types=1);

use App\Modules\Employees\Services\WeeklyOffPattern;
use App\Modules\Planner\Services\PlannerPresenter;
use App\Modules\Planner\Services\WorkforceAvailability;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('FCPATH', dirname(__DIR__) . '/public/');
define('ENVIRONMENT', 'development');
require dirname(__DIR__) . '/app/Config/Paths.php';
$paths = new Config\Paths();
require $paths->systemDirectory . '/Boot.php';
CodeIgniter\Boot::bootConsole($paths);
helper(['form', 'workspace_text']);

function plannerCheck(bool $ok, string $message): void
{
    if (! $ok) {
        throw new RuntimeException($message);
    }
}

$period = WorkforceAvailability::period('2028-02-01', 'month');
plannerCheck(count($period['days']) === 29 && $period['to'] === '2028-02-29', 'Leap month');
$week = WorkforceAvailability::period('2028-01-01', 'week');
plannerCheck($week['from'] === '2027-12-27' && $week['to'] === '2028-01-02', 'Week over year boundary');

$plan = ['shift' => ['name' => 'Morning'], 'weekly_off' => ['details' => WeeklyOffPattern::SATURDAY_PRESET]];
$date = $period['from'];
$data = ['period' => $period, 'plannerDate' => $date];
foreach (range(1, 8) as $id) {
    $employee = [
        'id' => $id, 'name' => "Fixture $id", 'branch_id' => $id <= 4 ? 1 : 2,
        'branch' => $id <= 4 ? 'North' : 'South', 'department' => $id % 2 ? 'IT' : 'HR',
        'departmentKey' => $id % 2 ? '11' : '12', 'plans' => array_fill_keys(array_keys($period['days']), $plan),
        'start' => $id === 8 ? '2028-02-05' : '',
    ];
    $data['plannerEmployees'][] = $employee;
}
$data['plannerEmployees'][0]['plans']['2028-02-02']['shift'] = null;
$rows = [];
foreach ([
    1 => ['leavePortion' => 'first_half', 'remotePortion' => 'second_half'],
    2 => ['remotePortion' => 'first_half'],
    3 => ['status' => 'Absent'],
    4 => ['late' => true, 'firstIn' => '09:30'],
    5 => ['holiday' => true],
    6 => ['leavePortion' => 'full'],
    7 => ['branchId' => 1, 'status' => 'Absent'],
] as $id => $facts) {
    $rows[] = $facts + ['employeeId' => $id, 'branchId' => $id <= 4 ? 1 : 2, 'date' => $date];
}
$duties = [['employee_id' => 6, 'starts_on' => '2028-01-30', 'ends_on' => '2028-02-02']];
$service = new WorkforceAvailability();
$result = $service->build($data, '', $rows, $duties);
$day = $result['calendar'][$date];
plannerCheck($day['scheduled'] === 6 && $day['available'] == 2.5 && $day['gap'] == 3.5, 'Coverage with overlapping reasons');
plannerCheck($result['groups']['branch'][1]['gap'] == 2.5 && $result['groups']['department'][11]['gap'] == 2, 'Group totals');
plannerCheck($result['calendar']['2028-02-02']['unassigned'] === 1 && $result['calendar']['2028-02-02']['gap'] == 1, 'Dated shift and field duty');
plannerCheck($result['calendar']['2028-02-12']['scheduled'] === 0 && $result['calendar']['2028-02-13']['scheduled'] === 0, 'Weekly offs');
plannerCheck(in_array('late', $result['people'][3]['tags'], true), 'Late marker');
$filtered = $service->build($data, '12', [], []);
plannerCheck(count($filtered['people']) === 3 && $filtered['calendar'][$date]['gap'] === 0, 'Restricted data and department filter');
$screen = $result + $data + [
    'plannerToday' => $date, 'plannerBranch' => 0, 'plannerBranches' => [['id' => 1, 'name' => 'North'], ['id' => 2, 'name' => 'South']],
    'limitedCoverage' => false, 'attendanceVisible' => true, 'action' => 'organization/1/planner',
];
$presenter = new PlannerPresenter();
$page = $presenter->day($screen['action'], $screen, [], 'Asia/Kolkata');
$html = view('App\Modules\Planner\Views\org_planner', $screen + $page, ['saveData' => false]);
plannerCheck(substr_count($html, 'data-weekday=') === 29 && str_contains($html, 'Short by 3.5'), 'Calendar and shortage rendering');
$gaps = $presenter->day($screen['action'], $screen, ['status' => 'gap'], 'Asia/Kolkata');
plannerCheck(count($gaps['scheduleCollection']['rows']) === 4, 'Shortage opens affected employees');
plannerCheck(str_contains($gaps['dates'][2]['href'], 'view=month&status=gap'), 'Calendar preserves filters');
echo "Passed Planner calendar, availability, rendering and shortage checks.\n";
