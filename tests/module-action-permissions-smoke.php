<?php

declare(strict_types=1);

$request->setGlobal('get', []);
$scopedBranches = new App\Modules\Organizations\Controllers\BranchesController();
$scopedMasters = new App\Modules\Organizations\Controllers\MastersController();
$scopedSettings = new App\Modules\Organizations\Controllers\SettingsController();
$scopedProjects = new App\Modules\Work\Controllers\WorkProjectsController();
$scopedTasks = new App\Modules\Work\Controllers\TeamTasksController();
$scopedRoster = new App\Modules\Planner\Controllers\ShiftRosterController();
$scopedCourses = new App\Modules\Training\Controllers\TrainingCoursesController();
$scopedAnnouncements = new App\Modules\Communications\Controllers\AnnouncementsController();
$scopedCalendar = new App\Modules\Leave\Controllers\HolidaysController();
$scopedTimesheets = new App\Modules\Work\Controllers\TeamTimesheetsController();
$scopedDocuments = new App\Modules\Employees\Controllers\EmployeeDocumentsController();
$scopedHelpdesk = new App\Modules\Helpdesk\Controllers\HelpdeskController();
$scopedExpenses = new App\Modules\Expenses\Controllers\ExpenseClaimsController();

// Exercise actual entry points with the same signed-in account as its custom role changes.
$readOnlyCases = [
    ['branches_view', $scopedBranches, 'id="branch-form"', 'save', []],
    ['masters_view', $scopedMasters, 'id="new-department"', 'save', []],
    ['settings_view', $scopedSettings, '>Save settings</button>', 'save', []],
    ['projects_view', $scopedProjects, 'id="project-new"', 'save', []],
    ['tasks_view', $scopedTasks, 'id="assign-task"', 'assign', []],
    ['roster_view', $scopedRoster, 'Edit selected day', 'assign', []],
    ['training_courses_view', $scopedCourses, 'id="training-new-course"', 'save', ['action' => 'create']],
    ['announcements_view', $scopedAnnouncements, 'id="announcement-new"', 'publish', []],
    ['holidays_view', $scopedCalendar, 'id="holiday-form"', 'save', []],
    ['timesheets_view', $scopedTimesheets, '>Approve</button>', 'review', [], [1]],
    [['employee_view', 'documents_view'], $scopedDocuments, 'id="document-form"', 'save', [], [$privateFixtureId]],
    ['helpdesk_view', $scopedHelpdesk, 'id="support-reply"', 'teamReply', [], [1]],
    ['expense_claims_view', $scopedExpenses, 'id="expense-review"', 'teamChange', ['action' => 'approve'], [1]],
];
foreach ($readOnlyCases as $case) {
    [$grant, $controller, $editor, $method, $input, $arguments] = $case + [5 => []];
    $changeGranularRole($grant);
    $controller->initController($request, service('response', null, false), service('logger'));
    $page = $controller->index($company, ...($controller === $scopedDocuments ? $arguments : []));
    check($page->getStatusCode() === 200 && ! str_contains($page->getBody(), $editor),
        $controller::class . ' opens read-only without write controls');
    $request->setGlobal('post', $input);
    check($controller->{$method}($company, ...$arguments)->getStatusCode() === 403,
        $controller::class . ' denies a direct write for View-only access');
}

$changeGranularRole('branches_create');
$request->setGlobal('post', ['name' => 'Action test branch', 'timezone' => 'Asia/Kolkata']);
$scopedBranches->save($company);
$actionBranch = $db->table('hr_branches')->where($attendanceScope + ['name' => 'Action test branch'])->get()->getRowArray();
check($actionBranch !== null, 'Branch Create permits creating a branch');
$request->setGlobal('post', ['id' => (string) $actionBranch['id'], 'name' => 'Renamed action branch', 'timezone' => 'Asia/Kolkata']);
check($scopedBranches->save($company)->getStatusCode() === 403, 'Branch Create cannot edit a branch');
$branchEdit = $request->getPost();
$changeGranularRole('branches_update');
$request->setGlobal('post', $branchEdit);
$scopedBranches->save($company);
check($db->table('hr_branches')->where('id', $actionBranch['id'])->get()->getRowArray()['name'] === 'Renamed action branch',
    'Branch Update saves changes to an existing branch');
$request->setGlobal('post', ['id' => (string) $actionBranch['id'], 'action' => 'archive']);
check($scopedBranches->save($company)->getStatusCode() === 403, 'Branch Update cannot archive a branch');

$changeGranularRole('masters_create');
$request->setGlobal('post', ['kind' => 'department', 'name' => 'Action test department']);
$scopedMasters->save($company);
$actionDepartment = $db->table('hr_org_catalog')->where($attendanceScope + ['kind' => 'department', 'name' => 'Action test department'])->get()->getRowArray();
check($actionDepartment !== null, 'Master Create permits adding a department');
$request->setGlobal('post', ['kind' => 'department', 'id' => (string) $actionDepartment['id'], 'name' => 'Changed action department']);
check($scopedMasters->save($company)->getStatusCode() === 403, 'Master Create cannot update a department');

$changeGranularRole('training_courses_create');
$request->setGlobal('post', ['action' => 'create', 'code' => 'ACTION-COURSE', 'name' => 'Action course',
    'description' => 'Synthetic course', 'validity_months' => '0', 'reason' => 'Verify standalone course creation.']);
$scopedCourses->save($company);
$actionCourse = (new App\Modules\Training\Models\TrainingCourseModel($db))->byCode($attendanceScope, 'ACTION-COURSE');
check($actionCourse !== null, 'Training course Create works without access to employee training assignments');
$request->setGlobal('post', ['action' => 'archive', 'course_id' => (string) $actionCourse['id'], 'revision' => (string) $actionCourse['revision'], 'reason' => 'Synthetic archive.']);
check($scopedCourses->save($company)->getStatusCode() === 403, 'Training course Create cannot archive a course');

$changeGranularRole('tasks_review');
$request->setGlobal('post', ['decision' => 'cancel']);
check($scopedTasks->decide($company, 1)->getStatusCode() === 403, 'Task Review cannot cancel a task');
$changeGranularRole(['employee_view', 'documents_view']);
check($scopedDocuments->download($company, $privateFixtureId, (int) $activeDocument['id'])->getStatusCode() === 403
    && $scopedDocuments->index($other, $privateFixtureId)->getStatusCode() === 403,
    'Document View cannot download private files or cross organization scope');
$request->setGlobal('post', ['action' => 'update_expiry']);
check($scopedDocuments->saveExpiring($company, $privateFixtureId)->getStatusCode() === 403,
    'Document View cannot update expiry from the queue');
$changeGranularRole(['employee_view', 'documents_create']);
$request->setGlobal('post', ['action' => 'replace']);
check($scopedDocuments->saveExpiring($company, $privateFixtureId)->getStatusCode() === 403,
    'Document Upload alone cannot replace and archive an existing record');
echo "Passed module action permissions, read-only screens, direct write denials, separate archive and cancel permissions, and private download isolation.\n";
