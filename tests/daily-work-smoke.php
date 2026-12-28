<?php

declare(strict_types=1);

// Runs after the shared smoke suite has booted CI4 and migrated the disposable database.
$admin->saveOrganization($adminId, 'branch', null, ['company_id' => $company, 'name' => 'Task fixture branch', 'timezone' => 'Asia/Kolkata']);
$workBranch = (int) $db->table('hr_branches')->where($attendanceScope + ['name' => 'Task fixture branch'])->get()->getRow()->id;
$managerInvite = $admin->invite((int) $orgAdmin->id, $company, $workBranch, 'branch_manager', 'work-manager@example.test');
$admin->accept($managerInvite, null, bin2hex(random_bytes(16)));
$taskManager = $users->findByCredentials(['email' => 'work-manager@example.test']);
$workers = [];
foreach ([$workBranch => 'one', $private => 'two'] as $branch => $suffix) {
    $email = "work-fixture-$suffix@example.test";
    check($users->save(new CodeIgniter\Shield\Entities\User([
        'email' => $email, 'password' => bin2hex(random_bytes(16)), 'active' => 1,
    ])), 'Synthetic task assignee can be created');
    $account = $users->findByCredentials(['email' => $email]);
    $db->table('hr_employees')->insert($attendanceScope + [
        'branch_id' => $branch, 'user_id' => (int) $account->id, 'name' => "Task fixture $suffix", 'active' => 1,
    ]);
    $workers[] = [$account, $attendance->employee((int) $account->id)];
}
[[$workAccount, $workEmployee], [$otherWorkAccount, $otherWorkEmployee]] = $workers;

$teamTasks = new App\Modules\Work\Controllers\TeamTasksController();
$myTasks = new App\Modules\Work\Controllers\MyTasksController();
$projectPages = new App\Modules\Work\Controllers\WorkProjectsController();
$workPlanner = new App\Modules\Planner\Controllers\PlannerController();
$workModel = new App\Modules\Work\Models\WorkTaskModel($db);
$workWorkflow = new App\Modules\Work\Services\WorkTasks($db);
$workUpdates = new App\Modules\Work\Models\WorkTaskUpdateModel($db);
$workAttendance = new App\Modules\Attendance\Controllers\Attendance();
$initWork = static function ($controller) use ($request): void {
    $controller->initController($request, service('response', null, false), service('logger'));
};
$switchCaseActor($taskManager);
$request->setGlobal('get', []);
$initWork($projectPages);
$request->setGlobal('post', ['branch_id' => (string) $workBranch, 'name' => 'Synthetic clinic opening']);
$projectPages->save($company);
$project = $db->table('hr_work_projects')->where($attendanceScope + ['branch_id' => $workBranch])->get()->getRowArray();
check($project !== null && str_contains($projectPages->index($company)->getBody(), 'id="project-new" data-record-editor'),
    'A scoped manager can create and edit projects through centered editors');
$now = new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata'));
$workDate = $now->format('Y-m-d');
$taskInput = [
    'employee_id' => (string) $workEmployee['id'], 'request_key' => bin2hex(random_bytes(16)), 'title' => 'Review opening checklist',
    'instructions' => 'Confirm the synthetic opening checklist.', 'due_on' => $workDate, 'project_id' => (string) $project['id'],
];
$request->setGlobal('post', $taskInput);
$initWork($teamTasks);
$request->setHeader('X-HRM-Form', '1');
$assignmentResponse = $formFilter->after($request, $teamTasks->assign($company));
$request->removeHeader('X-HRM-Form');
$teamTasks->assign($company);
$task = $workModel->byRequest($attendanceScope, (int) $taskManager->id, $taskInput['request_key']);
$taskId = (int) $task['id'];
check(json_decode($assignmentResponse->getBody(), true)['location'] === site_url("organization/$company/tasks/$taskId")
    && count($workUpdates->history($attendanceScope, $taskId)) === 1,
    'AJAX assignment creates one task and one history event on replay');

$foreignInput = array_replace($taskInput, [
    'employee_id' => (string) $otherWorkEmployee['id'], 'request_key' => bin2hex(random_bytes(16)),
    'title' => 'Private branch task', 'project_id' => '',
]);
$request->setGlobal('post', $foreignInput);
$teamTasks->assign($company);
check($workModel->byRequest($attendanceScope, (int) $taskManager->id, $foreignInput['request_key']) === null,
    'Branch managers cannot assign work to another branch');
$foreignTask = $workWorkflow->assign($attendanceScope, null, (int) $orgAdmin->id, $foreignInput);
$workWorkflow->progress($otherWorkEmployee, (int) $otherWorkAccount->id, $foreignTask, [
    'revision' => '1', 'status' => 'in_progress', 'note' => 'Private branch fixture progress',
]);
$foreignUpdateId = (int) $workUpdates->history($attendanceScope, $foreignTask)[0]['id'];
$request->setGlobal('get', ['status' => 'Due today']);
$teamWorkMarkup = $teamTasks->index($company)->getBody();
check(str_contains($teamWorkMarkup, 'Review opening checklist') && ! str_contains($teamWorkMarkup, 'Private branch task')
    && str_contains($teamWorkMarkup, 'id="assign-task" data-record-editor') && str_contains($teamWorkMarkup, '>1 active</span>')
    && $teamTasks->detail($company, $foreignTask)->getStatusCode() === 403,
    'Team filters and direct links follow branch scope');
$request->setGlobal('get', ['date' => $workDate, 'branch' => (string) $workBranch]);
$initWork($workPlanner);
$plannerMarkup = html_entity_decode($workPlanner->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($plannerMarkup, 'Review opening checklist') && ! str_contains($plannerMarkup, 'Private branch task')
    && str_contains($plannerMarkup, 'aria-current="date"') && str_contains($plannerMarkup, 'id="planner-schedule"'),
    'The planner shows the selected day and only tasks in the authorized branch');
$request->setGlobal('get', ['date' => $workDate, 'branch' => (string) $workBranch, 'q' => 'fixture one', 'status' => 'unassigned']);
$plannerMarkup = html_entity_decode($workPlanner->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($plannerMarkup, 'fixture+one&status=unassigned')
    && str_contains($plannerMarkup, 'Task fixture one') && str_contains($plannerMarkup, 'Review opening checklist'),
    'The planner keeps employee filters in date links and leaves that day’s authorized agenda visible');
$request->setGlobal('get', ['date' => $workDate, 'branch' => (string) $private]);
$initWork($workPlanner);
check($workPlanner->index($company)->getStatusCode() === 403, 'Planner denies a direct link to an unauthorized branch');

$switchCaseActor($workAccount);
$request->setGlobal('get', []);
$initWork($myTasks);
$myWorkMarkup = $myTasks->detail($taskId)->getBody();
check(str_contains($myWorkMarkup, 'id="task-progress" data-record-editor') && $myTasks->detail($foreignTask)->getStatusCode() === 403,
    'Employees can open only their assigned tasks');
$attendance->tapIn($workEmployee, bin2hex(random_bytes(16)), $now);
$workSession = (int) $attendance->open($workEmployee)['id'];
$outcome = 'Synthetic opening checklist reviewed and completed';
$request->setGlobal('post', ['revision' => '1', 'status' => 'completed', 'note' => $outcome]);
$myTasks->update($taskId);
$myTasks->update($taskId);
$events = $workUpdates->history($attendanceScope, $taskId);
$updateId = (int) $events[0]['id'];
check(count($events) === 2 && $events[0]['status'] === 'completed', 'Progress is recorded once and stale replays do not append events');
$workDashboard = new App\Modules\Attendance\Controllers\EmployeeDashboardController();
$initWork($workDashboard);
$workCheckoutMarkup = $workDashboard->index()->getBody();
check(str_contains($workCheckoutMarkup, 'name="task_update_ids[]" value="' . $updateId . '"')
    && ! str_contains($workCheckoutMarkup, 'name="task_update_ids[]" value="' . $foreignUpdateId . '"'),
    'Checkout only offers the active employee’s task updates');
$initWork($workAttendance);
$checkout = ['session_id' => (string) $workSession, 'request_key' => bin2hex(random_bytes(16)), 'report' => 'Checked the synthetic opening schedule.'];
$request->setGlobal('post', $checkout + ['task_update_ids' => [(string) $foreignUpdateId]]);
$workAttendance->tapOut();
check($attendance->open($workEmployee) !== null, 'An unrelated task update rolls back the entire Tap Out');
$request->setGlobal('post', $checkout + ['task_update_ids' => [(string) $updateId]]);
$request->setHeader('X-HRM-Form', '1');
$checkoutResponse = $formFilter->after($request, $workAttendance->tapOut());
$request->removeHeader('X-HRM-Form');
$workAttendance->tapOut();
$report = (new App\Modules\Work\Services\WorkReportTasks($db))->forReports($workEmployee, [$workSession], (int) $workEmployee['id']);
check($attendance->open($workEmployee) === null && count($report[$workSession]) === 1 && $report[$workSession][0]['note'] === $outcome
    && json_decode($checkoutResponse->getBody(), true)['location'] === site_url('my-attendance'),
    'Tap Out and its immutable task update post together and remain idempotent');

try {
    $workWorkflow->decide($attendanceScope, null, (int) $workAccount->id, $taskId, [
        'revision' => '2', 'decision' => 'review', 'note' => 'Attempted self review',
    ]);
    throw new RuntimeException('An employee reviewed their own task.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'different authorized manager'), 'Self-review is blocked by the work service');
}
$switchCaseActor($taskManager);
$initWork($teamTasks);
$request->setGlobal('post', ['revision' => '2', 'decision' => 'review', 'note' => 'Synthetic manager review complete']);
$teamTasks->decide($company, $taskId);
check($workModel->findVisible($attendanceScope, $taskId)['status'] === 'reviewed'
    && str_contains($teamTasks->detail($company, $taskId)->getBody(), $outcome)
    && $db->table('hr_admin_audit')->like('after_json', $outcome)->countAllResults() === 0,
    'Manager review closes the task and scoped history retains the work note outside general audit');
$reviewWorkAttendance = new App\Modules\Attendance\Controllers\AttendanceReviewController();
$initWork($reviewWorkAttendance);
$request->setGlobal('get', ['date' => $workDate, 'branch' => (string) $workBranch]);
check(str_contains($reviewWorkAttendance->index($company)->getBody(), $outcome),
    'Authorized attendance review displays the linked task outcome');
$switchCaseActor($orgAdmin);
$request->setGlobal('get', []);
echo "Passed daily work projects, assignment scope, progress, reviews, Planner, and atomic Tap Out task links.\n";
