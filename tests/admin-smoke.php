<?php

declare(strict_types=1);

// Run with SQLite3, or use --mysql with a disposable loopback MariaDB/MySQL instance.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(1);
}

define('FCPATH', dirname(__DIR__) . '/public/');
define('ENVIRONMENT', 'development');
ob_start();
$mysql = in_array('--mysql', $argv, true);
$testPort = 3306;
$testSchema = ':memory:';
$testUser = '';
$testPassword = '';
if ($mysql) {
    $testPort = filter_var(getenv('HRM_SMOKE_MYSQL_PORT') ?: '3306', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1024, 'max_range' => 65535]]);
    $testSchema = getenv('HRM_SMOKE_MYSQL_DATABASE') ?: '';
    $testUser = getenv('HRM_SMOKE_MYSQL_USER') ?: 'root';
    $testPassword = (string) getenv('HRM_SMOKE_MYSQL_PASSWORD');
    if ($testPort === false || preg_match('/\Ahrm_employee_smoke(?:_[a-z0-9]{1,30})?\z/', $testSchema) !== 1) {
        fwrite(STDERR, "Use a fresh disposable HRM_SMOKE_MYSQL_DATABASE named hrm_employee_smoke or hrm_employee_smoke_<suffix> and a valid local port.\n");
        exit(1);
    }
}
$_ENV = array_replace($_ENV, [
    'cache.prefix' => 'smoke' . bin2hex(random_bytes(6)),
    'database.default.DSN' => '', 'database.default.DBPrefix' => 'nr',
    'database.default.DBDriver' => $mysql ? 'MySQLi' : 'SQLite3',
    'database.default.database' => $testSchema,
    'database.default.hostname' => '127.0.0.1',
    'database.default.port' => (string) $testPort,
    'database.default.username' => $testUser, 'database.default.password' => $testPassword,
    'database.default.strictOn' => 'true',
]);

require dirname(__DIR__) . '/app/Config/Paths.php';
$paths = new Config\Paths();
require $paths->systemDirectory . '/Boot.php';
CodeIgniter\Boot::bootConsole($paths);
// DotEnv may fill blank values from the workspace file. Keep the disposable connection explicit.
config('Database')->default = array_replace(config('Database')->default, [
    'DSN' => '', 'DBPrefix' => 'nr', 'hostname' => '127.0.0.1', 'port' => $testPort,
    'username' => $testUser, 'password' => $testPassword, 'DBDriver' => $mysql ? 'MySQLi' : 'SQLite3',
    'database' => $testSchema, 'strictOn' => true, 'pConnect' => false, 'failover' => [],
]);

function check(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$db = db_connect();
if ($mysql) {
    try {
        $db->initialize();
        $connectedToTestSchema = $db->DBDriver === 'MySQLi' && $db->getDatabase() === $testSchema;
        $existingTables = $db->listTables();
    } catch (Throwable) {
        fwrite(STDERR, "Unable to connect to the disposable MySQL schema at 127.0.0.1:$testPort. Check the port, schema, and test credentials.\n");
        exit(1);
    }
    if (! $connectedToTestSchema || $existingTables !== []) {
        fwrite(STDERR, "The MySQL smoke suite requires an empty disposable schema. Use a fresh test schema for each run.\n");
        exit(1);
    }
}
check(service('migrations')->setNamespace(null)->latest(), 'All migrations must run');
if ($mysql) {
    echo 'MySQLi verification against ' . $db->getVersion() . "\n";
}
config('Encryption')->key = random_bytes(32);
$users = auth()->getProvider();
if (in_array('--monthly-login', $argv, true) || in_array('--password-recovery', $argv, true)) {
    service('session');
    session_start();
    $request = Config\Services::incomingrequest(null, false);
    Config\Services::injectMock('request', $request);
    $formFilter = new App\Filters\AjaxFormResponse();
    if (in_array('--password-recovery', $argv, true)) {
        require __DIR__ . '/password-recovery-smoke.php';
        exit(0);
    }
    require __DIR__ . '/monthly-login-smoke.php';
    exit(0);
}
check($users->save(new CodeIgniter\Shield\Entities\User([
    'email' => 'admin@example.test',
    'password' => bin2hex(random_bytes(16)),
    'active' => 1,
])), 'Administrator account must be saved');
$adminId = (int) $users->getInsertID();
$command = new App\Modules\Platform\Commands\GrantSuperAdmin(service('logger'), service('commands'));
check($command->run(['admin@example.test']) === 0, 'Administrator must receive the platform role');

$admin = new App\Modules\Organizations\Services\Administration($db);
$admin->saveOrganization($adminId, 'tenant', null, ['name' => 'New Roots']);
$tenant = (int) $db->table('hr_tenants')->get()->getRow()->id;
$admin->saveOrganization($adminId, 'company', null, [
    'tenant_id' => $tenant, 'name' => 'Clinic', 'country' => 'IN', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata',
]);
$company = (int) $db->table('hr_companies')->get()->getRow()->id;
foreach (['Allowed', 'Private'] as $name) {
    $admin->saveOrganization($adminId, 'branch', null, ['company_id' => $company, 'name' => $name, 'timezone' => 'Asia/Kolkata']);
}
[$allowed, $private] = array_map(static fn ($row) => (int) $row->id, $db->table('hr_branches')->orderBy('id')->get()->getResult());

$token = $admin->invite($adminId, $company, $allowed, 'hr', 'hr@example.test');
check($db->table('hr_invites')->get()->getRow()->token_hash === hash('sha256', $token), 'Invitation must store only the token hash');
$admin->accept($token, null, bin2hex(random_bytes(16)));
$hr = $users->findByCredentials(['email' => 'hr@example.test']);
check($hr !== null && ! App\Modules\Access\Services\AdminAccess::platform($hr), 'Invitation must create an HR account without platform access');
$db->table('hr_employees')->insert([
    'tenant_id' => $tenant, 'company_id' => $company, 'branch_id' => $allowed,
    'user_id' => $hr->id, 'name' => 'Directory Fixture',
]);
try {
    $admin->accept($token, $hr, '');
    throw new LogicException('Invitation replay was accepted.');
} catch (DomainException) {
    // Consumed tokens cannot grant access again.
}

$request = Config\Services::incomingrequest(null, false);
Config\Services::injectMock('request', $request);
$formFilter = new App\Filters\AjaxFormResponse();
require __DIR__ . '/employee-workbook-fixture.php';
if (in_array('--employee-import', $argv, true)) {
    service('session');
    session_start();
    auth('session')->login($hr);
    require __DIR__ . '/employee-import-review.php';
    exit(0);
}
$request->setMethod('POST');
$nativeRedirect = redirect()->to(site_url('login'), 303);
check($formFilter->after($request, $nativeRedirect) === null && $nativeRedirect->getStatusCode() === 303,
    'Native form submissions keep their browser redirect');
$request->setHeader('X-HRM-Form', '1');
$redirect = redirect()->to(site_url('login'), 303)->with('ajax_fixture', 'notice');
$redirect->setCookie('ajax_test', 'fixture');
$result = $formFilter->after($request, $redirect);
check($result === $redirect && $result->getStatusCode() === 200 && ! $result->hasHeader('Location')
    && json_decode($result->getBody(), true)['location'] === site_url('login')
    && $result->hasHeader('X-HRM-CSRF') && count($result->getCookies()) === 1
    && session()->getFlashdata('ajax_fixture') === 'notice',
    'AJAX writes preserve cookies and flash data when returning a redirect destination');
$denial = service('response', null, false)->setStatusCode(403)->setBody('Access denied');
check($formFilter->after($request, $denial)->getStatusCode() === 403, 'AJAX handling preserves access-denied status');
$request->removeHeader('X-HRM-Form');
$routes = service('routes')->loadRoutes();
$router = new CodeIgniter\Router\Router($routes, $request->setMethod('POST'));
$router->handle('admin/organization/company/' . $company . '/archive');
check($router->methodName() === 'archive' && $router->params() === ['company', (string) $company]
    && in_array('platform', $router->getFilters(), true), 'Organization archive requires Platform Super Admin');
$router = new CodeIgniter\Router\Router($routes, $request->setMethod('GET'));
$router->handle('workspace/branches/' . $private);
check($router->methodName() === 'branches' && in_array('session', $router->getFilters(), true), 'Branch detail requires an authenticated session');
check(ltrim($router->controllerName(), '\\') === App\Modules\Access\Controllers\AssignedBranchesController::class,
    'Existing workspace URLs must resolve to the Access module');
foreach ([
    ['GET', 'organization/' . $company . '/employees', App\Modules\Employees\Controllers\EmployeesController::class, 'index'],
    ['POST', 'organization/' . $company . '/employees', App\Modules\Employees\Controllers\EmployeesController::class, 'save'],
    ['GET', 'organization/' . $company . '/employees/future-starters', App\Modules\Employees\Controllers\EmployeeLifecycleListsController::class, 'futureStarters'],
    ['GET', 'organization/' . $company . '/employees/leavers', App\Modules\Employees\Controllers\EmployeeLifecycleListsController::class, 'leavers'],
    ['GET', 'organization/' . $company . '/employees/access-holders', App\Modules\Employees\Controllers\EmployeeRosterController::class, 'accessHolders'],
    ['POST', 'organization/' . $company . '/employees/access-holders/1', App\Modules\Employees\Controllers\EmployeeRosterController::class, 'saveAccessHolder'],
    ['POST', 'organization/' . $company . '/employees/expiring-documents/employee/1', App\Modules\Employees\Controllers\EmployeeDocumentsController::class, 'saveExpiring'],
    ['POST', 'organization/' . $company . '/employees/expiring-documents/onboarding/1', App\Modules\Employees\Controllers\EmployeeDocumentsController::class, 'saveExpiring'],
    ['GET', 'organization/' . $company . '/employees/reporting-lines', App\Modules\Employees\Controllers\EmployeeRosterController::class, 'reportingLines'],
    ['POST', 'organization/' . $company . '/employees/reporting-lines/1/manager', App\Modules\Employees\Controllers\EmployeeRosterController::class, 'saveReportingManager'],
    ['GET', 'organization/' . $company . '/employees/1/private/bank', App\Modules\Employees\Controllers\EmployeeSensitiveRecordsController::class, 'index'],
    ['POST', 'organization/' . $company . '/employees/onboarding/1/private/identity', App\Modules\Employees\Controllers\EmployeeSensitiveRecordsController::class, 'save'],
    ['POST', 'organization/' . $company . '/employees/1/private/bank/reveal', App\Modules\Employees\Controllers\EmployeeSensitiveRecordsController::class, 'reveal'],
    ['POST', 'organization/' . $company . '/employees/1/private/statutory/reveal', App\Modules\Employees\Controllers\EmployeeSensitiveRecordsController::class, 'reveal'],
    ['POST', 'organization/' . $company . '/employees/onboarding/1/private/identity/reveal', App\Modules\Employees\Controllers\EmployeeSensitiveRecordsController::class, 'reveal'],
    ['POST', 'organization/' . $company . '/employees/bulk/apply', App\Modules\Employees\Controllers\EmployeeBulkActionsController::class, 'apply'],
    ['GET', 'organization/' . $company . '/employees/probation', App\Modules\Employees\Controllers\EmployeeLifecycleListsController::class, 'probation'],
    ['GET', 'organization/' . $company . '/employees/1/probation', App\Modules\Employees\Controllers\ProbationReviewController::class, 'index'],
    ['POST', 'organization/' . $company . '/employees/1/probation', App\Modules\Employees\Controllers\ProbationReviewController::class, 'save'],
    ['POST', 'organization/' . $company . '/employees/1/deductions', App\Modules\Employees\Controllers\EmployeeDeductionDraftsController::class, 'save'],
    ['POST', 'organization/' . $company . '/employees/1/offboarding/attendance-end', App\Modules\Employees\Controllers\EmployeeOffboardingController::class, 'recordAttendanceEnd'],
    ['POST', 'organization/' . $company . '/employees/1/offboarding/assets', App\Modules\Employees\Controllers\EmployeeAssetsController::class, 'assign'],
    ['POST', 'organization/' . $company . '/employees/1/offboarding/assets/1/return', App\Modules\Employees\Controllers\EmployeeAssetsController::class, 'recordReturn'],
    ['GET', 'organization/' . $company . '/training', App\Modules\Training\Controllers\TrainingAssignmentsController::class, 'index'],
    ['POST', 'organization/' . $company . '/training/courses', App\Modules\Training\Controllers\TrainingCoursesController::class, 'save'],
    ['POST', 'organization/' . $company . '/employees/1/training/1', App\Modules\Training\Controllers\TrainingAssignmentsController::class, 'change'],
    ['GET', 'my-training/1/evidence', App\Modules\Training\Controllers\TrainingEvidenceController::class, 'mine'],
    ['POST', 'my-cases', App\Modules\Cases\Controllers\MyCasesController::class, 'submit'],
    ['GET', 'my-cases/1/evidence/2', App\Modules\Cases\Controllers\CaseEvidenceController::class, 'downloadMine'],
    ['GET', 'organization/' . $company . '/cases', App\Modules\Cases\Controllers\CaseReviewController::class, 'index'],
    ['POST', 'organization/' . $company . '/cases/1/routing', App\Modules\Cases\Controllers\CaseRoutingController::class, 'save'],
    ['POST', 'organization/' . $company . '/cases/1/evidence', App\Modules\Cases\Controllers\CaseEvidenceController::class, 'uploadForReview'],
    ['GET', 'organization/' . $company . '/employees/onboarding/1/documents', App\Modules\Employees\Controllers\EmployeeDocumentsController::class, 'index'],
    ['POST', 'organization/' . $company . '/employees/onboarding/1/documents', App\Modules\Employees\Controllers\EmployeeDocumentsController::class, 'save'],
    ['GET', 'organization/' . $company . '/attendance/export', App\Modules\Attendance\Controllers\AttendanceReviewController::class, 'export'],
    ['GET', 'organization/' . $company . '/planner', App\Modules\Planner\Controllers\PlannerController::class, 'index'],
    ['POST', 'organization/' . $company . '/roles', App\Modules\Organizations\Controllers\RolesController::class, 'save'],
    ['GET', 'organization/' . $company . '/settings/defaults', App\Modules\Organizations\Controllers\PolicyDefaultsController::class, 'index'],
    ['POST', 'organization/' . $company . '/settings/defaults', App\Modules\Organizations\Controllers\PolicyDefaultsController::class, 'save'],
    ['GET', 'organization/' . $company . '/settings/defaults/leave', App\Modules\Organizations\Controllers\PolicyDefaultsController::class, 'index'],
    ['POST', 'organization/' . $company . '/settings/defaults/work', App\Modules\Organizations\Controllers\PolicyDefaultsController::class, 'save'],
    ['GET', 'organization/' . $company . '/masters/departments', App\Modules\Organizations\Controllers\MastersController::class, 'index'],
    ['GET', 'organization/' . $company . '/branches/new', App\Modules\Organizations\Controllers\BranchesController::class, 'create'],
    ['GET', 'admin', App\Modules\Platform\Controllers\DashboardController::class, 'overview'],
    ['GET', 'admin/tenants', App\Modules\Platform\Controllers\OrganizationsController::class, 'tenants'],
    ['POST', 'admin/access/invite', App\Modules\Platform\Controllers\AdministratorsController::class, 'invite'],
    ['GET', 'admin/audit', App\Modules\Platform\Controllers\AuditController::class, 'audit'],
    ['GET', '/', App\Modules\Attendance\Controllers\HomeController::class, 'home'],
    ['GET', 'my-attendance', App\Modules\Attendance\Controllers\EmployeeDashboardController::class, 'index'],
    ['POST', 'attendance/in', App\Modules\Attendance\Controllers\Attendance::class, 'tapIn'],
    ['POST', 'attendance/out', App\Modules\Attendance\Controllers\Attendance::class, 'tapOut'],
    ['POST', 'my-attendance/corrections', App\Modules\Attendance\Controllers\EmployeeCorrectionsController::class, 'submit'],
    ['POST', 'organization/' . $company . '/attendance/corrections', App\Modules\Attendance\Controllers\CorrectionReviewController::class, 'decide'],
    ['GET', 'organization/' . $company . '/attendance/daily', App\Modules\Attendance\Controllers\DailyAttendanceController::class, 'index'],
    ['GET', 'my-leave', App\Modules\Leave\Controllers\MyLeaveController::class, 'index'],
    ['POST', 'organization/' . $company . '/leave', App\Modules\Leave\Controllers\LeaveInboxController::class, 'decide'],
    ['POST', 'organization/' . $company . '/leave/holidays', App\Modules\Leave\Controllers\HolidaysController::class, 'save'],
    ['GET', 'organization/' . $company . '/leave/rules', App\Modules\Leave\Controllers\LeaveRulesController::class, 'index'],
    ['POST', 'organization/' . $company . '/leave/credits', App\Modules\Leave\Controllers\LeaveCreditsController::class, 'save'],
    ['POST', 'organization/' . $company . '/leave/routing', App\Modules\Leave\Controllers\LeaveRoutingController::class, 'save'],
] as [$httpMethod, $url, $controllerClass, $method]) {
    $router = new CodeIgniter\Router\Router($routes, $request->setMethod($httpMethod));
    $router->handle($url);
    check(ltrim($router->controllerName(), '\\') === $controllerClass
        && $router->methodName() === $method && in_array('session', $router->getFilters(), true),
        'Feature routes must resolve to their controller with session protection');
}
$clockRoutes = $routes->getRoutes('POST');
check(! isset($clockRoutes['attendance/break/start']) && ! isset($clockRoutes['attendance/break/end'])
    && ! isset($clockRoutes['attendance/emergency/out']), 'Break and emergency clock endpoints are retired');
check(str_contains(view(config('Auth')->views['action_email_2fa'], ['user' => $hr]), 'Send code')
    && str_contains(view(config('Auth')->views['action_email_2fa_verify']), 'Verify and sign in'),
    'Shield must render the verification views from the Access module');
service('session');
session_start();
auth('session')->login($hr);
$response = service('response');
$invitationPage = new App\Modules\Access\Controllers\InvitationController();
$invitationPage->initController($request, service('response', null, false), service('logger'));
$signedInInvitation = $invitationPage->invitation();
check($signedInInvitation->getStatusCode() === 200
    && str_contains($signedInInvitation->getBody(), 'invitation-panel')
    && str_contains($signedInInvitation->getBody(), 'name="code"')
    && ! str_contains($signedInInvitation->getBody(), 'name="password"'),
    'Signed-in users can open the invitation page in the workspace');
$filter = new App\Modules\Platform\Filters\PlatformAdmin();
check($filter->before($request)?->getStatusCode() === 403, 'HR must not access platform routes');
$workspace = new App\Modules\Access\Controllers\AssignedBranchesController();
$workspace->initController($request, $response, service('logger'));
$branches = $workspace->branches()->getBody();
check(str_contains($branches, 'Allowed') && ! str_contains($branches, 'Private'), 'Workspace must list only authorized branches');
check(str_contains($branches, 'data-workspace-scope="self-service"') && str_contains($branches, 'class="workspace-nav"')
    && ! str_contains(html_entity_decode($branches), 'aria-label="Organization admins"'), 'Self-service uses the shared menu without platform links');
check($workspace->branches($private)->getStatusCode() === 404, 'Direct request to unassigned branch must fail');
auth()->logout();
$invitationPage->initController($request, service('response', null, false), service('logger'));
$publicInvitation = $invitationPage->invitation();
check($publicInvitation->getStatusCode() === 200
    && str_contains($publicInvitation->getBody(), 'class="auth-shell"')
    && str_contains($publicInvitation->getBody(), 'name="code"')
    && str_contains($publicInvitation->getBody(), 'name="password"')
    && str_contains($publicInvitation->getBody(), 'name="' . csrf_token() . '"')
    && str_contains($publicInvitation->getHeaderLine('Cache-Control'), 'no-store'),
    'Signed-out users can open the invitation page with the Access layout and protected form');

$adminUser = $users->findById($adminId);
auth('session')->login($adminUser);
check($filter->before($request) === null, 'Super Admin must pass the platform filter');
$platformControllers = [
    'overview' => new App\Modules\Platform\Controllers\DashboardController(),
    'organization' => new App\Modules\Platform\Controllers\OrganizationsController(),
    'access' => new App\Modules\Platform\Controllers\AdministratorsController(),
    'audit' => new App\Modules\Platform\Controllers\AuditController(),
];
foreach ($platformControllers as $controller) {
    $controller->initController($request, $response, service('logger'));
}
foreach (['overview' => 'Recent activity', 'organization' => 'Add organization',
    'access' => 'Invite an organization admin', 'audit' => 'Administration changes'] as $method => $expected) {
    check(str_contains($platformControllers[$method]->{$method}()->getBody(), $expected), 'The ' . $method . ' page must render');
}
$request->setGlobal('get', ['q' => 'company created']);
$filteredPlatformAudit = $platformControllers['audit']->audit()->getBody();
check(str_contains($filteredPlatformAudit, 'Company created') && ! str_contains($filteredPlatformAudit, 'Tenant created')
    && str_contains($filteredPlatformAudit, '1 active'), 'Platform audit filters scoped events by action and reports the active count');
$request->setGlobal('get', ['from' => '9998-01-01']);
check(str_contains($platformControllers['audit']->audit()->getBody(), 'No administration activity matches these filters.'),
    'Platform audit applies the UTC date range');
$request->setGlobal('get', []);
$platformMenu = $platformControllers['overview']->overview()->getBody();
check(str_contains($platformMenu, 'data-workspace-scope="platform"') && str_contains($platformMenu, 'class="workspace-nav"')
    && str_contains(html_entity_decode($platformMenu), 'aria-label="Organization admins"'), 'Platform administration uses the shared grouped menu');
check(str_contains($platformMenu, 'aria-label="Platform totals"') && str_contains($platformMenu, 'Recent organizations')
    && str_contains($platformMenu, 'id="platform-activity-heading"') && ! str_contains($platformMenu, '<pre>'),
    'The platform dashboard summarizes organization and access activity without exposing audit payloads');
$platformDirectory = html_entity_decode($platformControllers['organization']->organization()->getBody());
check(str_contains($platformDirectory, 'class="record-toolbar"') && str_contains($platformDirectory, 'href="#company-form" data-editor-trigger'),
    'Platform administrators see the shared directory toolbar and Add organization editor');
check(str_contains($platformDirectory, 'class="action-popup-menu"')
    && str_contains($platformDirectory, 'href="#organization-status-' . $company . '" data-editor-trigger')
    && str_contains($platformDirectory, 'id="organization-status-' . $company . '" data-record-editor'),
    'The platform organization popup links to a separate archive confirmation editor');

$admin->saveOrganization($adminId, 'company', $company, ['archived_at' => App\Modules\Organizations\Services\Administration::now()]);
check(App\Modules\Access\Services\AdminAccess::branches((int) $hr->id)->countAllResults() === 0, 'Archiving must suspend branch access');
$admin->saveOrganization($adminId, 'company', $company, ['archived_at' => null]);
check(App\Modules\Access\Services\AdminAccess::branches((int) $hr->id)->countAllResults() === 1, 'Restoring must reinstate an active grant');
$grant = (int) $db->table('hr_access_grants')->get()->getRow()->id;
$admin->revoke($adminId, 'hr_access_grants', $grant);
check(App\Modules\Access\Services\AdminAccess::branches((int) $hr->id)->countAllResults() === 0, 'Revoking must remove branch access');
check($db->table('hr_admin_audit')->countAllResults() === 10, 'All administration changes must be recorded');
echo "Passed Super Admin setup, screen rendering, invitation, branch isolation, revocation and audit.\n";

$request->setGlobal('post', ['email' => 'org-admin@example.test', 'company_id' => (string) $company, 'role' => 'hr']);
$platformControllers['access']->invite();
$invite = session()->getFlashdata('invite_code');
check(is_string($invite), 'Platform workflow must issue an organization administrator invitation');
$admin->accept($invite, null, bin2hex(random_bytes(16)));
$orgAdmin = $users->findByCredentials(['email' => 'org-admin@example.test']);
check(! App\Modules\Access\Services\AdminAccess::platform($orgAdmin), 'Organization admin must not be a platform administrator');
$platformAccess = $platformControllers['access'];
$platformSearchEmail = 'older-platform-invite@example.test';
$inviteFixture = ['tenant_id' => $tenant, 'company_id' => $company, 'branch_id' => null, 'role' => 'org_admin',
    'created_by' => $adminId, 'expires_at' => gmdate('Y-m-d\TH:i:s\Z', time() + 86400)];
$db->table('hr_invites')->insert($inviteFixture + ['email' => $platformSearchEmail, 'token_hash' => bin2hex(random_bytes(32))]);
$filteredInviteId = (int) $db->insertID();
for ($index = 1; $index <= 25; $index++) {
    $db->table('hr_invites')->insert($inviteFixture + [
        'email' => "platform-list-$index@example.test", 'token_hash' => bin2hex(random_bytes(32)),
    ]);
}
$platformOverview = (new App\Modules\Platform\Models\PlatformReadModel($db))->overview();
check($platformOverview['grantCount'] === 1 && $platformOverview['pendingCount'] === 26
    && count($platformOverview['pendingInvitations']) === 5
    && $platformOverview['pendingInvitations'][0]['email'] === $platformSearchEmail,
    'Dashboard counts active organization admin grants and pending invitations while capping the preview');
$platformDashboard = html_entity_decode($platformControllers['overview']->overview()->getBody());
check(str_contains($platformDashboard, '/admin/access?view=grants&status=Granted')
    && str_contains($platformDashboard, '/admin/access?status=Pending&q=older-platform-invite%40example.test')
    && str_contains($platformDashboard, '/admin/organization?kind=company&id=' . $company . '#company-form'),
    'Dashboard metric and record links open filtered access and organization details');
$request->setGlobal('get', ['status' => 'Pending', 'q' => 'older-platform-invite']);
$platformInvitations = html_entity_decode($platformAccess->access()->getBody());
check(str_contains($platformInvitations, 'data-org-record-list="platform-invitations" data-responsive-rows')
    && str_contains($platformInvitations, $platformSearchEmail) && ! str_contains($platformInvitations, 'platform-list-25@example.test')
    && str_contains($platformInvitations, 'id="platform-access-invite-' . $filteredInviteId . '" data-record-editor')
    && str_contains($platformInvitations, 'class="access-record-card"'),
    'Platform invitation search reaches rows beyond the first page and renders list, cards and confirmation');
$request->setGlobal('get', ['view' => 'grants', 'q' => 'ORG-ADMIN', 'status' => 'Granted']);
$platformGrants = html_entity_decode($platformAccess->access()->getBody());
check(str_contains($platformGrants, 'data-org-record-list="platform-grants" data-responsive-rows')
    && str_contains($platformGrants, 'org-admin@example.test') && str_contains($platformGrants, 'data-status-tone="success"'),
    'Platform grants have bookmarkable search, status and a separate collection');
$request->setGlobal('post', ['return_view' => 'invitations', 'return_q' => 'older-platform-invite', 'return_status' => 'Pending', 'return_page' => '1']);
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
$cancelPlatformInvite = $formFilter->after($request, $platformAccess->revoke('invite', $filteredInviteId));
$request->removeHeader('X-HRM-Form');
check(json_decode($cancelPlatformInvite->getBody(), true)['location']
    === site_url('admin/access') . '?q=older-platform-invite&status=Pending'
    && $db->table('hr_invites')->where('id', $filteredInviteId)->get()->getRowArray()['revoked_at'] !== null,
    'Platform access confirmation uses shared AJAX and returns to the filtered list');
check((new App\Modules\Platform\Models\PlatformReadModel($db))->overview()['pendingCount'] === 25,
    'The dashboard excludes canceled invitations from its pending count');
$request->setGlobal('get', []);
$request->setGlobal('post', []);
$admin->saveOrganization($adminId, 'company', null, [
    'tenant_id' => $tenant, 'name' => 'Second organization', 'country' => 'IN', 'currency' => 'INR', 'timezone' => 'Asia/Kolkata',
]);
$other = (int) $db->table('hr_companies')->where('name', 'Second organization')->get()->getRow()->id;
$admin->saveOrganization($adminId, 'branch', null, ['company_id' => $other, 'name' => 'Other branch', 'timezone' => 'Asia/Kolkata']);
$otherBranch = (int) $db->table('hr_branches')->where('company_id', $other)->get()->getRow()->id;
auth()->logout();
auth('session')->login($orgAdmin);
$organization = new class {
    private array $controllers = [];
    public function initController($request, $response, $logger): void
    {
        foreach ([
            'organization' => new App\Modules\Organizations\Controllers\Organization(),
            'employees' => new App\Modules\Employees\Controllers\EmployeesController(),
            'attendance' => new App\Modules\Attendance\Controllers\AttendanceReviewController(),
            'leave' => new App\Modules\Leave\Controllers\LeaveInboxController(),
            'planner' => new App\Modules\Planner\Controllers\PlannerController(),
            'branches' => new App\Modules\Organizations\Controllers\BranchesController(),
            'users' => new App\Modules\Organizations\Controllers\UsersController(),
            'masters' => new App\Modules\Organizations\Controllers\MastersController(),
            'roles' => new App\Modules\Organizations\Controllers\RolesController(),
            'settings' => new App\Modules\Organizations\Controllers\SettingsController(),
            'audit' => new App\Modules\Organizations\Controllers\AccessAuditController(),
        ] as $key => $controller) {
            $controller->initController($request, $response, $logger);
            $this->controllers[$key] = $controller;
        }
    }
    public function section(int $id, string $section)
    {
        if (isset($this->controllers[$section])) {
            return $this->controllers[$section]->index($id);
        }
        return $this->controllers['organization']->{$section}($id);
    }
    public function save(int $id, string $section)
    {
        return $this->controllers[$section]->save($id);
    }
};
$organization->initController($request, service('response', null, false), service('logger'));
$branchPages = new App\Modules\Organizations\Controllers\BranchesController();
$branchPages->initController($request, service('response', null, false), service('logger'));
$branchCreate = $branchPages->create($company)->getBody();
check(str_contains($branchCreate, '<h1>Add branch</h1>') && str_contains($branchCreate, 'name="origin"')
    && ! str_contains($branchCreate, 'data-org-record-list="branches"'), 'Add branch is a dedicated page');
check($branchPages->create($other)->getStatusCode() === 403, 'The branch creation page is organization-scoped');
$defaultPages = new App\Modules\Organizations\Controllers\PolicyDefaultsController();
$defaultPages->initController($request, service('response', null, false), service('logger'));
check(str_contains($defaultPages->index($company, 'work')->getBody(), '<h1>Work defaults</h1>')
    && str_contains($defaultPages->index($company, 'leave')->getBody(), '<h1>Leave defaults</h1>'),
    'Work and leave defaults have separate menu pages');
$masterPages = new App\Modules\Organizations\Controllers\MastersController();
$masterPages->initController($request, service('response', null, false), service('logger'));
$departmentPage = $masterPages->index($company, 'departments')->getBody();
check(str_contains($departmentPage, '<h1>Departments</h1>') && str_contains($departmentPage, 'id="new-department"')
    && ! str_contains($departmentPage, 'id="new-designation"'), 'Master pages show only the selected catalog');
$menuNavigation = (new App\Modules\Organizations\Services\OrganizationNavigation())->forOrganization(
    $company,
    App\Modules\Access\Services\AdminAccess::organizationPermissions((int) $orgAdmin->id, ['id' => $company, 'tenant_id' => $tenant]),
    'overview',
);
$menuLinks = $menuNavigation['people'];
foreach (array_merge($menuNavigation['configuration'], $menuNavigation['peopleGroups']) as $menuGroup) {
    foreach ($menuGroup['sections'] as $submenu) {
        array_push($menuLinks, ...$submenu['links']);
    }
}
$menuUrls = array_column($menuLinks, 'url');
check(count($menuUrls) >= 20 && count($menuUrls) === count(array_unique($menuUrls))
    && count($menuUrls) === count(array_unique(array_map(static fn (string $url): string => parse_url($url, PHP_URL_PATH), $menuUrls))),
    'Organization sidebar links lead to distinct pages');
$payrollMenu = (new App\Modules\Organizations\Services\OrganizationNavigation())->forOrganization(
    $company, ['employees', 'payroll_inputs'], 'payroll-preparation',
);
$payrollGroup = array_column($payrollMenu['peopleGroups'], null, 'label')['Payroll & Salary'];
check($payrollGroup['open'] && $payrollGroup['sections'][0]['links'][2]['current']
    && array_column($payrollGroup['sections'][0]['links'], 'label') === ['Payroll Dashboard', 'Employee Salaries', 'Process Payroll', 'Payroll Settings']
    && ! in_array(site_url("organization/$company/branches/new"), $menuUrls, true),
    'Payroll opens on its current page with permitted links, and branch creation belongs to the Branch directory action');
foreach (App\Modules\Organizations\Controllers\Organization::SECTIONS as $section => $label) {
    check($organization->section($company, $section)->getStatusCode() === 200, "Organization admin can load $label");
}
$overview = $organization->section($company, 'overview')->getBody();
check(str_contains($overview, '<strong>2</strong>') && str_contains($overview, 'Active branches')
    && ! str_contains($overview, 'Second organization'), 'Overview must show only the selected organization');
check(str_contains($overview, 'data-workspace-scope=') && str_contains($overview, 'aria-label="Configuration"')
    && str_contains($overview, 'aria-label="Branches"') && str_contains($overview, 'aria-label="Organization"')
    && str_contains($overview, 'aria-label="Settings"'), 'Organization pages expose the grouped workspace navigation');
$navigation = (new App\Modules\Organizations\Services\OrganizationNavigation())->forOrganization($company, ['settings'], 'settings');
check(array_column($navigation['configuration'], 'label') === ['Settings']
    && array_column(array_merge(...array_column($navigation['configuration'][0]['sections'], 'links')), 'label') === ['General settings', 'Work defaults']
    && $navigation['configuration'][0]['open'], 'Configuration navigation shows only the panels covered by the current permission');
$navigation = (new App\Modules\Organizations\Services\OrganizationNavigation())->forOrganization(
    $company, ['settings', 'masters', 'leave', 'leave_manage'], 'leave-rules',
);
$settingsGroup = array_column($navigation['configuration'], null, 'label')['Settings'];
check($settingsGroup['open'] && array_column($settingsGroup['sections'], 'heading') === ['', 'Work', 'Leave']
    && $navigation['title'] === 'Leave rules', 'Settings groups related submenu items and keeps the active child');
$onboardingLink = esc(site_url('organization/' . $company . '/employees') . '#record-form', 'attr');
check(str_contains($overview, $onboardingLink), 'Overview must link to onboarding in the selected organization');
check($organization->section($other, 'employees')->getStatusCode() === 403, 'Cross-organization read must be denied');
check($organization->save($other, 'branches')->getStatusCode() === 403, 'Cross-organization write must be denied');
$request->setGlobal('post', ['action' => 'salary-details', 'id' => '1', 'salary_month' => '2026-01', 'monthly_salary' => '30000']);
check($organization->save($other, 'employees')->getStatusCode() === 403, 'Salary writes require access to the organization');
$organization->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('post', ['id' => (string) $otherBranch, 'name' => 'Wrong branch', 'timezone' => 'Asia/Kolkata']);
$organization->save($company, 'branches');
check($db->table('hr_branches')->where('id', $otherBranch)->get()->getRow()->name === 'Other branch', 'Scope must also apply to child IDs');
$request->setGlobal('post', ['name' => 'Operations', 'kind' => 'department']);
$organization->save($company, 'masters');
$department = (int) $db->table('hr_org_catalog')->where(['company_id' => $company, 'kind' => 'department'])->get()->getRow()->id;
$request->setGlobal('post', ['name' => 'Supervisor', 'kind' => 'designation']);
$organization->save($company, 'masters');
$designation = (int) $db->table('hr_org_catalog')->where(['company_id' => $company, 'kind' => 'designation'])->get()->getRow()->id;
$request->setGlobal('post', ['kind' => 'shift', 'name' => 'Overnight shift', 'start_time' => '22:00', 'end_time' => '06:00']);
$organization->save($company, 'masters');
check(! $db->table('hr_org_catalog')->where(['company_id' => $company, 'kind' => 'shift'])->countAllResults(),
    'The shift editor rejects hours that cross midnight');
$assignments = [];
foreach ([
    'shift' => ['start_time' => '09:00', 'end_time' => '17:00'],
    'weekly_off' => ['days' => ['Saturday', 'Sunday']],
    'attendance' => ['rules' => 'Review missed taps'],
    'leave' => ['rules' => 'Manager review'],
] as $kind => $fields) {
    $request->setGlobal('post', $fields + ['kind' => $kind, 'name' => 'Example ' . $kind]);
    $organization->save($company, 'masters');
    $master = $db->table('hr_org_catalog')->where(['company_id' => $company, 'kind' => $kind])->get()->getRow();
    check($master !== null && $master->details !== '', 'Save master details for ' . $kind);
    $assignments[$kind . '_id'] = (string) $master->id;
}
check(str_contains($organization->section($company, 'masters')->getBody(), 'on the same day'), 'Shift setup explains the same-day rule');
$request->setGlobal('post', ['name' => 'Invalid assignment', 'email' => 'invalid@example.test',
    'branch_id' => (string) $allowed, 'shift_id' => $assignments['leave_id']]);
$organization->save($company, 'employees');
check(! $db->table('hr_employee_onboarding')->where('email', 'invalid@example.test')->countAllResults(), 'Reject incorrect master types');
$request->setGlobal('post', ['email' => 'staff@example.test', 'role' => 'employee', 'branch_id' => (string) $allowed]);
$organization->save($company, 'users');
check($db->table('hr_invites')->where('email', 'staff@example.test')->countAllResults() === 0, 'Employee cannot be invited without details');
$month = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->modify('first day of next month')->format('Y-m');
$request->setGlobal('post', ['timezone' => 'Asia/Kolkata', 'employee_number_prefix' => 'nr-', 'default_contracted_hours' => '37.5']);
$organization->save($company, 'settings');
check($db->table('hr_companies')->where('id', $company)->get()->getRow()->employee_number_prefix === 'NR-',
    'Organization settings save an optional normalized employee number prefix');
check((int) $db->table('hr_companies')->where('id', $company)->get()->getRow()->default_contracted_hours_hundredths === 3750,
    'Organization contracted hours keep exact decimal precision');
$request->setGlobal('post', ['timezone' => 'Asia/Kolkata', 'default_contracted_hours' => '168.01']);
$organization->save($company, 'settings');
$scopedSettings = new App\Modules\Organizations\Controllers\SettingsController();
$scopedSettings->initController($request, service('response', null, false), service('logger'));
check((int) $db->table('hr_companies')->where('id', $company)->get()->getRow()->default_contracted_hours_hundredths === 3750
    && $scopedSettings->save($other)->getStatusCode() === 403,
    'Invalid settings and cross-organization updates preserve the configured contracted hours');
$newEmployee = ['first_name' => 'New', 'last_name' => 'employee', 'email' => 'staff@example.test', 'branch_id' => (string) $allowed,
    'department_id' => (string) $department, 'designation_id' => (string) $designation, 'monthly_salary' => '29000.12',
    'employee_number' => '0017', 'contracted_hours' => '12'];
$request->setGlobal('post', $newEmployee);
$organization->save($company, 'employees');
check($db->table('hr_employee_onboarding')->where('email', 'staff@example.test')->countAllResults() === 0,
    'Incomplete salary details must not create an onboarding record');
$request->setGlobal('post', $newEmployee + ['salary_month' => $month, 'phone' => '+91 98765-43210']);
$organization->save($company, 'employees');
$draft = $db->table('hr_employee_onboarding')->where('email', 'staff@example.test')->get()->getRowArray();
check($draft !== null && $draft['employee_id'] === null, 'Save employee details before provisioning an account');
$request->setGlobal('post', ['first_name' => 'Duplicate', 'last_name' => 'Mobile', 'email' => 'duplicate-mobile@example.test',
    'branch_id' => (string) $allowed, 'phone' => '09876543210']);
$organization->save($company, 'employees');
check(!$db->table('hr_employee_onboarding')->where('email', 'duplicate-mobile@example.test')->countAllResults(),
    'Pending hires reserve mobile numbers across local and international formats');
$request->setGlobal('post', ['first_name' => 'Duplicate', 'last_name' => 'Email', 'email' => ' HR@EXAMPLE.TEST ',
    'branch_id' => (string) $allowed]);
$organization->save($company, 'employees');
check(!$db->table('hr_employee_onboarding')->where('email', 'hr@example.test')->countAllResults(),
    'A linked employee login cannot be reused for a pending hire');
$contactScope = ['tenant_id' => $tenant, 'company_id' => $company, 'branch_id' => $private];
$contacts = new App\Modules\Employees\Services\EmployeeContacts($db, $contactScope);
foreach ([['STAFF@example.test', ''], ['', '9876543210'], ['', '00919876543210']] as [$emailCheck, $phoneCheck]) {
    try {
        $contacts->reserve($emailCheck, $phoneCheck);
        throw new LogicException('Duplicate contact accepted across branches.');
    } catch (DomainException $error) {
        check(str_contains($error->getMessage(), 'already used'), 'Explain the duplicate without naming the employee');
    }
}
(new App\Modules\Employees\Services\EmployeeContacts($db, $contactScope, draftId: (int) $draft['id']))
    ->reserve('staff@example.test', '9876543210');
check(json_decode($draft['onboarding_profile'], true)['contracted_hours'] === '37.50',
    'New employees inherit configured hours even when an employee submission tries to supply its own hours');
check($db->table('hr_employee_numbers')->where('onboarding_id', $draft['id'])->get()->getRow()->number === 'NR-0017',
    'The employee number keeps leading zeros and applies the configured prefix');
$request->setGlobal('post', ['name' => 'Duplicate number', 'email' => 'duplicate-number@example.test',
    'branch_id' => (string) $allowed, 'employee_number' => 'nr-0017']);
$organization->save($company, 'employees');
check($db->table('hr_employee_onboarding')->where('email', 'duplicate-number@example.test')->countAllResults() === 0,
    'A duplicate number rolls back the employee draft');
check((int) $db->table('hr_employee_onboarding_salary')->where('onboarding_id', $draft['id'])->get()->getRow()->monthly_minor === 2900012,
    'The starting salary must be stored before an invitation exists');
$employeePage = $organization->section($company, 'employees')->getBody();
check(substr_count($employeePage, 'data-org-record-status=') === 2 && str_contains($employeePage, '>Ready to invite<'),
    'Saved employees must appear alongside linked employees in the directory');
check(preg_match_all('~data-status-tone="(?:info|success)">(Ready to invite|Active)</span>~', $employeePage, $directoryOrder) === 4
    && $directoryOrder[1] === ['Ready to invite', 'Active', 'Ready to invite', 'Active'],
    'Newest employee appears first in both Cards and List, including pending onboarding');
check(! str_contains($employeePage, 'class="employee-avatar" aria-hidden="true"'),
    'Employee names have no initials tile in either directory view');
$defaultPhotoUrl = esc(base_url(App\Modules\Employees\Services\EmployeePhoto::DEFAULT_IMAGE), 'attr');
check(substr_count($employeePage, 'class="employee-card-portrait"') === 2
    && substr_count($employeePage, 'src="' . $defaultPhotoUrl . '"') === 2,
    'Both employees without photos use the default portrait in Cards');
check(str_contains(html_entity_decode($employeePage), 'aria-label="Employees by status"')
    && str_contains($employeePage, 'data-column="Length of service"'),
    'Employee status shortcuts and mobile field labels follow the shared directory standard');
check(substr_count($employeePage, 'data-status-tone="success">Active</span>') === 2
    && substr_count($employeePage, 'data-status-tone="info">Ready to invite</span>') === 2,
    'List and Cards use matching semantic status badges');
check(str_contains($employeePage, '<details class="filter-panel">') && str_contains($employeePage, '>0 active</span>'),
    'Directory filters start collapsed with a zero count');
check(preg_match('~<form[^>]+method="get"[^>]*>(.*?)</form>~s', $employeePage, $directoryFilter) === 1
    && ! str_contains($directoryFilter[1], 'name="' . csrf_token() . '"'),
    'Bookmarkable GET filters do not include a CSRF token in the URL');
check(str_contains($employeePage, 'class="record-toolbar"') && str_contains(html_entity_decode($employeePage), 'href="#record-form" data-editor-trigger'),
    'The reference directory uses the shared toolbar and Add employee editor');
$standardBranchPage = $organization->section($company, 'branches')->getBody();
check(str_contains($standardBranchPage, 'class="record-toolbar"') && str_contains($standardBranchPage, 'data-record-table')
    && str_contains($standardBranchPage, 'data-record-cards') && str_contains($standardBranchPage, '<details class="filter-panel">')
    && str_contains(html_entity_decode($standardBranchPage), 'href="#branch-form" data-editor-trigger')
    && str_contains($standardBranchPage, 'id="branch-form" data-record-editor'),
    'Branches use the standard filter toolbar and centered Add form');
check(! str_contains($employeePage, 'class="filter-context"'), 'Employee filters omit unrelated page context');
$documentPath = "organization/$company/employees/onboarding/{$draft['id']}/documents";
$draftPath = "organization/$company/employees/onboarding/{$draft['id']}";
$employeeDetails = new App\Modules\Employees\Controllers\EmployeeDetailsController();
$employeeDetails->initController($request, service('response', null, false), service('logger'));
$draftDetails = $employeeDetails->index($company, (int) $draft['id'], 'onboarding')->getBody();
$db->transBegin();
try {
    $request->setGlobal('post', ['first_name' => 'Initial', 'last_name' => 'Pay',
        'email' => 'initial-pay@example.test', 'branch_id' => (string) $allowed,
        'monthly_salary' => '21000', 'basic' => '16000', 'other' => '5000', 'salary_month' => $month,
        'pt' => 'yes', 'pt_amount' => '200', 'pf' => 'no', 'esi' => 'no']);
    $organization->save($company, 'employees');
    $initialId = $db->table('hr_employee_onboarding')->where('email', 'initial-pay@example.test')->get()->getRow()->id;
    $initialPay = $db->table('hr_employee_onboarding_salary')->where('onboarding_id', $initialId)->get()->getRowArray();
    check(json_decode($initialPay['starting_profile'], true)['applicability']['pt_minor'] === 20000,
        'Employee creation stores starting pay and deductions without inviting the employee.');
    $request->setGlobal('post', [
        'kind' => 'weekly_off', 'view_kind' => 'weekly_off', 'name' => 'Starter weekend',
        'pattern_mode' => App\Modules\Employees\Services\WeeklyOffPattern::SATURDAY_MODE,
    ]);
    $organization->save($company, 'masters');
    $starterOff = (int) $db->table('hr_org_catalog')->where(['company_id' => $company, 'name' => 'Starter weekend'])
        ->get()->getRow()->id;
    $addForm = html_entity_decode($organization->section($company, 'employees')->getBody());
    check(preg_match('/<select name="weekly_off_id">((?:(?!<\/select>).)*)<\/select>/s', $addForm, $weeklyOptions)
        && str_contains($weeklyOptions[1], App\Modules\Employees\Services\WeeklyOffPattern::SATURDAY_PRESET)
        && str_contains($weeklyOptions[1], 'value="' . $starterOff . '"'),
        'Add Employee offers the selected Saturday pattern in Weekly off');
    $request->setGlobal('post', ['first_name' => 'Salary', 'last_name' => 'Fixture', 'weekly_off_id' => (string) $starterOff,
        'email' => 'starting-pay@example.test', 'branch_id' => (string) $allowed]);
    $organization->save($company, 'employees');
    $starterId = (int) $db->table('hr_employee_onboarding')->where('email', 'starting-pay@example.test')->get()->getRow()->id;
    $starterPage = $employeeDetails->index($company, $starterId, 'onboarding')->getBody();
    check(str_contains($starterPage, 'value="' . $starterOff . '" selected')
        && (int) $db->table('hr_employee_onboarding')->where('id', $starterId)->get()->getRow()->weekly_off_id === $starterOff,
        'The saved weekly off is selected when reopening onboarding');
    check(substr_count($starterPage, 'Add starting salary') >= 2, 'Payroll and Compensation open one starting salary editor');
    $request->setGlobal('post', ['action' => 'starting-salary', 'salary_version' => 'new',
        'monthly_salary' => '18000.25', 'salary_month' => $month,
        'basic' => '12000', 'housing' => '6000.25', 'pt' => 'yes', 'pt_amount' => '200',
        'pf' => 'yes', 'esi' => 'no', 'deductions' => ['pf' => ['basis' => 'basic', 'value' => '10']]]);
    $employeeDetails->save($company, $starterId, 'onboarding');
    $starterPage = $employeeDetails->index($company, $starterId, 'onboarding')->getBody();
    check(str_contains($starterPage, 'Edit starting salary') && str_contains($starterPage, 'value="18000.25"'),
        'Adding pay changes the action to Edit and prefills the saved amount');
    check(str_contains($starterPage, 'Complete setup without login'), 'HR can finish the record without an invitation');
    try {
        $admin->completeWithoutLogin($adminId, ['tenant_id' => $tenant, 'company_id' => $company], $starterId);
        throw new LogicException('A platform role alone completed a private employee record');
    } catch (DomainException $error) {
        check(str_contains($error->getMessage(), 'administration'), 'Completing a record requires scoped employee administration');
    }
    check(str_contains(html_entity_decode($starterPage), '#complete-setup-deductions')
        && str_contains($starterPage, 'Deduction plans') && str_contains($starterPage, 'Employment history'),
        'Ready to invite records expose payroll and employment actions');
    $request->setGlobal('post', ['action' => 'complete-setup', 'destination' => 'https://example.test']);
    $employeeDetails->save($company, $starterId, 'onboarding');
    check($db->table('hr_employee_onboarding')->where('id', $starterId)->get()->getRow()->employee_id === null,
        'Invalid destinations cannot activate employees');
    $request->setGlobal('post', ['action' => 'complete-setup', 'destination' => 'deductions']);
    $completed = $employeeDetails->save($company, $starterId, 'onboarding');
    $fullId = (int) $db->table('hr_employee_onboarding')->where('id', $starterId)->get()->getRow()->employee_id;
    check($fullId > 0 && $completed->getHeaderLine('Location') === site_url("organization/$company/employees/$fullId/deductions"),
        'HR goes straight to deductions after confirming setup');
    $initialProfile = $db->table('hr_employee_payroll_profiles')->where('employee_id', $fullId)->get()->getRowArray();
    $initialSettings = json_decode($initialProfile['applicability'], true, flags: JSON_THROW_ON_ERROR);
    check($initialSettings['pt_minor'] === 20000 && $initialSettings['deductions']['pf']['value'] === 1000
        && json_decode($initialProfile['components'], true)['basic'] === 1200000,
        'Starting salary transfers pay components, fixed PT and percentage EPF with the employee.');
    $starterDeductions = new App\Modules\Employees\Controllers\EmployeeDeductionDraftsController();
    $starterDeductions->initController($request, service('response', null, false), service('logger'));
    check(str_contains($starterDeductions->index($company, $fullId)->getBody(), 'Add deduction plan'),
        'Unlinked employees with a starting salary allow deduction plans');
    $fullPage = $employeeDetails->index($company, $fullId)->getBody();
    check(str_contains($fullPage, 'value="' . $starterOff . '" selected')
        && (int) $db->table('hr_employees')->where('id', $fullId)->get()->getRow()->weekly_off_id === $starterOff,
        'The weekly off survives activation and remains selected on the employee');
    $weekendEdit = ['name' => 'Salary Fixture', 'branch_id' => (string) $allowed,
        'weekly_off_version' => ':' . $starterOff] + $assignments;
    $weekendDate = new DateTimeImmutable('+10 days', new DateTimeZone('Asia/Kolkata'));
    $firstDay = $weekendDate->format('Y-m-d');
    $nextDay = $weekendDate->modify('+10 days')->format('Y-m-d');
    $request->setGlobal('post', $weekendEdit + ['weekly_off_effective_date' => $firstDay]);
    $employeeDetails->save($company, $fullId);
    $weekendEdit['weekly_off_version'] = $firstDay . ':' . $assignments['weekly_off_id'];
    $weekendEdit['weekly_off_id'] = (string) $starterOff;
    $request->setGlobal('post', $weekendEdit + ['weekly_off_effective_date' => $nextDay]);
    $employeeDetails->save($company, $fullId);
    $scheduledEmployee = $db->table('hr_employees')->where('id', $fullId)->get()->getRowArray();
    $scheduleService = new App\Modules\Employees\Services\EmployeeSchedule($db);
    $earlierPlan = $scheduleService->onDate($scheduledEmployee, $firstDay);
    $laterPlan = $scheduleService->onDate($scheduledEmployee, $nextDay);
    check((int) $scheduledEmployee['weekly_off_id'] === $starterOff
        && (int) $earlierPlan['weekly_off']['id'] === (int) $assignments['weekly_off_id']
        && (int) $laterPlan['weekly_off']['id'] === $starterOff
        && $earlierPlan['shift'] === $laterPlan['shift'] && $earlierPlan['leave'] === $laterPlan['leave'],
        'Edit employee appends the Saturday schedule without changing the original or intervening schedules');
    $plannedPage = html_entity_decode($employeeDetails->index($company, $fullId)->getBody());
    check(str_contains($plannedPage, 'name="weekly_off_effective_date"')
        && str_contains($plannedPage, $nextDay . ':' . $starterOff), 'Edit employee shows the most recent planned assignment');
    check(str_contains(html_entity_decode($fullPage), 'Salary & Compensation') && str_contains($fullPage, 'Create invitation') && str_contains($fullPage, 'Not linked')
        && str_contains($fullPage, 'Employment history') && str_contains($fullPage, '18000.25')
        && ! $db->table('hr_invites')->where('onboarding_id', $starterId)->countAllResults()
        && $db->table('hr_employees')->where('id', $fullId)->get()->getRow()->user_id === null,
        'Unlinked employees have salary and employment menus without credentials or invitations');
    $request->setGlobal('post', ['action' => 'invite-login']);
    $employeeDetails->save($company, $fullId);
    $starterInvite = session()->getFlashdata('employee_record_invitation');
    $admin->accept($starterInvite['code'], null, bin2hex(random_bytes(16)));
    check($db->table('hr_employees')->where('id', $fullId)->get()->getRow()->user_id !== null
        && $db->table('hr_employee_salary_details')->where('employee_id', $fullId)->countAllResults() === 1,
        'Later invitation links the existing employee without repeating the salary transfer');
} finally {
    $db->transRollback();
}
check(str_contains($draftDetails, 'Edit starting salary')
    && preg_match('~name="salary_version" value="([a-f0-9]{64})"~', $draftDetails, $versionMatch),
    'Pending hires have a dedicated salary editor with stale change protection');
$salaryUpdate = ['action' => 'starting-salary', 'salary_version' => $versionMatch[1], 'monthly_salary' => '29400.23',
    'salary_month' => $month, 'draft_id' => '99999'];
$request->setGlobal('post', $salaryUpdate);
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
$draftReply = $formFilter->after($request, $employeeDetails->save($company, (int) $draft['id'], 'onboarding'));
$request->removeHeader('X-HRM-Form');
$readStartingPay = static fn () => $db->table('hr_employee_onboarding_salary')->where('onboarding_id', $draft['id'])->get()->getResultArray();
check(json_decode($draftReply->getBody(), true)['location'] === site_url($draftPath)
    && count($readStartingPay()) === 1 && (int) $readStartingPay()[0]['monthly_minor'] === 2940023,
    'The AJAX salary action updates only the routed onboarding record in place');
$request->setGlobal('post', ['monthly_salary' => '29500'] + $salaryUpdate);
$employeeDetails->save($company, (int) $draft['id'], 'onboarding');
check((int) $readStartingPay()[0]['monthly_minor'] === 2940023, 'A stale salary editor cannot overwrite new pay');
check(str_contains(html_entity_decode($draftDetails), site_url($documentPath))
    && str_contains($draftDetails, 'value="schedule-draft"')
    && ! str_contains($employeePage, 'value="schedule-draft"') && ! str_contains($employeePage, 'data-employee-profile'),
    'Documents, schedules and personal details live on the employee page');
$employeeWizardMarkers = static function (string $html): array {
    preg_match_all('~class="onboarding-step-label">([^<]+)</span>~', $html, $labels);
    return $labels[1];
};
$expectedEmployeeSteps = ['Personal Information', 'Job Information', 'Attendance &amp; Leaves', 'Tasks', 'Review'];
check(str_contains($employeePage, 'data-onboarding-wizard="create"')
    && $employeeWizardMarkers($employeePage) === $expectedEmployeeSteps
    && str_contains($draftDetails, 'data-onboarding-wizard="edit"')
    && $employeeWizardMarkers($draftDetails) === $expectedEmployeeSteps
    && substr_count($draftDetails, '<button type="button" class="onboarding-step quiet">') === count($expectedEmployeeSteps)
    && str_contains($draftDetails, 'data-onboarding-back') && str_contains($draftDetails, 'data-onboarding-next')
    && str_contains($draftDetails, '>Save changes</button>'),
    'Add Employee and onboarding draft edits use the same five steps and footer controls');
check($employeeDetails->index($other, (int) $draft['id'], 'onboarding')->getStatusCode() === 403,
    'The employee detail route enforces organization scope');
$request->setGlobal('get', ['employee_number' => '0017', 'branch' => (string) $allowed, 'status' => 'Ready to invite']);
$filteredPage = $organization->section($company, 'employees')->getBody();
check(substr_count($filteredPage, 'data-org-record-status=') === 1 && str_contains($filteredPage, 'Showing 1 of 2 employees'),
    'The same ID, branch and status filters apply to both directory views');
check(str_contains($filteredPage, '<details class="filter-panel">') && str_contains($filteredPage, '>3 active</span>'),
    'Applied filters remain indicated when the directory filter panel is collapsed');
check(str_contains(html_entity_decode($filteredPage), 'employee_number=0017&branch=' . $allowed . '&status=Ready+to+invite" aria-current="true"'),
    'The active status shortcut keeps the employee number and branch filters');
check(preg_match('~<form[^>]+class="employee-directory-search"[^>]*>(.*?)</form>~s', $filteredPage, $directorySearch) === 1
    && str_contains($directorySearch[1], 'type="hidden" name="employee_number" value="0017"')
    && str_contains(html_entity_decode($filteredPage), 'branch=' . $allowed . '&status=Ready+to+invite'),
    'Toolbar search keeps the active filters and removing the employee number preserves branch and status');
check(substr_count($filteredPage, 'employee-designation-badge') === 2
    && substr_count($filteredPage, 'employee-department-badge') === 2
    && substr_count($filteredPage, 'class="badge employee-branch-badge" title="Home branch">Allowed</span>') === 2,
    'Employee branch, department, and designation use the same badges in the table and cards');
check(substr_count($filteredPage, 'title="Employee number">NR-0017</span>') === 2,
    'The table and cards display the saved employee number without a repeated prefix');
$editAnchor = '#draft-' . $draft['id'] . '-edit';
check(substr_count($filteredPage, 'class="employee-name-link" href="' . esc(site_url($draftPath), 'attr') . '"') === 2
    && substr_count(html_entity_decode($filteredPage), 'href="' . site_url($draftPath) . $editAnchor . '"') === 2
    && preg_match_all('~<ul [^>]+ class="employee-action-menu">(.*?)</ul>~s', $filteredPage, $draftMenus) === 2,
    'List and Cards show a dropdown with the same employee edit link');
foreach ($draftMenus[1] as $menu) {
    check(substr_count($menu, '<li') === 6 && preg_match('~<li class="employee-action-more">.*More actions\s*</a>\s*</li>\s*$~s', $menu) === 1,
        'Both directory dropdowns show five shortcuts followed by More actions');
}
$request->setGlobal('get', []);
check(! str_contains($employeePage, 'name="draft_id"') && str_contains($employeePage, 'id="record-form"'),
    'The directory renders the blank Add Employee form');
check(str_contains($employeePage, 'value="37.50"') && ! str_contains($employeePage, 'name="contracted_hours"'),
    'The add form offers the organization default without accepting arbitrary hours');
$request->setGlobal('post', ['timezone' => 'Asia/Kolkata', 'default_contracted_hours' => '42.25']);
$organization->save($company, 'settings');
check(str_contains($employeePage, 'name="monthly_salary"') && str_contains($draftDetails, 'value="29000.12"'),
    'Add Employee offers salary fields and pending employee edits show the saved values');
$managerId = (int) $db->table('hr_employees')->where('user_id', $hr->id)->get()->getRow()->id;
$draftEdit = $assignments + ['action' => 'edit-draft', 'draft_id' => (string) $draft['id'], 'first_name' => 'New', 'last_name' => 'employee updated',
    'manager_id' => (string) $managerId, 'probation_unit' => 'months', 'probation_length' => '2',
    'birth_date' => '1995-05-06', 'address_1' => 'Example private address', 'start_date' => '2026-12-09',
    'emergency_name' => 'Synthetic emergency contact', 'emergency_relationship' => 'Sibling', 'emergency_phone' => '555-0199',
    'contracted_hours' => '8',
    'attendance_notes' => 'Review the work schedule', 'leave_notes' => 'Confirm the leave policy', 'tasks' => 'Send welcome information',
    'completed_tasks' => ['Send welcome information', 'Removed task'],
    'monthly_salary' => '30000.05', 'salary_month' => $month,
    'email' => 'staff@example.test', 'branch_id' => (string) $allowed, 'department_id' => (string) $department, 'designation_id' => (string) $designation];
$scheduledStart = new DateTimeImmutable('+7 days', new DateTimeZone('Asia/Kolkata'));
$request->setGlobal('post', array_replace($draftEdit, ['start_date' => $scheduledStart->format('Y-m-d')]));
$request->setGlobal('post', array_replace($request->getPost(), ['draft_id' => '999999']));
$detailsSave = $employeeDetails->save($company, (int) $draft['id'], 'onboarding');
check($detailsSave->getHeaderLine('Location') === site_url($draftPath)
    && $db->table('hr_employee_onboarding')->where('id', $draft['id'])->get()->getRow()->name === 'New employee updated',
    'A details form uses the authorized route record and returns to that employee page');
$scheduledPage = html_entity_decode($organization->section($company, 'employees')->getBody());
$scheduledDate = '<time datetime="' . $scheduledStart->format('Y-m-d') . '">' . $scheduledStart->format('d-m-Y') . '</time>';
check(preg_match_all('/Probation scheduled\s+· ' . preg_quote($scheduledDate, '/') . '/', $scheduledPage) === 2,
    'List and Cards show the start date with scheduled probation');
check(substr_count($scheduledPage, '>Not started<') === 2, 'Future joining dates do not accrue service');
$request->setGlobal('get', ['probation' => 'scheduled']);
$scheduledFiltered = html_entity_decode($organization->section($company, 'employees')->getBody());
check(substr_count($scheduledFiltered, 'data-org-record-status=') === 1
    && str_contains($scheduledFiltered, 'value="scheduled" selected>Probation scheduled')
    && str_contains($scheduledFiltered, '>1 active</span>')
    && ! str_contains($scheduledFiltered, '>Directory Fixture</a>'),
    'The probation filter selects scheduled employees and counts the active filter');
$request->setGlobal('get', []);
$draftProfile = html_entity_decode($employeeDetails->index($company, (int) $draft['id'], 'onboarding')->getBody());
foreach (['Reporting manager', 'Example private address', 'Example shift', '09:00 – 17:00', 'Saturday, Sunday',
    'Probation scheduled', 'Send welcome information', '1 of 1 complete', 'INR 30000.05', 'Synthetic emergency contact'] as $detail) {
    check(str_contains($draftProfile, $detail), 'Employee profile shows the saved ' . $detail);
}
foreach (['personal', 'employment', 'attendance', 'onboarding'] as $tab) {
    check(str_contains($draftProfile, 'aria-controls="draft-' . $draft['id'] . '-profile-panel-' . $tab . '"'),
        'The employee profile renders a control for the ' . $tab . ' tab');
}
$employeeLists = new App\Modules\Employees\Controllers\EmployeeLifecycleListsController();
$employeeLists->initController($request, service('response', null, false), service('logger'));
$scheduledProbationList = $employeeLists->probation($company)->getBody();
check(! str_contains($scheduledProbationList, 'New employee updated'),
    'The default Under probation view excludes scheduled probation');
$futureStarters = $employeeLists->futureStarters($company)->getBody();
check(str_contains($futureStarters, '<h1>Future starters</h1>') && str_contains($futureStarters, 'New employee updated')
    && str_contains($futureStarters, $scheduledStart->format('d-m-Y'))
    && substr_count($futureStarters, 'data-status-tone="info">Ready to invite</span>') === 2
    && ! str_contains($futureStarters, 'Directory Fixture'), 'Future Starters shows upcoming onboarding records with joining dates');
$request->setGlobal('get', ['view' => 'week', 'q' => '0017', 'branch' => (string) $allowed, 'from' => $scheduledStart->format('Y-m-d')]);
$starterWeek = html_entity_decode($employeeLists->futureStarters($company)->getBody());
check(str_contains($starterWeek, 'data-org-record-list="future-starters" data-responsive-rows')
    && str_contains($starterWeek, 'class="lifecycle-record-card"') && str_contains($starterWeek, 'data-column="Joining date"')
    && preg_match('/aria-current="page">\s*Within 7 days\s*<span class="badge badge-neutral">1<\/span>/', $starterWeek) === 1
    && substr_count($starterWeek, 'data-status-tone="info">7 days</span>') === 2
    && substr_count($starterWeek, 'record-action-text"') === 2
    && str_contains($starterWeek, site_url($draftPath)) && str_contains($starterWeek, '>3 active</span>'),
    'Future Starters shares scoped search, date windows, countdowns and employee links across List and Cards');
$request->setGlobal('get', ['view' => 'month', 'q' => '0017']);
check(! str_contains($employeeLists->futureStarters($company)->getBody(), 'New employee updated'),
    'The next-week starter does not appear in the 8–30 days window');
$request->setGlobal('get', ['branch' => (string) $private]);
check(! str_contains($employeeLists->futureStarters($company)->getBody(), 'New employee updated'),
    'Future Starters supports the branch filter');
$request->setGlobal('get', []);
check($employeeLists->futureStarters($other)->getStatusCode() === 403, 'Lifecycle lists enforce company scope');
$serviceToday = new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata'));
$request->setGlobal('post', array_replace($draftEdit, ['start_date' => $serviceToday->format('Y-m-d')]));
$organization->save($company, 'employees');
$request->setGlobal('get', ['view' => 'week', 'q' => '0017']);
$startingToday = $employeeLists->futureStarters($company)->getBody();
check(substr_count($startingToday, 'data-status-tone="warning">Starts today</span>') === 2
    && substr_count($startingToday, 'data-status-tone="info">Ready to invite</span>') === 2,
    'A Ready to invite record qualifies throughout the branch-local joining date in List and Cards');
$request->setGlobal('get', []);
$request->setGlobal('post', array_replace($draftEdit, ['start_date' => $serviceToday->modify('-7 days')->format('Y-m-d')]));
$organization->save($company, 'employees');
check(! str_contains($employeeLists->futureStarters($company)->getBody(), 'New employee updated'),
    'A past joining date leaves Future Starters regardless of invitation status');
$request->setGlobal('get', ['branch' => (string) $allowed, 'status' => 'Ready to invite', 'probation' => 'under']);
$underProbation = html_entity_decode($organization->section($company, 'employees')->getBody());
check(substr_count($underProbation, 'data-org-record-status=') === 1
    && preg_match_all('/data-status-tone="warning">\s*Under probation/', $underProbation) === 2
    && str_contains($underProbation, '>3 active</span>')
    && str_contains($underProbation, 'type="hidden" name="probation" value="under"')
    && str_contains($underProbation, 'probation=under&status=Ready+to+invite" aria-current="true"'),
    'Under probation works in List and Cards and is preserved in search and employment status links');
$request->setGlobal('get', []);
$probationList = html_entity_decode($employeeLists->probation($company)->getBody());
$draftProbationStart = $serviceToday->modify('-7 days');
$savedDraft = $db->table('hr_employee_onboarding')->where('id', $draft['id'])->get()->getRowArray();
$savedDraftProfile = json_decode($savedDraft['onboarding_profile'], true, flags: JSON_THROW_ON_ERROR);
$draftProbationDue = new DateTimeImmutable($savedDraftProfile['probation_review_date'], $serviceToday->getTimezone());
check(preg_match('/aria-current="page">\s*Under probation\s*<span class="badge badge-neutral">\d+<\/span>/', $probationList) === 1
    && str_contains($probationList, 'New employee updated')
    && str_contains($probationList, 'data-status-tone="warning">Under probation</span>')
    && substr_count($probationList, 'record-action-text"') === 2
    && str_contains($probationList, site_url($draftPath)) && ! str_contains($probationList, 'id="confirm-probation-'),
    'The default probation view includes an onboarding employee who has started probation and opens their saved record');
check(str_contains($probationList, 'data-responsive-rows') && str_contains($probationList, 'data-column="Days remaining"')
    && str_contains($probationList, $draftProbationStart->format('d-m-Y'))
    && str_contains($probationList, $draftProbationDue->format('d-m-Y'))
    && str_contains($probationList, $serviceToday->diff($draftProbationDue)->days . ' days remaining'),
    'Probation start, review date and calendar countdown appear in the responsive directory');
$request->setGlobal('get', ['q' => '0017', 'branch' => (string) $allowed, 'date_field' => 'start', 'from' => $draftProbationStart->format('Y-m-d')]);
$probationFiltered = html_entity_decode($employeeLists->probation($company)->getBody());
check(str_contains($probationFiltered, 'New employee updated') && str_contains($probationFiltered, '>3 active</span>')
    && str_contains($probationFiltered, 'value="start" selected')
    && str_contains($probationFiltered, 'date_field=start&q=0017')
    && preg_match('/Under probation\s*<span class="badge badge-neutral">1<\/span>/', $probationFiltered) === 1,
    'The Under probation count respects employee-number, branch and start date filters');
$request->setGlobal('get', ['branch' => (string) $private]);
check(! str_contains($employeeLists->probation($company)->getBody(), 'New employee updated'),
    'The Under probation view respects the branch filter');
$request->setGlobal('get', []);
$serviceStart = $serviceToday->modify('-20 days')->modify('-2 years');
$serviceDays = $serviceStart->modify('+2 years')->diff($serviceToday)->days;
$request->setGlobal('post', array_replace($draftEdit, ['start_date' => $serviceStart->format('Y-m-d')]));
$organization->save($company, 'employees');
$servicePage = $organization->section($company, 'employees')->getBody();
check(substr_count($servicePage, ">2 years, $serviceDays days<") === 2
    && str_contains($employeeDetails->index($company, (int) $draft['id'], 'onboarding')->getBody(), "2 years, $serviceDays days"),
    'List, Cards and the profile show completed service years and days from joining');
$request->setGlobal('post', $draftEdit);
$organization->save($company, 'employees');
check($db->table('hr_employee_onboarding')->where('id', $draft['id'])->get()->getRow()->name === 'New employee updated', 'Draft details are editable before sending');
$request->setGlobal('post', ['action' => 'invite', 'draft_id' => (string) $draft['id']]);
$employeeDetails->save($company, (int) $draft['id'], 'onboarding');
$employeeCode = session()->getFlashdata('employee_record_invitation')['code'] ?? null;
check(is_string($employeeCode), 'Employee details must support invitation');
$pendingPage = $employeeDetails->index($company, (int) $draft['id'], 'onboarding')->getBody();
check(str_contains($pendingPage, 'Manage pending invitation') && ! str_contains($pendingPage, '> Create invitation</button>')
    && str_contains($pendingPage, 'Employee invitation code')
    && str_contains(html_entity_decode($pendingPage), site_url($documentPath))
    && str_contains($pendingPage, 'value="schedule-draft"'), 'Pending invitations retain setup actions and replace the create action');
$organization->save($company, 'employees');
check($db->table('hr_invites')->where('email', 'staff@example.test')->countAllResults() === 1, 'Duplicate invitations must be rejected');
$invitedDraft = $db->table('hr_employee_onboarding')->where('id', $draft['id'])->get()->getRowArray();
$branchChange = ['action' => 'edit-draft', 'draft_id' => (string) $draft['id'], 'name' => $invitedDraft['name'],
    'branch_id' => (string) $private, 'email' => 'staff@example.test'];
$request->setGlobal('post', $branchChange);
$organization->save($company, 'employees');
check((int) $db->table('hr_employee_onboarding')->where('id', $draft['id'])->get()->getRow()->branch_id === $allowed,
    'Pending invitation binding rejects branch changes');
$request->setGlobal('post', array_replace($branchChange, [
    'branch_id' => (string) $allowed, 'employee_number' => '0018', 'manager_id' => (string) $managerId,
    'department_id' => (string) $department, 'designation_id' => (string) $designation,
]));
$organization->save($company, 'employees');
$updatedDraft = $db->table('hr_employee_onboarding')->where('id', $draft['id'])->get()->getRowArray();
check($updatedDraft['invite_id'] === $invitedDraft['invite_id']
    && $db->table('hr_employee_numbers')->where('onboarding_id', $draft['id'])->get()->getRow()->number === 'NR-0018',
    'Edit the employee number while keeping an active invitation');
$scheduleDate = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$request->setGlobal('post', $assignments + [
    'action' => 'schedule-draft', 'id' => (string) $draft['id'], 'effective_date' => $scheduleDate, 'reason' => 'Prepare the starting roster.',
]);
$organization->save($company, 'employees');
check($db->table('hr_onboarding_schedules')->where('onboarding_id', $draft['id'])->countAllResults() === 1,
    'Save a pending employee’s work schedule before activation');
$draftDocs = new App\Modules\Employees\Models\EmployeeDocumentModel($db, onboarding: true);
$docs = new App\Modules\Employees\Services\EmployeeDocuments($db);
$draftPdf = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF\n";
$request->setGlobal('post', ['kind' => 'document', 'name' => 'Synthetic contracts']);
$organization->save($company, 'masters');
$documentCategory = (int) $db->table('hr_org_catalog')->where(['company_id' => $company, 'kind' => 'document'])->get()->getRow()->id;
$documentExpiry = (new DateTimeImmutable($scheduleDate))->modify('+7 days')->format('Y-m-d');
$docs->upload($updatedDraft, (int) $orgAdmin->id, 'Onboarding fixture', $draftPdf, true, $documentCategory, $documentExpiry);
$draftDocument = $draftDocs->forEmployee($updatedDraft)[0];
$documentController = new App\Modules\Employees\Controllers\EmployeeDocumentsController();
$documentController->initController($request, service('response', null, false), service('logger'));
check(str_contains($documentController->index($company, (int) $draft['id'], 'onboarding')->getBody(), 'Onboarding fixture')
    && $documentController->download($other, (int) $draft['id'], (int) $draftDocument['id'], 'onboarding')->getStatusCode() === 403,
    'Draft documents are available to authorized admins and denied across organizations');
$sensitive = new App\Modules\Employees\Controllers\EmployeeSensitiveRecordsController();
$sensitive->initController($request, service('response', null, false), service('logger'));
$privateBank = ['revision' => '0', 'reason' => 'onboarding', 'bank_name' => 'Fixture Bank', 'account_number' => 'TESTACCOUNT1234', 'routing_code' => 'TEST0001234'];
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
foreach ([
    'bank' => $privateBank,
    'identity' => ['revision' => '0', 'reason' => 'onboarding', 'pan' => 'AAAAA1234A'],
    'statutory' => ['revision' => '0', 'reason' => 'onboarding', 'uan' => '700000000001'],
] as $kind => $input) {
    $request->setGlobal('post', $input);
    $result = $formFilter->after($request, $sensitive->save($company, (int) $draft['id'], $kind, 'onboarding'));
    check($result->getStatusCode() === 200
        && json_decode($result->getBody(), true)['location'] === site_url("organization/$company/employees/onboarding/{$draft['id']}/private/$kind"),
        'Private record saves return the shared AJAX response for ' . $kind);
}
$request->setGlobal('post', ['reason' => 'record_verification']);
$draftReveal = $formFilter->after($request, $sensitive->reveal($company, (int) $draft['id'], 'identity', 'onboarding'));
check($draftReveal->getStatusCode() === 200 && json_decode($draftReveal->getBody(), true)['values']['pan'] === 'AAAAA1234A',
    'An authorized user can reveal a saved identity field on a pending onboarding record');
$request->removeHeader('X-HRM-Form');
$maskedPage = $sensitive->index($company, (int) $draft['id'], 'bank', 'onboarding')->getBody();
check(str_contains($maskedPage, '••••1234') && ! str_contains($maskedPage, 'TESTACCOUNT1234')
    && $sensitive->index($other, (int) $draft['id'], 'bank', 'onboarding')->getStatusCode() === 403,
    'Private records show masked values and deny cross-organization access');
$maskedIdentity = $sensitive->index($company, (int) $draft['id'], 'identity', 'onboarding')->getBody();
check(str_contains($maskedIdentity, '••••234A') && ! str_contains($maskedIdentity, 'AAAAA1234A'), 'Identity stays masked after reopening the page');
$privateModel = new App\Modules\Employees\Models\EmployeeSensitiveRecordModel($db);
$stagedBank = $privateModel->findForOwner($updatedDraft, true, 'bank');
check(! str_contains(base64_decode($stagedBank['ciphertext'], true), 'TESTACCOUNT1234')
    && $db->table('hr_admin_audit')->like('after_json', 'TESTACCOUNT1234')->countAllResults() === 0,
    'Bank identifiers are encrypted and excluded from audit logs');
$request->setGlobal('post', array_replace($privateBank, ['account_number' => 'REPLAY9876']));
$sensitive->save($company, (int) $draft['id'], 'bank', 'onboarding');
check($privateModel->findForOwner($updatedDraft, true, 'bank')['ciphertext'] === $stagedBank['ciphertext'], 'Stale private record edits are rejected');
$db->transBegin();
try {
    foreach (['unassigned' => null, 'departed' => $managerId] as $scenario => $manager) {
        $address = "optional-$scenario@example.test";
        $request->setGlobal('post', ['first_name' => 'Optional', 'last_name' => $scenario,
            'email' => $address, 'branch_id' => (string) $allowed, 'manager_id' => (string) $manager]);
        $organization->save($company, 'employees');
        $pendingId = (int) $db->table('hr_employee_onboarding')->where('email', $address)->get()->getRow()->id;
        $code = $admin->invite((int) $orgAdmin->id, $company, $allowed, 'employee', $address, $pendingId);
        if ($manager !== null) {
            $db->table('hr_employees')->where('id', $manager)->update(['active' => 0]);
        }
        $admin->accept($code, null, bin2hex(random_bytes(16)));
        $linkedId = $db->table('hr_employee_onboarding')->where('id', $pendingId)->get()->getRow()->employee_id;
        $linked = $db->table('hr_employees')->where(['company_id' => $company, 'id' => $linkedId])->get()->getRowArray();
        check(! empty($linked['user_id']) && $linked['manager_id'] === null, "Invitation accepts with $scenario manager");
    }
} finally {
    $db->transRollback();
}
$syntheticStaffPassword = bin2hex(random_bytes(16));
$admin->accept($employeeCode, null, $syntheticStaffPassword);
$staff = $users->findByCredentials(['email' => 'staff@example.test']);
$employee = $db->table('hr_employees')->where('user_id', $staff->id)->get()->getRowArray();
$privateFixtureId = (int) $employee['id'];
check((int) $employee['manager_id'] === (int) $managerId, 'Invitation preserves an active reporting manager');
check($db->table('hr_employee_numbers')->where('employee_id', $employee['id'])->get()->getRow()->number === 'NR-0018'
    && $db->table('hr_employee_numbers')->where('onboarding_id', $draft['id'])->countAllResults() === 0,
    'Activation keeps the same employee number and releases the draft ownership');
$request->setGlobal('post', [
    'name' => 'Duplicate from another branch', 'email' => 'duplicate-branch-number@example.test',
    'branch_id' => (string) $private, 'employee_number' => ' nr-0018 ',
]);
$organization->save($company, 'employees');
check($db->table('hr_employee_onboarding')->where('email', 'duplicate-branch-number@example.test')->countAllResults() === 0
    && session()->getFlashdata('admin_error') === 'This employee number is already in use in this organization.',
    'An active employee number cannot be reused for onboarding in another branch');
$request->setGlobal('post', [
    'id' => (string) $managerId, 'name' => 'Directory Fixture', 'branch_id' => (string) $allowed,
    'employee_number' => '0018',
]);
$organization->save($company, 'employees');
check($db->table('hr_employee_numbers')->where(['company_id' => $company, 'number' => 'NR-0018'])->countAllResults() === 1
    && session()->getFlashdata('admin_error') === 'This employee number is already in use in this organization.',
    'Editing a linked employee cannot take another linked employee’s number');
$activeDocs = new App\Modules\Employees\Models\EmployeeDocumentModel($db);
$activeDocument = $activeDocs->forEmployee($employee)[0];
$activeEncryptedDocument = $activeDocs->downloadable($employee, (int) $activeDocument['id']);
check((int) $activeEncryptedDocument['encrypted'] === 1
    && (new App\Modules\Employees\Services\EmployeeRecordEncryption())->open($activeEncryptedDocument['contents']) === $draftPdf
    && (int) $activeDocument['category_id'] === $documentCategory && $activeDocument['expires_on'] === $documentExpiry
    && $draftDocs->forEmployee($updatedDraft) === []
    && $documentController->index($company, (int) $draft['id'], 'onboarding')->getStatusCode() === 403,
    'Activation transfers the private PDF exactly once and closes the draft endpoint');
check($privateModel->findForOwner($employee, false, 'bank')['ciphertext'] === $stagedBank['ciphertext']
    && $privateModel->findForOwner($updatedDraft, true, 'bank') === null,
    'Activation transfers encrypted bank details without keeping a draft copy');
$request->setGlobal('get', ['q' => 'NR-0018', 'branch' => (string) $allowed, 'category' => (string) $documentCategory]);
$expiryPage = html_entity_decode($documentController->expiring($company)->getBody());
check(str_contains($expiryPage, 'Due within 30 days')
    && str_contains($expiryPage, 'data-record-table') && str_contains($expiryPage, 'data-record-cards')
    && str_contains($expiryPage, 'NR-0018') && str_contains($expiryPage, '3 active')
    && str_contains($expiryPage, 'Open documents')
    && str_contains($expiryPage, 'Update expiry date') && str_contains($expiryPage, 'Upload replacement')
    && str_contains($expiryPage, 'enctype="multipart/form-data"') && str_contains($expiryPage, 'data-date-picker="date"')
    && $documentController->expiring($other)->getStatusCode() === 403, 'Document expiry queue is scoped and shows approaching deadlines');
$request->setGlobal('get', []);
$activeDocumentPath = "organization/$company/employees/{$employee['id']}/documents";
$documentPage = html_entity_decode($documentController->index($company, (int) $employee['id'])->getBody());
check(str_contains($documentPage, 'enctype="multipart/form-data"') && str_contains($documentPage, 'href="#document-form" data-editor-trigger'),
    'Document upload uses the shared editor and a multipart form');
$newExpiry = (new DateTimeImmutable($scheduleDate))->modify('+12 days')->format('Y-m-d');
$request->setGlobal('post', ['action' => 'metadata', 'document_id' => (string) $activeDocument['id'],
    'category_id' => (string) $documentCategory, 'expires_on' => $newExpiry]);
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
$metadata = $formFilter->after($request, $documentController->save($company, (int) $employee['id']));
$request->removeHeader('X-HRM-Form');
check($metadata->getStatusCode() === 200 && json_decode($metadata->getBody(), true)['location'] === site_url($activeDocumentPath)
    && str_contains($documentController->expiring($company)->getBody(), display_date($newExpiry)), 'Document expiry updates through AJAX and appears in the expiry queue');
$queueExpiry = (new DateTimeImmutable($newExpiry))->modify('+60 days')->format('Y-m-d');
$queueFields = [
    'action' => 'update_expiry', 'document_id' => (string) $activeDocument['id'],
    'expected_expiry' => $newExpiry, 'expires_on' => $queueExpiry, 'reason' => 'Synthetic queue date correction',
    'return_q' => 'NR-0018', 'return_branch' => (string) $allowed,
];
$request->setGlobal('post', $queueFields);
$request->setHeader('X-HRM-Form', '1');
$queueSave = $formFilter->after($request, $documentController->saveExpiring($company, (int) $employee['id']));
$request->removeHeader('X-HRM-Form');
$updatedQueueDocument = $activeDocs->activeDetails($employee, (int) $activeDocument['id']);
check(json_decode($queueSave->getBody(), true)['location'] === site_url("organization/$company/employees/expiring-documents") . "?q=NR-0018&branch=$allowed"
    && $updatedQueueDocument['expires_on'] === $queueExpiry
    && (int) $updatedQueueDocument['category_id'] === $documentCategory
    && ! str_contains($documentController->expiring($company)->getBody(), display_date($queueExpiry)),
    'Queue update uses AJAX, preserves category and filters, and removes a document renewed outside the expiry window');
$request->setGlobal('post', array_replace($queueFields, ['expires_on' => $newExpiry]));
$documentController->saveExpiring($company, (int) $employee['id']);
check($activeDocs->activeDetails($employee, (int) $activeDocument['id'])['expires_on'] === $queueExpiry,
    'Queue expiry updates reject a stale expiry revision');
check(json_decode($employee['onboarding_profile'], true)['contracted_hours'] === '37.50',
    'A saved contract survives organization default changes, a forged draft edit, and activation');
check($db->table('hr_employee_schedules')->where(['employee_id' => $employee['id'], 'effective_date' => $scheduleDate])->countAllResults() === 1
    && $db->table('hr_onboarding_schedules')->where('onboarding_id', $draft['id'])->countAllResults() === 0,
    'Activation transfers staged schedule history');
$initialSalary = $db->table('hr_employee_salary_details')->where('employee_id', $employee['id'])->get()->getRowArray();
check((int) $initialSalary['monthly_minor'] === 3000005 && $initialSalary['effective_month'] === $month . '-01'
    && $db->table('hr_employee_onboarding_salary')->where('onboarding_id', $draft['id'])->countAllResults() === 0,
    'Activation transfers the edited salary once and removes the temporary copy');
check($db->table('hr_admin_audit')->like('after_json', '2900012')->countAllResults() === 0
    && $db->table('hr_admin_audit')->like('after_json', '3000005')->countAllResults() === 0,
    'Onboarding audit events exclude salary amounts');
check($employee !== null && $employee['name'] === 'New employee updated'
    && (int) $employee['department_id'] === $department && (int) $employee['designation_id'] === $designation,
    'Employee onboarding must store the selected organization masters');
$profile = json_decode($employee['onboarding_profile'], true);
foreach ($assignments as $column => $expected) {
    check((string) $employee[$column] === $expected, 'Activation must preserve ' . $column);
}
$activatedPage = $organization->section($company, 'employees')->getBody();
check(substr_count($activatedPage, 'data-org-record-status=') === 2 && ! str_contains($activatedPage, 'Manage pending invitation'),
    'Activation must leave one directory entry per employee');
check($profile['completed_tasks'] === ['Send welcome information'], 'Only current checklist items retain completion through activation');
$activatedDetails = $employeeDetails->index($company, (int) $employee['id'])->getBody();
check($employeeWizardMarkers($activatedDetails) === $expectedEmployeeSteps
    && str_contains($activatedDetails, 'data-onboarding-branch-field')
    && str_contains($activatedDetails, 'data-onboarding-next') && str_contains($activatedDetails, '>Save changes</button>'),
    'Linked employee edits use the same wizard and editable branch review source');
check(preg_match('~<span>Send welcome information</span>\s*<span class="badge status-active">Complete</span>~', $activatedDetails) === 1,
    'The activated employee profile must show completed tasks');
$emailEmployeeId = (int) $employee['id'];
check((int) auth()->id() === (int) $orgAdmin->id
    && (new App\Modules\Access\Models\OrganizationGrantModel($db))->isOrganizationAdmin($employee, (int) auth()->id()),
    'Employee email changes are exercised as an active organization administrator');
$emailGrant = [
    'tenant_id' => $employee['tenant_id'], 'company_id' => $company, 'role' => 'hr',
    'user_id' => $employee['user_id'], 'branch_id' => $employee['branch_id'], 'branch_key' => $employee['branch_id'],
    'granted_at' => App\Modules\Organizations\Services\Administration::now(),
];
$db->table('hr_access_grants')->insert($emailGrant);
$emailHrId = (int) $db->insertID();
$emailAccount = $users->findById((int) $employee['user_id'])->email;
$workAddress = 'updated-work-contact@example.test';
$emailForm = ['name' => $employee['name'], 'branch_id' => (string) $employee['branch_id'],
    'email_version' => hash('sha256', $emailAccount . "\0"),
    'department_id' => (string) $employee['department_id'], 'designation_id' => (string) $employee['designation_id']];
check(str_contains(html_entity_decode($activatedDetails), 'name="work_email" maxlength="254" value="' . $emailAccount . '"'),
    'The edit form prefills the current work email on linked employees');
$request->setGlobal('post', $emailForm + ['work_email' => $emailAccount]);
$employeeDetails->save($company, $emailEmployeeId);
check($db->table('hr_admin_audit')->where('action', 'employee.work_email_changed')->countAllResults() === 0,
    'Saving without an email change does not override the account email or create a change audit');
$request->setGlobal('post', $emailForm + ['work_email' => $workAddress]);
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
$emailResult = $formFilter->after($request, $employeeDetails->save($company, $emailEmployeeId));
$request->removeHeader('X-HRM-Form');
check($emailResult->getStatusCode() === 200
    && json_decode($emailResult->getBody(), true)['location'] === site_url("organization/$company/employees/$emailEmployeeId"),
    'Work email save uses the shared AJAX redirect');
check(str_contains(html_entity_decode($employeeDetails->index($company, $emailEmployeeId)->getBody()), 'value="' . $workAddress . '"'),
    'Work email is saved and prefilled in the editor. Save feedback: ' . session()->getFlashdata('admin_error'));
check(str_contains($organization->section($company, 'employees')->getBody(), $workAddress)
    && $users->findById((int) $employee['user_id'])->email === $workAddress,
    'The directory and account use the new email');
$staffAuth = auth('session')->getAuthenticator();
check(! $staffAuth->check(['email' => $emailAccount, 'password' => $syntheticStaffPassword])->isOK()
    && $staffAuth->check(['email' => $workAddress, 'password' => $syntheticStaffPassword])->isOK()
    && str_contains($activatedDetails, 'Work and sign-in email'),
    'Organization Admin edits branch HR directly and Shield accepts the new login only, with the same password');
$db->table('hr_access_grants')->where('id', $emailHrId)->update(['branch_id' => null, 'branch_key' => 0]);
unset($syntheticStaffPassword);
$request->setGlobal('post', $emailForm + ['work_email' => $emailAccount]);
$employeeDetails->save($company, $emailEmployeeId);
check($users->findById((int) $employee['user_id'])->email === $workAddress, 'Stale email edits fail closed');
$emailForm['email_version'] = hash('sha256', $workAddress . "\0");
$request->setGlobal('post', $emailForm + ['work_email' => strtoupper($orgAdmin->email)]);
$employeeDetails->save($company, $emailEmployeeId);
check($users->findById((int) $employee['user_id'])->email === $workAddress, 'Duplicate sign-in addresses are rejected');
$request->setGlobal('post', $emailForm + ['work_email' => 'invalid-email']);
$employeeDetails->save($company, $emailEmployeeId);
check(str_contains(html_entity_decode($employeeDetails->index($company, $emailEmployeeId)->getBody()), 'value="' . $workAddress . '"')
    && $employeeDetails->save($other, $emailEmployeeId)->getStatusCode() === 403
    && $db->table('hr_admin_audit')->where('action', 'employee.work_email_changed')->countAllResults() === 1
    && $db->table('hr_admin_audit')->like('after_json', $workAddress)->countAllResults() === 0,
    'Work email updates validate input, enforce organization scope and audit without the address');
$request->setGlobal('post', $emailForm + ['work_email' => '']);
$employeeDetails->save($company, $emailEmployeeId);
check($users->findById((int) $employee['user_id'])->email === $workAddress, 'Blank email cannot remove sign-in access');
$request->setGlobal('post', $emailForm + ['work_email' => $emailAccount]);
$employeeDetails->save($company, $emailEmployeeId);
check(! str_contains($employeeDetails->index($company, $emailEmployeeId)->getBody(), $workAddress)
    && str_contains($organization->section($company, 'employees')->getBody(), $emailAccount),
    'Organization Admin can also change the work and login email of company-wide HR');
$otherCompanyTenant = $db->table('hr_companies')->where('id', $other)->get()->getRow()->tenant_id;
$db->table('hr_access_grants')->insert(array_replace($emailGrant, [
    'tenant_id' => $otherCompanyTenant, 'company_id' => $other, 'branch_id' => $otherBranch, 'branch_key' => $otherBranch,
]));
$outsideEmailGrant = (int) $db->insertID();
$emailForm['email_version'] = hash('sha256', $emailAccount . "\0");
$request->setGlobal('post', $emailForm + ['work_email' => $workAddress]);
$employeeDetails->save($company, $emailEmployeeId);
check($users->findById((int) $employee['user_id'])->email === $emailAccount
    && str_contains((string) session()->getFlashdata('admin_error'), 'shared across'),
    'Organization Admin cannot change a global login with an active second organization grant');
$db->table('hr_access_grants')->where('id', $outsideEmailGrant)->delete();
$legacyEmployee = $db->table('hr_employees')->where('id', $emailEmployeeId);
$legacyProfile = json_decode($legacyEmployee->get()->getRow()->onboarding_profile, true);
$legacyProfile['work_email'] = $workAddress;
$db->table('hr_employees')->where('id', $emailEmployeeId)->update(['onboarding_profile' => json_encode($legacyProfile)]);
$legacyEditor = html_entity_decode($employeeDetails->index($company, $emailEmployeeId)->getBody());
check(str_contains($legacyEditor, 'name="use_previous_contact"') && str_contains($legacyEditor, $workAddress)
    && preg_match('/name="email_version" value="([a-f0-9]+)"/', $legacyEditor, $emailVersion) === 1,
    'A previously saved contact can be selected explicitly in the linked employee editor');
$emailForm['email_version'] = $emailVersion[1];
$request->setGlobal('post', $emailForm + ['work_email' => $emailAccount]);
$employeeDetails->save($company, $emailEmployeeId);
check($users->findById((int) $employee['user_id'])->email === $emailAccount,
    'Unrelated edits cannot transfer sign-in to a legacy contact');
$oldLogin = $users->findById((int) $employee['user_id']);
$adminBinding = session('hrm_credential');
App\Modules\Access\Services\AccountPassword::bind((int) $oldLogin->id, $oldLogin->getPasswordHash(), $oldLogin->email);
$request->setGlobal('post', $emailForm + ['work_email' => $emailAccount, 'use_previous_contact' => '1']);
$employeeDetails->save($company, $emailEmployeeId);
$newLogin = $users->findById((int) $employee['user_id']);
check($newLogin->email === $workAddress && ! App\Modules\Access\Services\AccountPassword::matches($newLogin)
    && ! str_contains($employeeDetails->index($company, $emailEmployeeId)->getBody(), 'name="use_previous_contact"'),
    'Legacy sync retires the separate contact and expires the previous credential session');
check($db->table('hr_access_grants')->where(['id' => $emailHrId, 'role' => 'hr', 'revoked_at' => null])->countAllResults() === 1,
    'Email changes retain the linked HR grant');
$db->table('hr_access_grants')->where('id', $emailHrId)->delete();
session()->set('hrm_credential', $adminBinding);
$emailForm['email_version'] = hash('sha256', $workAddress . "\0");
$request->setGlobal('post', $emailForm + ['work_email' => $emailAccount]);
$employeeDetails->save($company, $emailEmployeeId);
check($profile['address_1'] === 'Example private address' && $profile['tasks'] === 'Send welcome information',
    'Onboarding wizard details must carry through to the employee record');
check($profile['emergency_phone'] === '555-0199'
    && $db->table('hr_admin_audit')->like('after_json', '555-0199')->countAllResults() === 0,
    'Emergency contacts survive activation and their values stay out of the general audit log');
$employeeRoster = new App\Modules\Employees\Controllers\EmployeeRosterController();
$employeeRoster->initController($request, service('response', null, false), service('logger'));
$accessHolders = $employeeRoster->accessHolders($company);
check($accessHolders->getStatusCode() === 200 && str_contains($accessHolders->getBody(), 'staff@example.test')
    && ! str_contains($accessHolders->getBody(), '555-0199'), 'Access holders shows linked grants without private employee contact details');
$accessHolderMarkup = $accessHolders->getBody();
check(substr_count($accessHolderMarkup, 'Change role</') >= 2
    && substr_count($accessHolderMarkup, 'Revoke access</') >= 2
    && str_contains($accessHolderMarkup, 'data-record-editor') && str_contains($accessHolderMarkup, 'name="' . csrf_token() . '"'),
    'Access Holders exposes the same scoped grant actions in List and Cards with shared CSRF editors');
$request->setGlobal('get', ['q' => 'NR-0018', 'role' => 'employee', 'branch' => 'branches']);
$filteredHolders = $employeeRoster->accessHolders($company)->getBody();
check(str_contains($filteredHolders, 'data-record-table') && str_contains($filteredHolders, 'data-record-cards')
    && substr_count($filteredHolders, 'NR-0018') >= 2 && str_contains($filteredHolders, '3 active')
    && str_contains(html_entity_decode($filteredHolders), 'q=NR-0018&role=employee&branch=organization'),
    'Access holders combines employee number, role, and scope filters in List and Cards');
$request->setGlobal('get', ['q' => 'NR-0018', 'role' => 'employee', 'branch' => 'organization']);
check(str_contains($employeeRoster->accessHolders($company)->getBody(), 'No employee grants match this view.'),
    'Organization-wide access excludes branch-only grants');
$request->setGlobal('get', ['q' => 'no-matching-holder']);
check(str_contains($employeeRoster->accessHolders($company)->getBody(), 'No employee grants match this view.'), 'Access holders supports bookmarkable search');
$request->setGlobal('get', []);
check($employeeRoster->accessHolders($other)->getStatusCode() === 403 && $employeeRoster->reportingLines($other)->getStatusCode() === 403,
    'Employee roster pages deny cross-organization requests');
$reportingLines = $employeeRoster->reportingLines($company)->getBody();
check(str_contains($reportingLines, 'New employee updated')
    && strpos($reportingLines, '>Directory Fixture</a>') < strpos($reportingLines, '>New employee updated</a>')
    && str_contains($reportingLines, '>Directory Fixture</span>')
    && str_contains($reportingLines, 'data-org-record-list="reporting-lines" data-responsive-rows')
    && str_contains($reportingLines, 'class="reporting-line-card"'),
    'Reporting Lines preserves manager order and uses shared List and Cards layouts');
$request->setGlobal('get', ['q' => '0018', 'branch' => (string) $employee['branch_id'], 'manager' => (string) $managerId, 'status' => 'assigned']);
$assignedLines = html_entity_decode($employeeRoster->reportingLines($company)->getBody());
check(str_contains($assignedLines, 'New employee updated')
    && substr_count($assignedLines, 'NR-0018') === 2
    && str_contains($assignedLines, 'manager=' . $managerId . '&status=assigned" aria-current="true"')
    && str_contains($assignedLines, '>4 active</span>') && str_contains($assignedLines, 'Actions for New employee updated')
    && substr_count($assignedLines, 'href="#reporting-manager-' . $emailEmployeeId . '" data-editor-trigger') === 2
    && substr_count($assignedLines, 'id="reporting-manager-' . $emailEmployeeId . '" data-record-editor') === 1
    && str_contains($assignedLines, 'name="' . csrf_token() . '"'),
    'Reporting Lines combines scoped search, branch and manager filters and links to the existing editor');
$request->setGlobal('get', ['q' => '0018', 'status' => 'unassigned']);
check(str_contains($employeeRoster->reportingLines($company)->getBody(), 'No reporting lines match these filters.'),
    'The Unassigned shortcut excludes employees with an active manager');
$request->setGlobal('get', []);
check($db->table('hr_admin_audit')->like('after_json', 'Example private address')->countAllResults() === 0,
    'Private onboarding information must not appear in the audit log');
$attendance = new App\Modules\Attendance\Services\Attendance($db);
$staffRecord = $attendance->employee((int) $staff->id);
$staffNavigation = (new App\Modules\Access\Services\WorkspaceNavigation())->forAccount((int) $staff->id, false, 'my-attendance/corrections');
$attendanceGroup = $staffNavigation['sections'][0]['groups'][0];
check($attendanceGroup['open'] && $attendanceGroup['sections'][0]['links'][0]['current']
    && $staffNavigation['sections'][0]['links'][0]['url'] === site_url('my-attendance'),
    'Employees can reach attendance directly and find the current correction page under Attendance & leave');
$attendanceLinks = array_column($attendanceGroup['sections'][0]['links'], 'url');
check(in_array(site_url('my-attendance/locations'), $attendanceLinks, true)
    && ! in_array(site_url('my-wfh'), $attendanceLinks, true) && ! in_array(site_url('my-shift-swaps'), $attendanceLinks, true),
    'Employee attendance navigation offers work locations and omits daily WFH requests and retired shift swaps');
check($staffRecord['manager_name'] === 'Directory Fixture' && $profile['probation_review_date'] === '2027-02-09',
    'Reporting manager and probation review carry through activation');
$request->setGlobal('post', ['id' => (string) $managerId, 'name' => 'Directory Fixture', 'active' => '1',
    'branch_id' => (string) $allowed, 'manager_id' => (string) $staffRecord['id']]);
$organization->save($company, 'employees');
check($db->table('hr_employees')->where('id', $managerId)->get()->getRow()->manager_id === null,
    'Reject reporting cycles');
check(str_contains((string) session()->getFlashdata('admin_error'), 'already reports to this employee'),
    'Explain why a direct report cannot be selected as manager');
$request->setGlobal('post', ['manager_id' => (string) $staffRecord['id'], 'expected_manager_id' => '0', 'reason' => 'Synthetic cycle attempt']);
$employeeRoster->saveReportingManager($company, $managerId);
check(str_contains((string) session()->getFlashdata('admin_error'), 'already reports to this employee')
    && $db->table('hr_employees')->where('id', $managerId)->get()->getRow()->manager_id === null
    && $employeeRoster->saveReportingManager($other, $managerId)->getStatusCode() === 403,
    'The focused reporting manager write rejects cycles and cross-organization access');
$managerEditor = $employeeDetails->index($company, $managerId)->getBody();
check(preg_match('~<select name="manager_id">(.*?)</select>~s', $managerEditor, $managerPicker) === 1
    && str_contains($managerPicker[1], 'value="keep" selected')
    && ! str_contains($managerPicker[1], 'value="' . $staffRecord['id'] . '"'),
    'Edit employee shows the current selection and excludes employees who report to this employee');

$testManager = $db->table('hr_employees')->where('id', $managerId)->get()->getRowArray();
$db->table('hr_employees')->where(['id' => $managerId, 'company_id' => $company, 'tenant_id' => $tenant])
    ->update(['manager_id' => $staffRecord['id']]); // Simulate a loop already present in legacy data.
$testEdit = [
    'name' => $staffRecord['name'], 'branch_id' => (string) $staffRecord['branch_id'],
    'department_id' => (string) $staffRecord['department_id'], 'designation_id' => (string) $staffRecord['designation_id'],
];
$request->setGlobal('post', array_replace($testEdit, ['name' => 'Synthetic profile edit', 'manager_id' => (string) $managerId]));
$employeeDetails->save($company, (int) $staffRecord['id']);
$editedEmployee = $db->table('hr_employees')->where('id', $staffRecord['id'])->get()->getRowArray();
check($editedEmployee['name'] === 'Synthetic profile edit' && (int) $editedEmployee['manager_id'] === $managerId,
    'An unchanged legacy reporting line allows an unrelated profile edit');
$request->setGlobal('post', $testEdit + ['manager_id' => 'keep']);
$employeeDetails->save($company, (int) $staffRecord['id']);
check($db->table('hr_employees')->where('id', $staffRecord['id'])->get()->getRow()->name === $staffRecord['name'],
    'The current manager option leaves the reporting line alone');
$request->setGlobal('post', [
    'name' => $testManager['name'], 'branch_id' => (string) $testManager['branch_id'],
    'department_id' => (string) $testManager['department_id'], 'designation_id' => (string) $testManager['designation_id'],
    'manager_id' => '',
]);
$employeeDetails->save($company, $managerId);
check($db->table('hr_employees')->where('id', $managerId)->get()->getRow()->manager_id === null,
    'An administrator can clear the reporting assignment to repair a legacy loop');
$draftInput = ['id' => (string) $staffRecord['id'], 'action' => 'deduction-plan', 'label' => 'Synthetic advance',
    'first_month' => $month, 'months' => '10', 'percentage' => '10.25'];
$request->setGlobal('post', array_replace($draftInput, ['id' => (string) $managerId]));
$organization->save($company, 'employees');
check($db->table('hr_employee_deduction_plans')->countAllResults() === 0, 'A new draft requires an effective salary');
$salaryInput = ['id' => (string) $staffRecord['id'], 'action' => 'salary-details',
    'salary_month' => $month, 'monthly_salary' => '30000.05'];
$request->setGlobal('post', $salaryInput);
$organization->save($company, 'employees');
$organization->save($company, 'employees');
$salaries = $db->table('hr_employee_salary_details')->get()->getResultArray();
check(count($salaries) === 1 && (int) $salaries[0]['monthly_minor'] === 3000005, 'Store exact salary once on replay');
check($db->table('hr_admin_audit')->like('after_json', '3000005')->countAllResults() === 0,
    'Salary amounts must stay out of the shared audit feed');
$staffDetails = $employeeDetails->index($company, (int) $staffRecord['id'])->getBody();
$deductionPage = new App\Modules\Employees\Controllers\EmployeeDeductionDraftsController();
$deductionPage->initController($request, service('response', null, false), service('logger'));
$staffDeductionPage = $deductionPage->index($company, (int) $staffRecord['id'])->getBody();
check(str_contains(html_entity_decode($staffDetails), '/employees/' . $staffRecord['id'] . '/payroll')
    && str_contains($staffDeductionPage, 'data-salary-minor="3000005"')
    && str_contains($staffDeductionPage, 'Monthly deduction')
    && ! str_contains($staffDeductionPage, 'name="monthly_salary"')
    && ! str_contains($staffDeductionPage, 'name="salary_month"'),
    'Deduction drafts use the recorded salary for estimates without a salary editor');
$deductionWithoutSalary = $deductionPage->index($company, $managerId)->getBody();
check(str_contains($deductionWithoutSalary, 'Set up salary')
    && str_contains(html_entity_decode($deductionWithoutSalary), "/employees/$managerId/payroll?month=")
    && str_contains(html_entity_decode($deductionWithoutSalary), '&return_to=deductions#salary-structure')
    && ! str_contains($deductionWithoutSalary, 'id="deduction-form"'),
    'Deduction plans open salary setup directly when the employee has no salary');
$nextSalaryMonth = (new DateTimeImmutable($month . '-01'))->modify('+1 month')->format('Y-m');
$request->setGlobal('post', array_replace($salaryInput, ['salary_month' => $nextSalaryMonth, 'monthly_salary' => '40000']));
$deductionPage->save($company, (int) $staffRecord['id']);
check($db->table('hr_employee_salary_details')->countAllResults() === 1,
    'The deduction draft POST cannot create a salary version');
$request->setGlobal('post', $draftInput + ['salary_preview_version' => '-1']);
$deductionPage->save($company, (int) $staffRecord['id']);
check($db->table('hr_employee_deduction_plans')->countAllResults() === 0, 'Reject a stale preview');
$request->setGlobal('post', $draftInput + ['salary_preview_version' => (string) $salaries[0]['id']]);
$deductionPage->save($company, (int) $staffRecord['id']);
$deductionPage->save($company, (int) $staffRecord['id']);
$deduction = $db->table('hr_employee_deduction_plans')->where('employee_id', $staffRecord['id'])->get()->getResultArray();
check(count($deduction) === 1 && (int) $deduction[0]['months'] === 10 && (int) $deduction[0]['percentage_basis_points'] === 1025
    && (int) $deduction[0]['salary_basis_minor'] === 3000005 && (int) $deduction[0]['amount_minor'] === 307501,
    'Store the original salary and rounded estimate without duplicate drafts on replay');
check(str_contains($deductionPage->index($company, (int) $staffRecord['id'])->getBody(), 'INR 30750.10'),
    'Saved draft history shows the sum of rounded monthly amounts');
$staffPayroll = new App\Modules\Payroll\Controllers\EmployeePayrollController();
$staffPayroll->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('get', ['month' => $nextSalaryMonth, 'return_to' => 'deductions']);
$handoffSalaryPage = $staffPayroll->index($company, (int) $staffRecord['id'])->getBody();
check(str_contains($handoffSalaryPage, 'name="return_to" value="deductions"')
    && str_contains($handoffSalaryPage, 'Save and continue to deduction plan'),
    'The salary editor shows where the deduction workflow continues');
$request->setGlobal('get', []);
$request->setGlobal('post', [
    'salary_month' => $nextSalaryMonth, 'monthly_salary' => '40000',
    'basic' => '40000', 'housing' => '0', 'other' => '0', 'reason' => 'Synthetic salary update', 'return_to' => 'deductions',
]);
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
$salaryResponse = $formFilter->after($request, $staffPayroll->save($company, (int) $staffRecord['id']));
$request->removeHeader('X-HRM-Form');
$request->setGlobal('get', ['month' => $nextSalaryMonth]);
$staffSalaryPage = $staffPayroll->index($company, (int) $staffRecord['id'])->getBody();
check(str_contains(html_entity_decode($staffSalaryPage), '/employees/' . $staffRecord['id'] . '/deductions')
    && str_contains($staffSalaryPage, 'compensation-facts') && str_contains(html_entity_decode($staffSalaryPage), '/private/bank')
    && str_contains(html_entity_decode($staffSalaryPage), '/payroll/loans?employee=' . $staffRecord['id']), 'Compensation connects individual salary tools');
check(str_contains($staffSalaryPage, 'Edit statutory settings') && str_contains(html_entity_decode($staffSalaryPage), '/payroll/statutory')
    && str_contains($staffSalaryPage, 'name="profile_id"'), 'Salary history exposes the separate statutory editor');
check($db->table('hr_employee_salary_details')->countAllResults() === 2
    && json_decode($salaryResponse->getBody(), true)['location'] === site_url("organization/$company/employees/{$staffRecord['id']}/deductions#deduction-form")
    && str_contains($staffSalaryPage, 'Fixed pay only') && str_contains($staffSalaryPage, 'INR 30000.05')
    && str_contains($staffSalaryPage, 'INR 40000.00') && str_contains($staffSalaryPage, 'View breakdown')
    && str_contains($deductionPage->index($company, (int) $staffRecord['id'])->getBody(), 'INR 30750.10'),
    'Salary Structure lists existing salary versions and saves new ones without changing saved deduction estimates');
$request->setGlobal('post', ['id' => (string) $staffRecord['id'], 'action' => 'cancel-deduction',
    'plan_id' => (string) $deduction[0]['id'], 'reason' => 'Test cancellation']);
$deductionPage->save($company, (int) $staffRecord['id']);
check($db->table('hr_employee_deduction_plans')->where('id', $deduction[0]['id'])->get()->getRow()->cancelled_at !== null,
    'Cancellation retains deduction history');
$effective = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->modify('+1 day');
$request->setGlobal('post', $assignments + [
    'action' => 'schedule', 'id' => (string) $staffRecord['id'],
    'effective_date' => $effective->format('Y-m-d'), 'reason' => 'Test assignment',
]);
$organization->save($company, 'employees');
$schedule = new App\Modules\Employees\Services\EmployeeSchedule($db);
check($schedule->onDate($staffRecord, $effective->modify('-2 days')->format('Y-m-d')) === null
    && $schedule->onDate($staffRecord, $scheduleDate)['shift']['name'] === 'Example shift'
    && $schedule->onDate($staffRecord, $effective->format('Y-m-d'))['shift']['name'] === 'Example shift',
    'Scheduled assignments take effect on the selected branch date');
$organization->save($company, 'employees');
check(count($schedule->history($staffRecord)) === 2, 'Duplicate dates cannot replace the recorded assignment');
$plannerPage = new App\Modules\Planner\Controllers\PlannerController();
$plannerPage->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('get', ['date' => $effective->format('Y-m-d'), 'branch' => (string) $otherBranch]);
$foreignPlanner = $plannerPage->index($company);
check($foreignPlanner->getStatusCode() === 403 && ! str_contains($foreignPlanner->getBody(), 'New employee updated'),
    'Planner denies a branch outside the selected organization');
$request->setGlobal('get', ['date' => $effective->format('Y-m-d'), 'branch' => (string) $staffRecord['branch_id']]);
$filteredPlanner = $organization->section($company, 'planner')->getBody();
check(str_contains($filteredPlanner, '<details class="filter-panel">') && str_contains($filteredPlanner, '>2 active</span>'),
    'Planner shows active date and branch filters while the panel starts collapsed');
$request->setGlobal('get', []);
check(str_contains($organization->section($company, 'planner')->getBody(), 'New employee updated'),
    'Planner includes active employees for the selected organization');
$start = new DateTimeImmutable('2026-12-08T18:31:00Z');
$attendance->tapIn($staffRecord, bin2hex(random_bytes(16)), $start);
$session = $attendance->open($staffRecord);
$openId = (int) $session['id'];
$breakModel = new App\Modules\Attendance\Models\AttendanceBreakModel($db);
$breakId = (int) $breakModel->insert([
    'tenant_id' => $staffRecord['tenant_id'], 'company_id' => $staffRecord['company_id'], 'employee_id' => $staffRecord['id'],
    'session_id' => $openId, 'start_utc' => $start->modify('+10 minutes')->format(DATE_ATOM),
    'start_key' => bin2hex(random_bytes(16)), 'open_slot' => 1,
]);
$breakOpen = $attendance->dashboard($staffRecord, $start->modify('+20 minutes'));
check($breakOpen['minutes'] === 10 && $breakOpen['breakMinutes'] === 10 && $breakOpen['recordedDays'] === 0,
    'An active break stops contributing to active work and open sessions stay out of the average');
check($breakModel->close($staffRecord, $openId, $breakId, bin2hex(random_bytes(16)), $start->modify('+25 minutes')->format(DATE_ATOM)),
    'The synthetic historical break has a recorded end');
$presenter = new App\Modules\Attendance\Services\AttendanceDashboardPresenter();
$activeAttendancePage = html_entity_decode(view('App\Modules\Attendance\Views\attendance',
    $presenter->prepare($staffRecord, $attendance->dashboard($staffRecord, $start->modify('+26 minutes')), [], null)
        + ['key' => bin2hex(random_bytes(16))]));
check(str_contains($activeAttendancePage, 'action="' . site_url('attendance/out') . '"')
    && str_contains($activeAttendancePage, 'type="submit" data-clock-action="out"')
    && str_contains($activeAttendancePage, 'name="report" rows="3" maxlength="2000"></textarea>')
    && str_contains($activeAttendancePage, 'data-session-state="open"')
    && str_contains($activeAttendancePage, 'Worked today')
    && ! str_contains($activeAttendancePage, 'attendance/break/')
    && ! str_contains($activeAttendancePage, 'attendance/emergency/out')
    && strpos($activeAttendancePage, 'id="session-heading"') < strpos($activeAttendancePage, 'id="profile-heading"'),
    'The open-session dashboard prioritizes Tap Out and offers an optional work summary');
$overnightDashboard = $presenter->prepare($staffRecord, $attendance->dashboard($staffRecord, $start->modify('+1 day')), [], null);
$midnightPage = html_entity_decode(view('App\Modules\Attendance\Views\attendance', $overnightDashboard + ['key' => bin2hex(random_bytes(16))]));
$missedUrl = App\Modules\Attendance\Services\MissedCheckout::requestUrl($openId);
check($overnightDashboard['sessionId'] === (string) $openId && $overnightDashboard['workedToday'] === '0 hr 0 min'
    && $overnightDashboard['sessionStart']['timeLabel'] === $overnightDashboard['sessionStart']['label']
    && $overnightDashboard['punches'][0]['event'] === null
    && str_contains($midnightPage, $missedUrl) && ! str_contains($midnightPage, 'action="' . site_url('attendance/out') . '"'),
    'An expired session shows a correction link in place of the Tap Out form');
$midnight = $start->setTimezone(new DateTimeZone($session['timezone']))->modify('tomorrow');
$blockedKey = bin2hex(random_bytes(16));
check(! App\Modules\Attendance\Services\MissedCheckout::expired($session, $midnight->modify('-1 second')),
    'Tap Out remains available through the final second of the branch work date');
for ($attempt = 0; $attempt < 2; $attempt++) {
    try {
        $attendance->tapOut($staffRecord, $openId, $blockedKey, 'Do not log this work summary', $midnight);
        throw new RuntimeException('Tap Out at midnight was accepted.');
    } catch (App\Modules\Attendance\Services\MissedCheckout $error) {
        check($error->sessionId === $openId, 'The rejection identifies the employee’s open session');
    }
}
$blocked = $db->table('hr_admin_audit')->where(['action' => 'attendance.tap_out_blocked', 'subject_id' => $openId])->get()->getResultArray();
$blockedDetails = json_decode($blocked[0]['after_json'] ?? 'null', true);
check(count($blocked) === 1 && (int) $blocked[0]['actor_id'] === (int) $staff->id && (int) $blocked[0]['branch_id'] === (int) $session['branch_id']
    && $blockedDetails['work_date'] === $session['work_date'] && $blockedDetails['attempted_at_utc'] === $midnight->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM)
    && ! str_contains($blocked[0]['after_json'], 'Do not log this work summary') && ! str_contains($blocked[0]['after_json'], $blockedKey)
    && $attendance->open($staffRecord)['out_utc'] === null,
    'Blocked Tap Out is audited once per attempt and does not record a checkout or a private work summary');
$previousViewer = auth()->user();
auth()->logout();
auth('session')->login($staff);
$expiredTapController = new App\Modules\Attendance\Controllers\Attendance();
$expiredTapController->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('post', ['session_id' => (string) $openId, 'request_key' => $blockedKey]);
$request->setHeader('X-HRM-Form', '1');
$missedResponse = $formFilter->after($request, $expiredTapController->tapOut());
$request->removeHeader('X-HRM-Form');
check(json_decode($missedResponse->getBody(), true)['location'] === $missedUrl, 'A late submission opens Attendance Corrections through shared AJAX');
$request->setGlobal('get', ['session' => (string) $openId]);
$missedPageController = new App\Modules\Attendance\Controllers\EmployeeCorrectionsController();
$missedPageController->initController($request, service('response', null, false), service('logger'));
$missedPage = $missedPageController->index()->getBody();
check(str_contains($missedPage, 'value="missed_tap_out"')
    && str_contains($missedPage, 'name="session_id"')
    && ! str_contains($missedPage, 'name="in_local"')
    && str_contains($missedPage, 'type="time" name="out_local"') && str_contains($missedPage, 'name="reason"')
    && str_contains($missedPage, display_date($session['work_date'])), 'Late checkout asks for only the time and reason on the original work date');
$request->setGlobal('get', []);
auth()->logout();
auth('session')->login($previousViewer);
$checkout = bin2hex(random_bytes(16));
$attendance->tapOut($staffRecord, $openId, $checkout, 'Checked the branch inventory', $start->modify('+1 hour'));
$attendance->tapOut($staffRecord, $openId, $checkout, 'Checked the branch inventory', $start->modify('+2 hours'));
$panelScope = ['tenant_id' => $staffRecord['tenant_id'], 'company_id' => $staffRecord['company_id']];
$panelAlternatives = [];
foreach (['department', 'designation', 'shift', 'weekly_off'] as $panelKind) {
    $db->table('hr_org_catalog')->insert($panelScope + [
        'kind' => $panelKind, 'name' => 'Unrelated ' . $panelKind, 'permissions' => '[]',
    ]);
    $panelAlternatives[] = (int) $db->insertID();
}
$panelModel = new App\Modules\Employees\Models\EmployeeModel($db);
$panelAssignments = $panelModel->dashboardAssignments($panelScope + [
    'department_id' => $department, 'designation_id' => $designation,
    'shift_id' => $assignments['shift_id'], 'weekly_off_id' => $assignments['weekly_off_id'],
]);
check($panelAssignments['department']['name'] === 'Operations' && $panelAssignments['designation']['name'] === 'Supervisor'
    && $panelAssignments['shift']['name'] === 'Example shift' && $panelAssignments['weekly_off']['name'] === 'Example weekly_off',
    'Employee assignments use the saved ID in each category even with multiple choices');
check($panelModel->dashboardAssignments($panelScope) === []
    && $panelModel->dashboardAssignments($panelScope + ['department_id' => $designation, 'designation_id' => $department]) === []
    && $panelModel->dashboardAssignments(['company_id' => $company + 999] + $panelScope + ['department_id' => $department]) === [],
    'Missing, mismatched and cross-company assignment IDs cannot populate the employee panel');
$daily = $attendance->dashboard($staffRecord, $start->modify('+1 hour'));
check($daily['minutes'] === 45 && $daily['breakMinutes'] === 15 && $daily['averageMinutes'] === 45
    && $daily['recordedDays'] === 1 && count($daily['sessions'][0]['breaks']) === 1
    && $daily['assignments']['designation']['name'] === 'Supervisor', 'Employee dashboard uses completed sessions and scoped profile data');
$attendancePage = view('App\Modules\Attendance\Views\attendance',
    $presenter->prepare($staffRecord, $daily, $attendance->recent($staffRecord), null) + ['key' => bin2hex(random_bytes(16))]);
foreach (['in' => $attendancePage, 'out' => $activeAttendancePage] as $direction => $clockPage) {
    check(preg_match('/<dl class="attendance-dashboard-facts attendance-punch-summary">.*?<\/dl>\s*<button[^>]*data-clock-action="' . $direction . '"/s', $clockPage) === 1,
        'First Tap In and Last Tap Out render immediately above the active clock button');
}
check(str_contains($attendancePage, 'My profile') && str_contains($attendancePage, '0 hr 45 min')
    && str_contains($attendancePage, '7-day work average') && str_contains($attendancePage, 'Break ended')
    && str_contains($attendancePage, 'data-session-state="closed"') && str_contains($attendancePage, 'Last Tap Out')
    && str_contains($attendancePage, 'Tap Out') && str_contains($attendancePage, 'data-tone="amber"'),
    'Employee dashboard renders semantic colors alongside the profile, work totals, and timeline labels');
auth()->logout();
auth('session')->login($staff);
$employeeDashboard = new App\Modules\Attendance\Controllers\EmployeeDashboardController();
$employeeDashboard->initController($request, service('response', null, false), service('logger'));
$selfService = $employeeDashboard->index();
check(substr_count($selfService->getBody(), 'class="mobile-drawer"') === 1
    && str_contains($selfService->getBody(), 'data-drawer-close')
    && str_contains($selfService->getBody(), 'aria-label="Mobile workspace modules"')
    && substr_count($selfService->getBody(), 'class="module-nav"') === 2,
    'Employee workspace retains the desktop rail and a single mobile navigation disclosure for drawer enhancement');
check($selfService->getStatusCode() === 200 && str_contains($selfService->getBody(), 'My attendance')
    && str_contains($selfService->getBody(), 'No upcoming leave') && str_contains($selfService->getBody(), 'Quick links')
    && str_contains($selfService->getHeaderLine('Cache-Control'), 'no-store'),
    'The normal dashboard endpoint renders the signed-in employee and disables caching');
$selfProfile = new App\Modules\Employees\Controllers\ProfileRequestsController();
$selfProfile->initController($request, service('response', null, false), service('logger'));
$selfProfileMarkup = $selfProfile->mine()->getBody();
$selfProfileBody = html_entity_decode($selfProfileMarkup);
foreach ([$selfService->getBody(), $selfProfileBody] as $panelHtml) {
    check(str_contains($panelHtml, 'Operations') && str_contains($panelHtml, 'Supervisor')
        && ! str_contains($panelHtml, 'Unrelated '), 'Dashboard and My profile show only the linked employee assignments');
}
$db->table('hr_org_catalog')->where($panelScope)->whereIn('id', $panelAlternatives)->delete();
check(str_contains($selfService->getBody(), '37.50') && str_contains($selfProfileBody, 'class="record-toolbar"')
    && str_contains($selfProfileBody, 'href="#profile-request-form" data-editor-trigger')
    && $sensitive->index($company, (int) $employee['id'], 'bank')->getStatusCode() === 403,
    'Employees see their saved hours and shared profile editor while bank administration stays restricted');
check(str_contains($selfProfileBody, 'href="#photo-form" data-editor-trigger')
    && str_contains($selfProfileBody, 'action="' . site_url('my-profile/photo') . '"')
    && str_contains($selfProfileBody, 'enctype="multipart/form-data"'),
    'My profile exposes the shared photo upload editor');
check(str_contains($selfProfileBody, 'Employee number') && str_contains($selfProfileBody, 'Supervisor')
    && str_contains($selfProfileBody, 'Example shift') && str_contains($selfProfileBody, (string) $staff->email)
    && str_contains($selfProfileBody, '06-05-1995') && str_contains($selfProfileBody, 'Sibling'),
    'My profile shows the employee’s own work setup, account email fallback, and personal details');
check(str_contains($selfProfileBody, 'class="self-profile-portrait"')
    && str_contains($selfProfileBody, '<nav class="self-profile-jump" aria-label="Profile sections">')
    && str_contains($selfProfileBody, 'href="#my-contact"') && str_contains($selfProfileBody, 'href="#my-documents"')
    && str_contains($selfProfileBody, 'href="#my-profile-requests"')
    && str_contains($selfProfileBody, '<legend>Contact and address</legend>')
    && str_contains($selfProfileBody, '<legend>Emergency contact</legend>')
    && str_contains($selfProfileBody, 'name="emergency_phone"') && ! str_contains($selfProfileBody, 'data-native-submit'),
    'My Profile preserves section links and the shared contact request form with grouped editable fields');

$selfServiceSection = (new App\Modules\Access\Services\WorkspaceNavigation())
    ->forAccount((int) $staff->id, false, 'my-attendance')['sections'][0];
$employeeMenuLinks = $selfServiceSection['links'];
foreach ($selfServiceSection['groups'] as $group) {
    foreach ($group['sections'] as $section) {
        array_push($employeeMenuLinks, ...$section['links']);
    }
}
$employeeMenuRoutes = service('routes')->loadRoutes()->getRoutes('GET');
$siteRoot = rtrim(site_url('/'), '/') . '/';
$request->setGlobal('get', []);
foreach ($employeeMenuLinks as $menuLink) {
    $route = substr($menuLink['url'], strlen($siteRoot));
    $handler = $employeeMenuRoutes[$route] ?? null;
    check(str_starts_with($menuLink['url'], $siteRoot) && is_string($handler), "The employee menu route $route must exist");
    [$controllerClass, $method] = explode('::', $handler, 2);
    $controller = new $controllerClass();
    $controller->initController($request, service('response', null, false), service('logger'));
    $page = $controller->$method();
    check($page->getStatusCode() === 200 && str_contains($page->getBody(), 'class="workspace-heading"')
        && str_contains($page->getBody(), 'data-workspace-scope="self-service"'),
        "The employee menu route $route renders the shared self-service layout");
}

$photoUploadRequest = new class(config('App'), $request->getUri(), null, $request->getUserAgent()) extends CodeIgniter\HTTP\IncomingRequest {
    public function getFile(string $fileID)
    {
        if ($fileID !== 'photo') {
            return null;
        }

        // CLI fixtures bypass PHP's HTTP upload check while exercising the real validation and storage.
        return new class(FCPATH . App\Modules\Employees\Services\EmployeePhoto::DEFAULT_IMAGE, 'fixture.png') extends CodeIgniter\HTTP\Files\UploadedFile {
            public function isValid(): bool
            {
                return true;
            }
        };
    }
};
$photoUploadRequest->setMethod('POST');
$photoUploadRequest->setHeader('X-HRM-Form', '1');
$photoUploadRequest->setGlobal('post', ['employee_id' => (string) $managerId]);
$selfPhotoController = new App\Modules\Employees\Controllers\EmployeePhotoController();
$selfPhotoController->initController($photoUploadRequest, service('response', null, false), service('logger'));
$photoUploadResponse = $formFilter->after($photoUploadRequest, $selfPhotoController->saveMine());
check($photoUploadResponse->getStatusCode() === 200
    && json_decode($photoUploadResponse->getBody(), true)['location'] === site_url('my-profile')
    && str_starts_with($selfPhotoController->mine()->getBody(), "\xFF\xD8")
    && (new App\Modules\Employees\Models\EmployeeSensitiveRecordModel($db))->findForOwner(
        ['id' => $managerId] + $staffRecord, false, 'photo',
    ) === null,
    'The AJAX upload saves and serves only the signed-in employee photo');
auth()->logout();
auth('session')->login($orgAdmin);
check($selfPhotoController->saveMine()->getStatusCode() === 403,
    'An account without an active employee record cannot upload through My profile');
$updatedDirectory = $organization->section($company, 'employees')->getBody();
$staffCardPhoto = esc(site_url("organization/$company/employees/{$staffRecord['id']}/photo/image"), 'attr');
check(substr_count($updatedDirectory, 'src="' . $staffCardPhoto . '"') === 1,
    'The saved self-service photo replaces the default portrait in Cards');
$db->table('hr_employees')->insert(['tenant_id' => $tenant, 'company_id' => $other,
    'branch_id' => $otherBranch, 'user_id' => $adminId, 'name' => 'Employee from another organization']);
$attendance->tapIn($attendance->employee($adminId), bin2hex(random_bytes(16)), $start);
$branchesToday = (new App\Modules\Attendance\Models\AttendanceReviewModel($db))->todayByBranch(['tenant_id' => $tenant, 'company_id' => $company], $start);
check(array_sum(array_column($branchesToday, 'recorded')) === 1 && ! in_array($otherBranch, array_column($branchesToday, 'id')),
    'Branch attendance totals exclude other organizations');
$exportFilters = ['date' => $session['work_date'], 'branch' => (string) $allowed, 'q' => null, 'status' => 'closed', 'page' => 2];
$exportRows = (new App\Modules\Attendance\Models\AttendanceReviewModel($db))->listing(['tenant_id' => $tenant, 'company_id' => $company], $exportFilters, true);
check(count($exportRows) === 1 && $exportRows[0]['employee'] === 'New employee updated',
    'Attendance export applies the same scope and filters without the current page offset');
$request->setGlobal('get', ['date' => '2026-12-09', 'status' => 'closed']);
$reportPage = $organization->section($company, 'attendance')->getBody();
check(str_contains($reportPage, 'Checked the branch inventory'), 'Review uses the recorded local work date');
check(str_contains($reportPage, 'data-org-record-list="organization-attendance-sessions"')
    && str_contains($reportPage, 'Open sessions across dates') && str_contains($reportPage, 'attendance-report-')
    && str_contains($reportPage, 'Export CSV') && str_contains($reportPage, 'Name or employee number'),
    'Attendance review renders List and Cards with scoped shortcuts, the report editor, and date-filtered export');
$statusNavigation = html_entity_decode($reportPage, ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($statusNavigation, 'aria-label="Attendance session status"')
    && str_contains($statusNavigation, 'date=2026-12-09&status=closed" aria-current="page"')
    && str_contains($statusNavigation, 'date=2026-12-09&status=corrected'),
    'Attendance status shortcuts preserve the selected work date and identify the active status');
$request->setGlobal('get', ['date' => '2026-12-09', 'status' => 'missing']);
$missingNavigation = html_entity_decode($organization->section($company, 'attendance')->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($missingNavigation, 'date=2026-12-09&status=missing" aria-current="page"')
    && str_contains($missingNavigation, 'value="missing" selected')
    && ! str_contains($missingNavigation, 'Checked the branch inventory'),
    'A bookmarked Missing Tap Out filter selects its tab and excludes completed sessions');
$numberFilters = array_replace($exportFilters, ['q' => 'NR-0018']);
$reviewSessions = new App\Modules\Attendance\Models\AttendanceReviewModel($db);
$sessionReviewScope = ['tenant_id' => $tenant, 'company_id' => $company];
check(count($reviewSessions->listing($sessionReviewScope, $numberFilters, true, [$allowed])) === 1
    && $reviewSessions->listing($sessionReviewScope, $numberFilters, true, []) === [],
    'Employee number search preserves the attendance branch allowlist');
$dailyPage = new App\Modules\Attendance\Controllers\DailyAttendanceController();
$dailyPage->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('get', ['date' => '2026-12-09', 'branch' => (string) $allowed, 'q' => 'NR-0018']);
$dailyHtml = $dailyPage->index($company)->getBody();
check(str_contains($dailyHtml, '09-12-2026 overview') && str_contains($dailyHtml, 'attendance-daily-card')
    && str_contains($dailyHtml, 'NR-0018') && str_contains($dailyHtml, 'data-record-editor')
    && str_contains($dailyHtml, 'name="leave_id"') === false && str_contains($dailyHtml, 'name="request_key"'),
    'Daily attendance renders the searched employee in Cards and the authorized leave recording editor');
check(substr_count($dailyHtml, '0h 45m') === 2 && str_contains($dailyHtml, 'Working hours')
    && substr_count($dailyHtml, 'data-punch-direction="in"') >= 2
    && substr_count($dailyHtml, 'data-punch-direction="out"') >= 2,
    'Daily attendance shows both punches and subtracts the recorded break in List and Cards');
$dailyRoster = new App\Modules\Attendance\Models\AttendanceRosterModel($db);
check($dailyRoster->employees($sessionReviewScope, [], $allowed, 1, 'NR-0018') === [],
    'Daily attendance search cannot override the authorized branch allowlist');
$request->setGlobal('get', ['status' => 'open']);
$reportPage = $organization->section($company, 'attendance')->getBody();
check(! str_contains($reportPage, 'Employee from another organization')
    && ! str_contains($reportPage, 'Checked the branch inventory'), 'Attendance filters and organization scope must both be enforced');
$request->setGlobal('get', []);
$request->setGlobal('post', ['timezone' => 'Asia/Dubai']);
$organization->save($company, 'settings');
check($db->table('hr_companies')->where('id', $company)->get()->getRow()->timezone === 'Asia/Dubai', 'Organization default time zone must be saved');
$invitationWithDefaults = html_entity_decode($organization->section($company, 'users')->getBody());
check(str_contains($invitationWithDefaults, 'data-user-invitation')
    && str_contains($invitationWithDefaults, 'label="Built-in roles"')
    && str_contains($invitationWithDefaults, 'value="hr" data-invite-scope="optional"')
    && str_contains($invitationWithDefaults, 'value="branch_manager" data-invite-scope="required"')
    && str_contains($invitationWithDefaults, '/roles#new-role')
    && ! str_contains($invitationWithDefaults, 'label="Custom roles"')
    && ! str_contains($invitationWithDefaults, '<option value="org_admin"')
    && ! str_contains($invitationWithDefaults, '<option value="employee"'),
    'The invitation form explains how to add custom roles and keeps built-in roles with separate invitation workflows out of the picker');
$request->setGlobal('post', ['name' => 'Office administrator', 'permissions' => ['branches', 'employees', 'users']]);
$organization->save($company, 'roles');
$role = $db->table('hr_org_catalog')->where(['company_id' => $company, 'kind' => 'role'])->get()->getRowArray();
check(json_decode($role['permissions'], true) === ['branches', 'employees'], 'Custom roles must not delegate user administration');
$invitationWithCustom = html_entity_decode($organization->section($company, 'users')->getBody());
check(str_contains($invitationWithCustom, 'label="Custom roles"')
    && str_contains($invitationWithCustom, 'value="custom_' . $role['id'] . '" data-invite-scope="organization"')
    && str_contains($invitationWithCustom, 'Office administrator'),
    'Saved custom roles are offered in the invitation form with organization-wide scope');
$request->setGlobal('post', ['role' => 'custom_' . $role['id'], 'email' => 'delegate@example.test']);
$organization->save($company, 'users');
$admin->accept(session()->getFlashdata('invite_code'), null, bin2hex(random_bytes(16)));
$delegate = $users->findByCredentials(['email' => 'delegate@example.test']);
auth()->logout();
auth('session')->login($delegate);
check($organization->section($company, 'branches')->getStatusCode() === 200, 'Custom role must enable granted section');
$delegateOverview = $organization->section($company, 'overview')->getBody();
check(str_contains($delegateOverview, 'Active branches') && ! str_contains($delegateOverview, 'Pending invitations'),
    'Overview must limit metrics to the delegate permissions');
$delegateEmployees = $organization->section($company, 'employees');
check($sensitive->index($company, (int) $employee['id'], 'bank')->getStatusCode() === 403
    && $sensitive->save($company, (int) $employee['id'], 'identity')->getStatusCode() === 403,
    'Employee administration alone does not grant bank or identity access');
check($employeeRoster->accessHolders($company)->getStatusCode() === 403
    && ! str_contains($delegateEmployees->getBody(), '>Access holders<'), 'Employee-only access does not expose the grants roster');
check($delegateEmployees->getStatusCode() === 200 && ! str_contains($delegateEmployees->getBody(), 'data-employee-deductions'),
    'Employee administration without payroll inputs must not expose salary data');
check(! str_contains($delegateEmployees->getBody(), 'name="monthly_salary"'), 'The onboarding salary fields require payroll access');
$employeeDetails->initController($request, service('response', null, false), service('logger'));
$delegateDetails = $employeeDetails->index($company, (int) $employee['id'])->getBody();
check(str_contains($delegateDetails, 'Employee actions') && ! str_contains($delegateDetails, '<h3>Compensation</h3>')
    && ! str_contains($delegateDetails, '<h3>Document status</h3>') && ! str_contains($delegateDetails, '<h3>Current salary structure</h3>')
    && ! str_contains($delegateDetails, 'Private documents') && ! str_contains($delegateDetails, 'Deduction drafts'),
    'The employee page respects the payroll and private document permissions');
$request->setGlobal('post', array_replace($newEmployee, ['email' => 'unauthorized-salary@example.test']) + ['salary_month' => $month]);
$organization->save($company, 'employees');
check($db->table('hr_employee_onboarding')->where('email', 'unauthorized-salary@example.test')->countAllResults() === 0,
    'Forged salary fields must be rejected during employee creation');
$request->setGlobal('post', array_replace($salaryInput, ['id' => (string) $managerId]));
$organization->save($company, 'employees');
check($db->table('hr_employee_salary_details')->where('employee_id', $managerId)->countAllResults() === 0,
    'Employee management without payroll inputs cannot save salary');
check($organization->save($company, 'users')->getStatusCode() === 403, 'Custom role must not grant invitation access');
check($organization->section($company, 'attendance')->getStatusCode() === 403, 'Delegated branch permissions must not reveal attendance reports');

$managerCode = $admin->invite((int) $orgAdmin->id, $company, $allowed, 'branch_manager', 'branch-manager@example.test');
$admin->accept($managerCode, null, bin2hex(random_bytes(16)));
$manager = $users->findByCredentials(['email' => 'branch-manager@example.test']);
auth()->logout();
auth('session')->login($manager);
$request->setGlobal('get', ['date' => $session['work_date']]);
$managerPage = $organization->section($company, 'attendance')->getBody();
check(str_contains($managerPage, 'Checked the branch inventory') && ! str_contains($managerPage, 'Private'),
    'Branch manager attendance shows assigned branches and their records');
$request->setGlobal('get', ['date' => $session['work_date'], 'branch' => (string) $private]);
$filteredPage = $organization->section($company, 'attendance')->getBody();
check(! str_contains($filteredPage, 'Checked the branch inventory') && ! str_contains($filteredPage, 'Private'),
    'A branch filter cannot bypass an assigned branch grant');
check(! str_contains($organization->section($company, 'planner')->getBody(), 'Private'),
    'Planner omits unassigned branches');
$access = App\Modules\Access\Services\AdminAccess::organizationAccess((int) $manager->id,
    $db->table('hr_companies')->where('id', $company)->get()->getRowArray());
$review = new App\Modules\Attendance\Models\AttendanceReviewModel($db);
check($review->listing(['tenant_id' => $tenant, 'company_id' => $company],
    array_replace($exportFilters, ['branch' => (string) $private]), true, App\Modules\Access\Services\AdminAccess::branchesFor($access, 'attendance')) === [],
    'CSV export honors the same branch grant');
check($organization->section($company, 'employees')->getStatusCode() === 403
    && $organization->section($company, 'audit')->getStatusCode() === 403,
    'Branch reporting does not grant employee administration or access history');
$managerGrant = $db->table('hr_access_grants')->where(['user_id' => $manager->id, 'role' => 'branch_manager'])->get()->getRowArray();
$admin->revoke((int) $orgAdmin->id, 'hr_access_grants', (int) $managerGrant['id']);
check($organization->section($company, 'attendance')->getStatusCode() === 403, 'Revocation takes effect on the next request');
$admin->restoreGrant((int) $orgAdmin->id, ['tenant_id' => $tenant, 'company_id' => $company], (int) $managerGrant['id']);
$attendanceCompany = $db->table('hr_companies')->where('id', $company)->get()->getRowArray();
$attendanceScope = ['tenant_id' => $tenant, 'company_id' => $company];
$workDay = $effective;
while ((int) $workDay->format('N') > 5) {
    $workDay = $workDay->modify('+1 day');
}
$workDate = $workDay->format('Y-m-d');
$shiftStart = $workDay->setTime(9, 0);
$shiftEnd = $workDay->setTime(17, 0);
$dayStatus = new App\Modules\Attendance\Services\AttendanceDayStatus($db);
check($dayStatus->evaluate($staffRecord, $workDate, $shiftStart->modify('+1 minute'))['label'] === 'Awaiting Tap In'
    && $dayStatus->evaluate($staffRecord, $workDate, $shiftEnd->modify('+1 minute'))['label'] === 'Absent',
    'Absence waits until the scheduled checkout on the same date');
$leaveDays = new App\Modules\Attendance\Services\AttendanceLeaveDays($db);
$leaveDays->record($attendanceCompany, $attendanceScope, (int) $staffRecord['id'], (int) $manager->id, $workDate,
    'full', 'Synthetic decision 001', bin2hex(random_bytes(16)));
$leaveStatus = $dayStatus->evaluate($staffRecord, $workDate, $shiftEnd->modify('+1 minute'));
check($leaveStatus['label'] === 'On approved leave' && ! $leaveStatus['late'], 'A full approved day excludes absence and lateness');
$leaveDays->revoke($attendanceCompany, $attendanceScope, [$allowed], (int) $manager->id, (int) $leaveStatus['leave']['id'], 'Synthetic reversal');
$leaveDays->record($attendanceCompany, $attendanceScope, (int) $staffRecord['id'], (int) $manager->id, $workDate,
    'second_half', 'Synthetic decision 002', bin2hex(random_bytes(16)));
check($dayStatus->evaluate($staffRecord, $workDate, $shiftStart->modify('+4 hours 1 minute'))['label'] === 'Absent',
    'A second-half leave day uses the scheduled midpoint as the end of the expected work period');
$arrival = $shiftStart->modify('+15 minutes');
$attendance->tapIn($staffRecord, bin2hex(random_bytes(16)), $arrival);
$missingCheckout = $attendance->open($staffRecord);
check($dayStatus->evaluate($staffRecord, $workDate, $shiftEnd)['label'] === 'Missing checkout',
    'An open session remains unresolved after expected checkout');
$corrections = new App\Modules\Attendance\Services\AttendanceCorrections($db);
$correctionKey = bin2hex(random_bytes(16));
$proposedEnd = $shiftStart->modify('+4 hours')->format('Y-m-d\TH:i');
$missedTime = $shiftEnd->modify('tomorrow');
try {
    $attendance->tapOut($staffRecord, (int) $missingCheckout['id'], bin2hex(random_bytes(16)), '', $missedTime);
    throw new RuntimeException('The unresolved checkout crossed midnight.');
} catch (App\Modules\Attendance\Services\MissedCheckout) {
    check($attendance->open($staffRecord)['out_utc'] === null, 'Review is required before the overdue session can close');
}
$followingDay = $workDay->modify('+1 day')->setTime(11, 0);
$followingKey = bin2hex(random_bytes(16));
$corrections->request($staffRecord, null, '', $followingDay->format('Y-m-d\TH:i'), $followingDay->modify('+2 hours')->format('Y-m-d\TH:i'),
    'Synthetic later work date with no recorded punch', $followingKey, $followingDay->modify('+3 hours'), 'late_tap_in', matchSubmittedTimes: true);
$following = (new App\Modules\Attendance\Models\AttendanceCorrectionModel($db))->replay($staffRecord, $followingKey);
check($following !== null && $following['session_id'] === null && $following['work_date'] === $followingDay->format('Y-m-d')
    && $attendance->open($staffRecord)['out_utc'] === null,
    'A later work date can be submitted even when no tap exists and a prior date still has an open checkout');
$corrections->decide($attendanceCompany, $attendanceScope, [$allowed], (int) $manager->id, (int) $following['id'],
    'rejected', 'Synthetic work date test complete');
$corrections->request($staffRecord, (int) $missingCheckout['id'], '', '', substr($proposedEnd, 11),
    'Missed Tap Out after shift handover', $correctionKey, $missedTime, 'missed_tap_out');
$corrections->request($staffRecord, null, '', $arrival->format('Y-m-d\TH:i'), $proposedEnd,
    'Missed Tap Out after shift handover', $correctionKey, $missedTime, 'missed_tap_out', matchSubmittedTimes: true);
$corrections->request($staffRecord, (int) $missingCheckout['id'], '', '', $proposedEnd,
    'Missed Tap Out after shift handover', $correctionKey, $missedTime, 'missed_tap_out');
$pending = $db->table('hr_attendance_corrections')->where(['employee_id' => $staffRecord['id'], 'status' => 'pending'])->get()->getResultArray();
check(count($pending) === 1 && $pending[0]['request_type'] === 'missed_tap_out' && $pending[0]['in_utc'] === $missingCheckout['in_utc']
    && (int) $pending[0]['session_id'] === (int) $missingCheckout['id']
    && $dayStatus->evaluate($staffRecord, $workDate, $shiftEnd)['label'] === 'Correction pending',
    'A missed checkout matches the open session by date, keeps the recorded Tap In and replays safely');
$correctionId = (int) $pending[0]['id'];
$correctionQueue = new App\Modules\Attendance\Models\AttendanceCorrectionModel($db);
$previewAccess = ['branches' => [$allowed], 'reviewBranches' => [$allowed]];
$previewRows = $correctionQueue->pendingPreview($attendanceScope, $previewAccess, (int) $manager->id);
check((int) $previewRows[0]['id'] === $correctionId && ! array_key_exists('reason', $previewRows[0])
    && $correctionQueue->pendingPreview($attendanceScope, $previewAccess, (int) $staff->id) === []
    && $correctionQueue->pendingPreview($attendanceScope, ['branches' => [$private], 'reviewBranches' => [$private]], (int) $manager->id) === [],
    'Dashboard previews exclude private notes, another branch and self-review');
check(count($correctionQueue->queue($attendanceScope, [$allowed], [$allowed], (int) $manager->id, 0)) === 1
    && $correctionQueue->queue($attendanceScope, [$private], [$private], (int) $manager->id, 0) === []
    && $correctionQueue->queue($attendanceScope, [$allowed], [$allowed], (int) $staff->id, 0) === [],
    'The correction inbox excludes other branches and the reviewer’s own requests');
foreach ([[$private, (int) $manager->id], [$allowed, (int) $staff->id]] as [$scopeBranch, $actor]) {
    try {
        $corrections->decide($attendanceCompany, $attendanceScope, [$scopeBranch], $actor, $correctionId, 'approved', 'Synthetic review');
        throw new RuntimeException('An unauthorized reviewer approved a correction.');
    } catch (DomainException) {
        // The branch and self-review policies are checked on the write path.
    }
}
$corrections->decide($attendanceCompany, $attendanceScope, [$allowed], (int) $manager->id, $correctionId, 'approved', 'Checked handover');
$corrections->decide($attendanceCompany, $attendanceScope, [$allowed], (int) $manager->id, $correctionId, 'approved', 'Checked handover');
$correctionAudit = array_column($db->table('hr_admin_audit')->where('subject_id', $correctionId)
    ->whereIn('action', ['attendance_correction.requested', 'attendance_correction.approved'])->get()->getResultArray(), null, 'action');
check(count($correctionAudit) === 2
    && (int) $correctionAudit['attendance_correction.requested']['actor_id'] === (int) $staff->id
    && (int) $correctionAudit['attendance_correction.approved']['actor_id'] === (int) $manager->id
    && json_decode($correctionAudit['attendance_correction.approved']['after_json'], true)['proposed_out_utc'] === $pending[0]['out_utc'],
    'The correction audit links the submitted end time and the independent decision to the original session');
$finalStatus = $dayStatus->evaluate($staffRecord, $workDate, $shiftEnd, includeTimeTotals: true);
check($correctionQueue->pendingPreview($attendanceScope, $previewAccess, (int) $manager->id) === []
    && $correctionQueue->queue($attendanceScope, [$allowed], [$allowed], (int) $manager->id, 0) === []
    && $correctionQueue->queue($attendanceScope, [$allowed], [$allowed], (int) $manager->id, 0, true)[0]['status'] === 'approved',
    'Approved decisions leave the pending queue and appear in reviewed history');
check($finalStatus['label'] === 'Present' && $finalStatus['late'] && $attendance->open($staffRecord) === null,
    'An approved correction supplies the effective checkout and leaves late as an independent flag');
check($finalStatus['tapIn'] !== null && $finalStatus['tapOut'] !== null
    && $finalStatus['hasApprovedCorrection'] && $finalStatus['workingMinutes'] > 0 && ! $finalStatus['openSession'],
    'Daily attendance working hours use the approved checkout');
$unchangedTap = $db->table('hr_attendance_sessions')->where('id', $missingCheckout['id'])->get()->getRowArray();
check($unchangedTap['in_utc'] === $missingCheckout['in_utc'] && $unchangedTap['out_utc'] === null,
    'Correction approval preserves both original tap fields');
$correctedRows = $reviewSessions->listing($attendanceScope, array_replace($exportFilters, [
    'date' => $workDate, 'status' => 'corrected',
]), true, [$allowed]);
$correctedCells = (new App\Modules\Attendance\Services\AttendanceReviewPresenter())
    ->sessions($correctedRows, [])['collection']['rows'][0]['cells'];
check(count($correctedRows) === 1 && $correctedCells[2]['recorded'] === null
    && $correctedCells[2]['approved'] !== null && $correctedCells[4]['badge'] === 'Corrected',
    'The corrected-only filter shows approved checkout separately from the original missing punch');
$recentClock = $presenter->prepare($staffRecord, $attendance->dashboard($staffRecord, $shiftEnd), $attendance->recent($staffRecord), null);
$correctedSession = array_column($recentClock['recentSessions'], null, 'id')[(int) $missingCheckout['id']];
check($correctedSession['start']['name'] === 'Approved start' && $correctedSession['start']['instant'] === $pending[0]['in_utc']
    && $correctedSession['end']['name'] === 'Approved end' && $correctedSession['end']['instant'] === $pending[0]['out_utc'],
    'Recent sessions shows both ends of the approved interval');
$otherDay = $workDay->modify('+1 day')->setTime(9, 0);
$otherDate = $otherDay->format('Y-m-d');
try {
    $nightStart = $otherDay->setTime(23, 55);
    $nightEnd = $nightStart->modify('+20 minutes');
    $corrections->request($staffRecord, null, '', $nightStart->format('Y-m-d\TH:i'), $nightEnd->format('Y-m-d\TH:i'),
        'Synthetic overnight correction', bin2hex(random_bytes(16)), $nightEnd, 'missing_day');
    throw new RuntimeException('An overnight correction was accepted.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'same local work date'), 'New corrections reject a checkout on the following local date');
}
$corrections->request($staffRecord, null, '', $otherDay->format('Y-m-d\TH:i'),
    $otherDay->modify('+2 hours')->format('Y-m-d\TH:i'), 'Both taps were missed', bin2hex(random_bytes(16)), $otherDay->modify('+3 hours'), 'missing_day');
$newSessionRequest = $db->table('hr_attendance_corrections')->where([
    'employee_id' => $staffRecord['id'], 'work_date' => $otherDate, 'status' => 'pending',
])->get()->getRowArray();
$reportFilters = ['date' => $otherDate, 'branch' => (string) $allowed, 'q' => null, 'status' => 'closed', 'page' => 1];
$review = new App\Modules\Attendance\Models\AttendanceReviewModel($db);
check($review->listing($attendanceScope, $reportFilters, true, [$allowed]) === [], 'Pending intervals do not count as recorded work');
$corrections->decide($attendanceCompany, $attendanceScope, [$allowed], (int) $manager->id, (int) $newSessionRequest['id'],
    'approved', 'Matched work handover');
$approvedRows = $review->listing($attendanceScope, $reportFilters, true, [$allowed]);
check(count($approvedRows) === 1 && $approvedRows[0]['in_utc'] === null && $approvedRows[0]['corrected_out_utc'] !== null
    && $review->listing($attendanceScope, $reportFilters, true, [$private]) === [],
    'Approved missing sessions appear in the scoped reports without fabricated taps');
$staleDay = $otherDay->modify('+2 days');
$staleDate = $staleDay->format('Y-m-d');
$attendance->tapIn($staffRecord, bin2hex(random_bytes(16)), $staleDay);
$lateCheckout = $attendance->open($staffRecord);
$corrections->request($staffRecord, (int) $lateCheckout['id'], $staleDate, $staleDay->format('Y-m-d\TH:i'),
    $staleDay->modify('+4 hours')->format('Y-m-d\TH:i'), 'Thought Tap Out was missed', bin2hex(random_bytes(16)), $staleDay->modify('+5 hours'));
$stale = $db->table('hr_attendance_corrections')->where('work_date', $staleDate)->get()->getRowArray();
$attendance->tapOut($staffRecord, (int) $lateCheckout['id'], bin2hex(random_bytes(16)), 'Completed final handover', $staleDay->modify('+5 hours'));
try {
    $corrections->decide($attendanceCompany, $attendanceScope, [$allowed], (int) $manager->id, (int) $stale['id'],
        'approved', 'Attempt to review stale request');
    throw new RuntimeException('A stale request was allowed to override a new tap.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'original session changed'), 'A newer Tap Out prevents stale approval');
}
$corrections->decide($attendanceCompany, $attendanceScope, [$allowed], (int) $manager->id, (int) $stale['id'],
    'rejected', 'Actual Tap Out is available');
check($db->table('hr_attendance_corrections')->where('id', $stale['id'])->get()->getRow()->status === 'rejected',
    'An authorized rejection resolves the pending request without replacing the taps');
$recordedCheckout = $db->table('hr_attendance_sessions')->where('id', $lateCheckout['id'])->get()->getRowArray();
try {
    $corrections->request($staffRecord, (int) $lateCheckout['id'], '', '', $staleDay->modify('+4 hours')->format('Y-m-d\TH:i'),
        'Already recorded', bin2hex(random_bytes(16)), $staleDay->modify('+6 hours'), 'missed_tap_out');
    throw new RuntimeException('A missed Tap Out request targeted a completed session.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'already has a Tap Out'), 'An existing checkout cannot be replaced with a missing checkout request');
}
$lateKey = bin2hex(random_bytes(16));
$actualEnd = $staleDay->modify('+4 hours 30 minutes')->format('Y-m-d\TH:i');
$corrections->request($staffRecord, null, '', $staleDay->modify('-10 minutes')->format('Y-m-d\TH:i'), $actualEnd,
    'Correct late start and actual end', $lateKey, $staleDay->modify('+6 hours'), 'late_tap_in', matchSubmittedTimes: true);
$typedLate = $correctionQueue->replay($staffRecord, $lateKey);
check($typedLate['request_type'] === 'late_tap_in' && (int) $typedLate['session_id'] === (int) $lateCheckout['id']
    && $typedLate['out_utc'] === App\Modules\Attendance\Services\AttendanceDates::utc($actualEnd, $lateCheckout['timezone'])
    && $typedLate['original_out_utc'] === $recordedCheckout['out_utc'],
    'A late Tap In matches the work period and sends both entered times for review');
$corrections->decide($attendanceCompany, $attendanceScope, [$allowed], (int) $manager->id, (int) $typedLate['id'],
    'rejected', 'Synthetic type test complete');
$partialKey = bin2hex(random_bytes(16));
$corrections->request($staffRecord, null, '', $staleDay->modify('-10 minutes')->format('Y-m-d\TH:i'), $actualEnd,
    'Synthetic missing portion of a workday', $partialKey, $staleDay->modify('+6 hours'), 'missing_day', matchSubmittedTimes: true);
$partial = $correctionQueue->replay($staffRecord, $partialKey);
check((int) ($partial['session_id'] ?? 0) === (int) $lateCheckout['id'] && $partial['status'] === 'pending',
    'A missing-day request links to a single partial attendance record instead of creating overlapping attendance');
$corrections->decide($attendanceCompany, $attendanceScope, [$allowed], (int) $manager->id, (int) $partial['id'],
    'rejected', 'Synthetic partial attendance test complete');
$request->setGlobal('get', ['view' => 'reviewed']);
$correctionController = new App\Modules\Attendance\Controllers\CorrectionReviewController();
$correctionController->initController($request, service('response', null, false), service('logger'));
$reviewedPage = $correctionController->index($company)->getBody();
check(str_contains($reviewedPage, 'Actual Tap Out is available') && str_contains($reviewedPage, 'Checked handover')
    && str_contains($reviewedPage, 'Correct recorded session') && str_contains($reviewedPage, 'Tapped In late')
    && ! str_contains($reviewedPage, '>Approve</button>'),
    'Reviewed corrections show both decisions and review reasons without decision controls');
$request->setGlobal('get', ['view' => 'reviewed', 'request_type' => 'late_tap_in']);
$typedReview = $correctionController->index($company)->getBody();
check(str_contains($typedReview, 'value="late_tap_in" selected') && str_contains($typedReview, 'Synthetic type test complete')
    && ! str_contains($typedReview, 'Checked handover'), 'The HR queue filters reviewed corrections by request type');
$request->setGlobal('get', ['view' => 'reviewed']);
$leaveAdmin = (int) $orgAdmin->id;
$leaveReviewer = (int) $manager->id;
$leaveConfig = new App\Modules\Leave\Services\LeaveConfiguration($db);
$leaveBalances = new App\Modules\Leave\Services\LeaveBalances($db);
$leaveFlow = new App\Modules\Leave\Services\LeaveWorkflow($db);
$leaveStart = $staleDay->modify('next monday')->setTime(0, 0);
if ($leaveStart->format('Y') !== $leaveStart->modify('+7 days')->format('Y')) {
    $leaveStart = $leaveStart->modify('+7 days');
}
$leaveEnd = $leaveStart->modify('+3 days');
$holidayDay = $leaveStart->modify('+1 day');
$leaveYear = (int) $leaveStart->format('Y');
$leaveNow = $leaveStart->modify('-1 day');
$leaveConfig->createType($attendanceCompany, $attendanceScope, $leaveAdmin, 'QA paid leave', true);
$leaveType = (int) $db->table('hr_leave_types')->get()->getRow()->id;
$leaveConfig->createHoliday($attendanceCompany, $attendanceScope, $leaveAdmin, 0, $holidayDay->format('Y-m-d'), 'Company holiday');
$leaveConfig->createHoliday($attendanceCompany, $attendanceScope, $leaveAdmin, $allowed, $holidayDay->format('Y-m-d'), 'Branch holiday');
$holidayStatus = $dayStatus->evaluate($staffRecord, $holidayDay->format('Y-m-d'), $holidayDay->modify('+1 day'));
check($holidayStatus['label'] === 'Holiday' && $holidayStatus['holiday'] === 'Branch holiday',
    'Branch holiday overrides its company label and prevents an absence');
$creditKey = bin2hex(random_bytes(16));
$leaveKey = bin2hex(random_bytes(16));
for ($i = 0; $i < 2; $i++) {
    $leaveBalances->adjust($attendanceCompany, $attendanceScope, $leaveAdmin, (int) $staffRecord['id'], $leaveType, $leaveYear, '3.5', 'Synthetic allowance', $creditKey);
    $leaveFlow->submit($staffRecord, $leaveType, $leaveStart->format('Y-m-d'), $leaveEnd->format('Y-m-d'), 'full', 'Synthetic planned leave', $leaveKey, $leaveNow);
}
$storedLeave = $db->table('hr_leave_requests')->get()->getRowArray();
$leaveId = (int) $storedLeave['id'];
$leaveRequestModel = new App\Modules\Leave\Models\LeaveRequestModel($db);
check(count($leaveRequestModel->inbox($attendanceScope, [$allowed], [$allowed], $leaveReviewer, false, 0)) === 1
    && $leaveRequestModel->inbox($attendanceScope, [$private], [$private], $leaveReviewer, false, 0) === []
    && $leaveRequestModel->findScoped(['tenant_id' => $tenant, 'company_id' => $other], $leaveId) === null,
    'Leave requests are scoped to the company and authorized branch');
check((int) $storedLeave['units'] === 6 && $leaveBalances->available($staffRecord, $leaveType, $leaveYear) === 1
    && $db->table('hr_leave_requests')->countAllResults() === 1, 'Pending leave excludes holidays and reserves the balance once');
check($leaveRequestModel->selfServiceSummary($staffRecord, $leaveNow->format('Y-m-d')) === ['pending' => 1, 'next' => null]
    && $leaveRequestModel->selfServiceSummary(array_replace($staffRecord, ['company_id' => $other]), $leaveNow->format('Y-m-d'))
        === ['pending' => 0, 'next' => null],
    'The dashboard counts only pending requests for its own employee and organization');
try {
    $leaveFlow->submit($staffRecord, $leaveType, $leaveStart->format('Y-m-d'), $leaveStart->format('Y-m-d'), 'first_half',
        'Synthetic overlap', bin2hex(random_bytes(16)), $leaveNow);
    throw new RuntimeException('Overlapping leave was accepted.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'already has'), 'Overlapping leave is denied even when balance is available');
}
try {
    $leaveFlow->review($attendanceCompany, $attendanceScope, (int) $staff->id, $leaveId, 'pending', 'approve', 'Synthetic self review', $leaveNow);
    throw new RuntimeException('Employee approved own leave.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'cannot review'), 'Self-approval is denied server-side');
}
for ($i = 0; $i < 2; $i++) {
    $leaveFlow->review($attendanceCompany, $attendanceScope, $leaveReviewer, $leaveId, 'pending', 'approve', 'Synthetic manager approval', $leaveNow);
}
$managedDays = $db->table('hr_attendance_leave_days')->where('leave_request_id', $leaveId)->countAllResults();
check($managedDays === 3 && $db->table('hr_leave_ledger')->where(['request_id' => $leaveId, 'kind' => 'usage'])->countAllResults() === 1
    && $dayStatus->evaluate($staffRecord, $leaveStart->format('Y-m-d'), $leaveEnd)['label'] === 'On approved leave',
    'Approval writes attendance once on working dates and charges the balance once');
$leaveDashboard = $presenter->leave($leaveRequestModel->selfServiceSummary($staffRecord, $leaveNow->format('Y-m-d')));
check($leaveDashboard['pending'] === 0 && str_starts_with($leaveDashboard['next'] ?? '', 'QA paid leave · ')
    && $leaveRequestModel->selfServiceSummary($staffRecord, $leaveEnd->format('Y-m-d'))['next'] === null,
    'The dashboard shows a future approved leave date and excludes started or finished periods');
try {
    $leaveConfig->createHoliday($attendanceCompany, $attendanceScope, $leaveAdmin, $allowed, $leaveStart->format('Y-m-d'), 'Conflicting holiday');
    throw new RuntimeException('Calendar changed under an approved leave booking.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'Approved leave uses this date'), 'Calendar edits cannot silently rewrite approved leave allocations');
}
try {
    $leaveDays->revoke($attendanceCompany, $attendanceScope, [$allowed], $leaveReviewer,
        (int) $db->table('hr_attendance_leave_days')->where('leave_request_id', $leaveId)->get()->getRow()->id, 'Synthetic wrong route');
    throw new RuntimeException('Managed leave was reversed directly in Attendance.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'Leave module'), 'Attendance cannot bypass the leave ledger when reversing a booking');
}
$leaveFlow->cancel($staffRecord, $leaveId, 'Synthetic cancellation', $leaveNow);
check($leaveBalances->available($staffRecord, $leaveType, $leaveYear) === 1, 'Pending cancellation keeps the approved debit in place');
for ($i = 0; $i < 2; $i++) {
    $leaveFlow->review($attendanceCompany, $attendanceScope, $leaveReviewer, $leaveId, 'cancel_pending', 'approve', 'Synthetic cancellation approved', $leaveNow);
}
check($leaveBalances->available($staffRecord, $leaveType, $leaveYear) === 7
    && $db->table('hr_attendance_leave_days')->where(['leave_request_id' => $leaveId, 'active_slot' => 1])->countAllResults() === 0,
    'Approved cancellation returns the balance once and reverses the attendance allocation');
check(str_contains($organization->section($company, 'leave')->getBody(), 'Synthetic cancellation approved'),
    'The branch manager can see the cancellation decision in the reviewed inbox');
$db->transBegin();
try {
    $staffKey = bin2hex(random_bytes(16));
    $staffDate = $leaveStart->format('Y-m-d');
    $leaveFlow->submit($staffRecord, $leaveType, $staffDate, $staffDate, 'full', 'HR fixture', $staffKey, $leaveNow, $leaveAdmin);
    $onBehalf = $leaveRequestModel->byKey($staffRecord, $staffKey);
    check((int) $onBehalf['staff_submitted_by'] === $leaveAdmin, 'HR submission records the real actor');
    $calendarModel = new App\Modules\Leave\Models\LeaveRequestDayModel($db);
    check($calendarModel->teamDays($attendanceScope, $allowed, $staffDate, $leaveEnd->format('Y-m-d')) !== []
        && $calendarModel->teamDays($attendanceScope, $private, $staffDate, $leaveEnd->format('Y-m-d')) === [],
        'Calendar respects branch and shows active reservations');
    try {
        $leaveFlow->review($attendanceCompany, $attendanceScope, $leaveAdmin, (int) $onBehalf['id'], 'pending', 'approve', 'Self review', $leaveNow);
        throw new RuntimeException('Submitting HR approved the same request');
    } catch (DomainException $error) {
        check(str_contains($error->getMessage(), 'Another reviewer'), 'Submitting HR cannot approve on behalf of another employee');
    }
    $leaveFlow->review($attendanceCompany, $attendanceScope, $leaveReviewer, (int) $onBehalf['id'], 'pending', 'approve', 'Independent approval', $leaveNow);
    check($leaveRequestModel->byKey($staffRecord, $staffKey)['status'] === 'approved', 'One independent decision is sufficient');
} finally {
    $db->transRollback();
}
try {
    $leaveFlow->submit($staffRecord, $leaveType, $leaveStart->format('Y-m-d'), $leaveStart->modify('+4 days')->format('Y-m-d'),
        'full', 'Synthetic insufficient balance check', bin2hex(random_bytes(16)), $leaveNow);
    throw new RuntimeException('A request exceeded the available balance.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'available leave balance'), 'Leave cannot over-reserve the available balance');
}
$leaveFlow->submit($staffRecord, $leaveType, $leaveStart->format('Y-m-d'), $leaveStart->format('Y-m-d'),
    'first_half', 'Synthetic half day', bin2hex(random_bytes(16)), $leaveNow);
$halfRequest = $db->table('hr_leave_requests')->where('status', 'pending')->get()->getRowArray();
$leaveFlow->review($attendanceCompany, $attendanceScope, $leaveReviewer, (int) $halfRequest['id'], 'pending', 'approve',
    'Synthetic half-day approval', $leaveNow);
check($leaveBalances->available($staffRecord, $leaveType, $leaveYear) === 6
    && $db->table('hr_attendance_leave_days')->where('leave_request_id', $halfRequest['id'])->get()->getRow()->portion === 'first_half',
    'A half-day approval posts one half-unit and preserves its portion for attendance');
check(App\Modules\Access\Services\AdminAccess::organizations((int) $manager->id) !== [], 'Restoring a grant restores workspace access');
$employeeGrant = $db->table('hr_access_grants')->where(['user_id' => $staff->id, 'role' => 'employee'])->get()->getRowArray();
$admin->revoke((int) $orgAdmin->id, 'hr_access_grants', (int) $employeeGrant['id']);
check($attendance->employee((int) $staff->id) === null, 'Revoked employee access blocks self-service attendance');
check(! in_array((int) $employeeGrant['id'], array_map('intval', array_column(
    (new App\Modules\Organizations\Models\OrganizationReadModel($db))->currentEmployeeGrants($attendanceScope), 'id',
)), true), 'Access holders excludes revoked employee grants');
$admin->restoreGrant((int) $orgAdmin->id, ['tenant_id' => $tenant, 'company_id' => $company], (int) $employeeGrant['id']);
check($attendance->employee((int) $staff->id) !== null, 'Restoring an employee grant restores attendance');

$leaveConfig->createType($attendanceCompany, $attendanceScope, $leaveAdmin, 'QA policy leave', true);
$policyType = (int) $db->table('hr_leave_types')->where('name', 'QA policy leave')->get()->getRow()->id;
$rules = new App\Modules\Leave\Services\LeaveRules($db);
$credits = new App\Modules\Leave\Services\LeaveCredits($db);
$ledgerModel = new App\Modules\Leave\Models\LeaveLedgerModel($db);
$ruleClock = $workDay->setTime(0, 0);
$ruleBase = ['type_id' => (string) $policyType, 'branch' => '0', 'revision' => '0', 'reason' => 'Synthetic advanced policy'];
$monthlyPeriod = $staleDay->modify('first day of next month')->setTime(0, 0);
$monthlyYear = (int) $monthlyPeriod->format('Y');
$monthlyRule = $ruleBase + [
    'kind' => 'accrual', 'mode' => 'monthly', 'effective_date' => $monthlyPeriod->format('Y-m-d'), 'days' => '2.5',
];
$rules->save($attendanceCompany, $attendanceScope, $leaveAdmin, $monthlyRule, $ruleClock);
$rules->save($attendanceCompany, $attendanceScope, $leaveAdmin, $monthlyRule, $ruleClock);
check($db->table('hr_leave_rules')->countAllResults() === 1, 'Rule revisions are replay-safe');
try {
    $credits->post($attendanceCompany, $attendanceScope, $leaveAdmin, (int) $staffRecord['id'], $policyType, 'accrual',
        $monthlyPeriod->format('Y-m'), 'Incomplete period', $monthlyPeriod);
    throw new RuntimeException('Incomplete accrual month was posted.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'No accrual is due'), 'Accrual cannot post before period close');
}
for ($i = 0; $i < 2; $i++) {
    $credits->post($attendanceCompany, $attendanceScope, $leaveAdmin, (int) $staffRecord['id'], $policyType, 'accrual',
        $monthlyPeriod->format('Y-m'), 'Completed month verified', $monthlyPeriod->modify('+1 month'));
}
check($ledgerModel->balance($staffRecord, $policyType, $monthlyYear) === 5, 'Monthly accrual credits exact half-days once');
$leaveConfig->createType($attendanceCompany, $attendanceScope, $leaveAdmin, 'QA annual grant', true);
$annualType = (int) $db->table('hr_leave_types')->where('name', 'QA annual grant')->get()->getRow()->id;
$annualDate = new DateTimeImmutable(($monthlyYear + 1) . '-01-01', new DateTimeZone('Asia/Kolkata'));
$rules->save($attendanceCompany, $attendanceScope, $leaveAdmin, array_replace($ruleBase, [
    'type_id' => (string) $annualType, 'kind' => 'accrual', 'mode' => 'annual',
    'effective_date' => $annualDate->format('Y-m-d'), 'days' => '12.5',
]), $ruleClock);
$credits->post($attendanceCompany, $attendanceScope, $leaveAdmin, (int) $staffRecord['id'], $annualType, 'accrual',
    $annualDate->format('Y-m'), 'Verified annual grant', $annualDate);
check($ledgerModel->balance($staffRecord, $annualType, (int) $annualDate->format('Y')) === 25,
    'Annual grant credits the configured amount at the start of January');
$expiryDate = $annualDate->modify('+1 year');
$rules->save($attendanceCompany, $attendanceScope, $leaveAdmin, array_replace($ruleBase, [
    'type_id' => (string) $annualType, 'kind' => 'carry', 'mode' => 'expire', 'effective_date' => $expiryDate->format('Y-m-d'),
]), $ruleClock);
$credits->post($attendanceCompany, $attendanceScope, $leaveAdmin, (int) $staffRecord['id'], $annualType, 'carry',
    $annualDate->format('Y'), 'Reviewed expiry-only close', $expiryDate);
check($ledgerModel->balance($staffRecord, $annualType, (int) $annualDate->format('Y')) === 0
    && $ledgerModel->balance($staffRecord, $annualType, (int) $expiryDate->format('Y')) === 0,
    'Expiry-only year close transfers no balance');

$rules->save($attendanceCompany, $attendanceScope, $leaveAdmin, $ruleBase + [
    'kind' => 'comp_off', 'mode' => 'holiday', 'effective_date' => $workDate, 'days' => '1', 'minutes' => '240',
], $ruleClock);
$leaveConfig->createHoliday($attendanceCompany, $attendanceScope, $leaveAdmin, $allowed, $staleDate, 'Comp-off test holiday');
for ($i = 0; $i < 2; $i++) {
    $credits->post($attendanceCompany, $attendanceScope, $leaveAdmin, (int) $staffRecord['id'], $policyType, 'comp_off',
        $staleDate, 'Verified holiday work', $staleDay->modify('+2 days'));
}
check($db->table('hr_leave_ledger')->where(['kind' => 'comp_off', 'type_id' => $policyType])->countAllResults() === 1,
    'Verified holiday work grants comp-off once');
try {
    $credits->post($attendanceCompany, $attendanceScope, (int) $staff->id, (int) $staffRecord['id'], $policyType, 'comp_off',
        $staleDate, 'Unprivileged own posting', $staleDay->modify('+2 days'));
    throw new RuntimeException('Employee posted their own comp-off.');
} catch (DomainException) {
    // Credits require organization-wide management and a different employee account.
}

// Create pre-upgrade snapshots under the legacy policy and finish them after the switch.
check(config('Approvals')->singleLevel, 'New installations use single-level review');
config('Approvals')->singleLevel = false;
$rules->save($attendanceCompany, $attendanceScope, $leaveAdmin, $ruleBase + [
    'kind' => 'routing', 'mode' => 'two_stage', 'effective_date' => $workDate, 'reviewer_id' => (string) $leaveAdmin,
], $ruleClock);
$reviewEmployee = new App\Modules\Employees\Models\EmployeeModel($db);
$managerEmployee = (int) $reviewEmployee->insert($attendanceScope + [
    'user_id' => $leaveReviewer, 'branch_id' => $allowed, 'name' => 'Routing Manager Fixture', 'active' => 1,
]);
$reviewEmployee->updateInOrganization($attendanceScope, (int) $staffRecord['id'], ['manager_id' => $managerEmployee]);
$routeDay = $leaveStart->modify('+7 days');
$routeYear = (int) $routeDay->format('Y');
$leaveBalances->adjust($attendanceCompany, $attendanceScope, $leaveAdmin, (int) $staffRecord['id'], $policyType, $routeYear, '3', 'Routing allowance', bin2hex(random_bytes(16)));
$beforeRoute = $ledgerModel->balance($staffRecord, $policyType, $routeYear);
$leaveFlow->submit($staffRecord, $policyType, $routeDay->format('Y-m-d'), $routeDay->format('Y-m-d'), 'full',
    'Routed leave', bin2hex(random_bytes(16)), $leaveNow);
$routed = $db->table('hr_leave_requests')->where('type_id', $policyType)->get()->getRowArray();
$routedId = (int) $routed['id'];
config('Approvals')->singleLevel = true;
$singleRoute = (new App\Modules\Leave\Services\LeaveRouting($db))->forSubmission($staffRecord, $policyType, $leaveNow);
check($singleRoute['route_primary'] === null && $singleRoute['route_secondary'] === null,
    'A historical two-stage policy now allows one eligible reviewer for new submissions');
check(count($leaveRequestModel->inbox($attendanceScope, [$allowed], [$allowed], $leaveReviewer, false, 0)) === 1
    && $leaveRequestModel->inbox($attendanceScope, null, null, $leaveAdmin, false, 0) === [],
    'Only the current reviewer sees the routed request in the pending inbox');
try {
    $leaveFlow->review($attendanceCompany, $attendanceScope, $leaveAdmin, $routedId, 'pending', 'approve', 'Early approval', $leaveNow);
    throw new RuntimeException('The second reviewer skipped the first stage.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'different reviewer'), 'The review endpoint enforces routing');
}
for ($i = 0; $i < 2; $i++) {
    $leaveFlow->review($attendanceCompany, $attendanceScope, $leaveReviewer, $routedId, 'pending', 'approve', 'Manager verified', $leaveNow);
}
check($ledgerModel->balance($staffRecord, $policyType, $routeYear) === $beforeRoute
    && (int) $leaveRequestModel->findScoped($attendanceScope, $routedId)['route_stage'] === 1
    && count($leaveRequestModel->inbox($attendanceScope, null, null, $leaveAdmin, false, 0)) === 1,
    'The first decision moves the routing step without approving attendance or debiting leave');
for ($i = 0; $i < 2; $i++) {
    $leaveFlow->review($attendanceCompany, $attendanceScope, $leaveAdmin, $routedId, 'pending', 'approve', 'Final approval', $leaveNow);
}
check($ledgerModel->balance($staffRecord, $policyType, $routeYear) === $beforeRoute - 2
    && $db->table('hr_attendance_leave_days')->where(['leave_request_id' => $routedId, 'active_slot' => 1])->countAllResults() === 1,
    'Final approval posts leave and attendance exactly once');

$alternateEmail = 'leave-route-alternate@example.test';
$admin->accept($admin->invite($leaveAdmin, $company, null, 'org_admin', $alternateEmail), null, bin2hex(random_bytes(16)));
$alternate = (int) $users->findByCredentials(['email' => $alternateEmail])->id;
$leaveFlow->cancel($staffRecord, $routedId, 'Test cancellation routing', $leaveNow);
$ownLeave = $leaveRequestModel->own($staffRecord, $routedId)[0];
$leaveDisplay = new App\Modules\Leave\Services\LeavePresenter();
$focusedLeave = $leaveDisplay->selfServiceRequest($ownLeave, $leaveNow->format('Y-m-d'), true);
check(array_values($focusedLeave['reviewNotes']) === [$ownLeave['reason'], 'Manager verified', 'Final approval', 'Test cancellation routing']
    && $focusedLeave['actions'] === []
    && $leaveDisplay->selfServiceRequest($ownLeave, $leaveNow->format('Y-m-d'))['actions'][0]['label'] === 'View comments',
    'Selected leave shows the reason and both approvals inline, with a comments dialog in recent requests');
auth()->logout();
auth('session')->login($orgAdmin);
$routingPage = new App\Modules\Leave\Controllers\LeaveRoutingController();
$routingPage->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('get', ['q' => $staffRecord['name']]);
$routedMarkup = $routingPage->index($company)->getBody();
check(str_contains($routedMarkup, 'data-record-table') && str_contains($routedMarkup, 'data-record-cards')
    && str_contains($routedMarkup, '<details class="filter-panel">')
    && str_contains($routedMarkup, 'id="reassign-leave-' . $routedId . '" data-record-editor')
    && str_contains($routedMarkup, $alternateEmail),
    'Reviewer assignments expose scoped search, List and Cards, and a centered reassignment editor');
$request->setGlobal('get', []);
auth()->logout();
auth('session')->login($manager);
$routing = new App\Modules\Leave\Services\LeaveRouting($db);
try {
    $routing->reassign($attendanceCompany, $attendanceScope, $leaveAdmin, $routedId, $leaveAdmin, $leaveReviewer, 'Attempt conflicting reviewer');
    throw new RuntimeException('The original first reviewer became the cancellation reviewer.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'different authorized reviewer'), 'Reassignment preserves distinct reviewers');
}
$routing->reassign($attendanceCompany, $attendanceScope, $leaveAdmin, $routedId, $leaveAdmin, $alternate, 'Final reviewer unavailable');
check($leaveRequestModel->inbox($attendanceScope, null, null, $leaveAdmin, false, 0) === []
    && count($leaveRequestModel->inbox($attendanceScope, null, null, $alternate, false, 0)) === 1,
    'Reassignment changes inbox visibility without reversing the debit');
$leaveFlow->review($attendanceCompany, $attendanceScope, $alternate, $routedId, 'cancel_pending', 'approve', 'Verified cancellation', $leaveNow);
check($ledgerModel->balance($staffRecord, $policyType, $routeYear) === $beforeRoute
    && $db->table('hr_attendance_leave_days')->where(['leave_request_id' => $routedId, 'active_slot' => 1])->countAllResults() === 0,
    'Reassigned cancellation reverses the balance and attendance entries together');

$carryDate = new DateTimeImmutable(($monthlyYear + 1) . '-01-05', new DateTimeZone('Asia/Kolkata'));
$rules->save($attendanceCompany, $attendanceScope, $leaveAdmin, $ruleBase + [
    'kind' => 'carry', 'mode' => 'capped', 'effective_date' => $carryDate->format('Y-m-d'), 'days' => '1.5',
], $ruleClock);
$closingBalance = $ledgerModel->balance($staffRecord, $policyType, $monthlyYear);
$nextBalance = $ledgerModel->balance($staffRecord, $policyType, $monthlyYear + 1);
for ($i = 0; $i < 2; $i++) {
    $credits->post($attendanceCompany, $attendanceScope, $leaveAdmin, (int) $staffRecord['id'], $policyType, 'carry',
        (string) $monthlyYear, 'Reviewed prior year balance', $carryDate);
}
check($ledgerModel->balance($staffRecord, $policyType, $monthlyYear) === 0
    && $ledgerModel->balance($staffRecord, $policyType, $monthlyYear + 1) === $nextBalance + min(3, $closingBalance)
    && $db->table('hr_leave_ledger')->where(['kind' => 'expiry', 'type_id' => $policyType])->countAllResults() === 1,
    'Capped carry-forward closes the source, expires excess and credits the destination once');
try {
    $leaveBalances->adjust($attendanceCompany, $attendanceScope, $leaveAdmin, (int) $staffRecord['id'], $policyType,
        $monthlyYear, '1', 'Attempt to change a closed balance', bin2hex(random_bytes(16)));
    throw new RuntimeException('Closed balance was changed.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'balance year is closed'), 'Year close blocks later adjustments');
}
echo "Passed advanced leave accrual, carry-forward, comp-off and approval routing.\n";

$leaveConfig->createType($attendanceCompany, $attendanceScope, $leaveAdmin, 'QA scheduled leave', true);
$scheduledType = (int) $db->table('hr_leave_types')->where('name', 'QA scheduled leave')->get()->getRow()->id;
$rules->save($attendanceCompany, $attendanceScope, $leaveAdmin, array_replace($monthlyRule, [
    'type_id' => (string) $scheduledType, 'scheduled' => '1',
]), $ruleClock);
$automation = new App\Modules\Leave\Services\LeaveAutomation($db);
check($automation->run($company, $monthlyPeriod)['accruals'] === 0, 'Scheduler waits until a monthly period closes');
$accrualRun = $monthlyPeriod->modify('+1 month');
check($automation->run($other, $accrualRun)['accruals'] === 0
    && $automation->run($company, $accrualRun)['accruals'] === 1
    && $automation->run($company, $accrualRun)['accruals'] === 0
    && $ledgerModel->balance($staffRecord, $scheduledType, $monthlyYear) === 5,
    'Scheduled posting is company-scoped, opt-in, and replay-safe');

$leaveConfig->createType($attendanceCompany, $attendanceScope, $leaveAdmin, 'QA rolling comp-off', true);
$rollingType = (int) $db->table('hr_leave_types')->where('name', 'QA rolling comp-off')->get()->getRow()->id;
$expiryDay = $routeDay->modify('+1 day')->setTime(0, 0);
$workBusinessDate = $otherDay->setTime(0, 0);
$lifetime = $workBusinessDate->diff($expiryDay)->days;
$rules->save($attendanceCompany, $attendanceScope, $leaveAdmin, array_replace($ruleBase, [
    'type_id' => (string) $rollingType, 'kind' => 'comp_off', 'mode' => 'holiday', 'effective_date' => $workDate,
    'days' => '2', 'minutes' => '60', 'expiry_days' => (string) $lifetime,
]), $ruleClock);
$leaveConfig->createHoliday($attendanceCompany, $attendanceScope, $leaveAdmin, $allowed, $otherDate, 'Rolling comp-off evidence');
$credits->post($attendanceCompany, $attendanceScope, $leaveAdmin, (int) $staffRecord['id'], $rollingType, 'comp_off',
    $otherDate, 'Verified rolling comp-off', $otherDay->modify('+1 day'));
$rollingCredit = $db->table('hr_leave_ledger')->where(['type_id' => $rollingType, 'kind' => 'comp_off'])->get()->getRowArray();
check($rollingCredit['expires_on'] === $expiryDay->format('Y-m-d') && $rollingCredit['expiry_timezone'] === 'Asia/Kolkata',
    'Comp-off snapshots the work-date expiry in the original branch time zone');
config('Approvals')->singleLevel = false;
$rules->save($attendanceCompany, $attendanceScope, $leaveAdmin, array_replace($ruleBase, [
    'type_id' => (string) $rollingType, 'kind' => 'routing', 'mode' => 'two_stage', 'effective_date' => $workDate,
    'reviewer_id' => (string) $leaveAdmin, 'escalation_user_id' => (string) $alternate, 'escalation_hours' => '2',
]), $ruleClock);
$approvalClock = $routeDay->modify('-2 days')->setTime(8, 0);
$leaveFlow->submit($staffRecord, $rollingType, $routeDay->format('Y-m-d'), $routeDay->format('Y-m-d'), 'first_half',
    'Reserve comp-off', bin2hex(random_bytes(16)), $approvalClock);
$heldRequest = $db->table('hr_leave_requests')->where('type_id', $rollingType)->get()->getRowArray();
$heldId = (int) $heldRequest['id'];
config('Approvals')->singleLevel = true;
check($heldRequest['escalation_due_at'] === App\Modules\Leave\Services\LeaveRouting::utcStamp($approvalClock->modify('+2 hours'))
    && $automation->run($company, $approvalClock->modify('+119 minutes'))['escalations'] === 0,
    'Escalation waits for its snapshotted UTC deadline');
check($automation->run($other, $approvalClock->modify('+2 hours'))['escalations'] === 0
    && $automation->run($company, $approvalClock->modify('+2 hours'))['escalations'] === 1
    && $automation->run($company, $approvalClock->modify('+2 hours'))['escalations'] === 0,
    'Due escalation changes the active reviewer once within the organization');
$afterEscalation = $leaveRequestModel->findScoped($attendanceScope, $heldId);
check((int) $afterEscalation['route_primary'] === $alternate && (int) $afterEscalation['route_secondary'] === $leaveAdmin
    && (int) $afterEscalation['route_stage'] === 0 && $afterEscalation['status'] === 'pending'
    && count($leaveRequestModel->inbox($attendanceScope, null, null, $alternate, false, 0)) === 1,
    'Escalation preserves the second approval step and sends the request to the replacement reviewer');
$leaveFlow->review($attendanceCompany, $attendanceScope, $alternate, $heldId, 'pending', 'approve', 'Escalated first approval',
    $approvalClock->modify('+3 hours'));
$afterFirst = $leaveRequestModel->findScoped($attendanceScope, $heldId);
check((int) $afterFirst['route_stage'] === 1 && $afterFirst['escalation_due_at'] === null,
    'A reviewer who completed the first step cannot also receive the second step by escalation');
check($leaveBalances->available($staffRecord, $rollingType, (int) $expiryDay->format('Y'), $expiryDay) === 0
    && $automation->run($company, $expiryDay)['expiries'] === 1,
    'The read path excludes due amounts before posting and the worker expires only the unreserved portion');
check((int) $db->table('hr_leave_ledger')->where('source_credit_id', $rollingCredit['id'])->get()->getRow()->units === -3,
    'Expiry retains one reserved half-day');
$leaveFlow->review($attendanceCompany, $attendanceScope, $leaveAdmin, $heldId, 'pending', 'reject', 'Release expired reservation', $expiryDay);
check($automation->run($company, $expiryDay)['expiries'] === 1 && $automation->run($company, $expiryDay)['expiries'] === 0
    && $ledgerModel->balance($staffRecord, $rollingType, (int) substr($otherDate, 0, 4)) === 0,
    'A released amount from an expired lot is posted once on the next run');

$leaveConfig->createType($attendanceCompany, $attendanceScope, $leaveAdmin, 'QA cross-year comp-off', true);
$crossType = (int) $db->table('hr_leave_types')->where('name', 'QA cross-year comp-off')->get()->getRow()->id;
$janLeave = $carryDate->modify('next monday');
$janYear = (int) $janLeave->format('Y');
$ledgerModel->insert($attendanceScope + [
    'employee_id' => $staffRecord['id'], 'type_id' => $crossType, 'balance_year' => $janYear - 1, 'units' => 2,
    'kind' => 'comp_off', 'earned_on' => ($janYear - 1) . '-12-30', 'expires_on' => "$janYear-01-29", 'expiry_timezone' => 'Asia/Kolkata',
    'reason' => 'Synthetic cross-year credit', 'actor_id' => $leaveAdmin, 'created_at' => App\Modules\Organizations\Services\Administration::now(),
]);
$beforeCross = $janLeave->modify('-1 day');
$leaveFlow->submit($staffRecord, $crossType, $janLeave->format('Y-m-d'), $janLeave->format('Y-m-d'), 'full',
    'Use December credit in January', bin2hex(random_bytes(16)), $beforeCross);
$crossId = (int) $db->table('hr_leave_requests')->where('type_id', $crossType)->get()->getRow()->id;
check($leaveBalances->available($staffRecord, $crossType, $janYear, $beforeCross) === 0
    && $leaveBalances->available($staffRecord, $crossType, $janYear - 1, $beforeCross) === 0,
    'A cross-year reservation shields both balances from duplicate spending');
$leaveFlow->review($attendanceCompany, $attendanceScope, $leaveAdmin, $crossId, 'pending', 'approve', 'January leave confirmed', $beforeCross);
check($ledgerModel->balance($staffRecord, $crossType, $janYear - 1) === 0
    && $ledgerModel->balance($staffRecord, $crossType, $janYear) === 0,
    'Cross-year usage reconciles the source and destination ledgers');
$leaveFlow->cancel($staffRecord, $crossId, 'Cancel January leave', $beforeCross);
$leaveFlow->review($attendanceCompany, $attendanceScope, $leaveAdmin, $crossId, 'cancel_pending', 'approve', 'Cancellation confirmed', $beforeCross);
check($ledgerModel->balance($staffRecord, $crossType, $janYear - 1) === 2
    && $ledgerModel->balance($staffRecord, $crossType, $janYear) === 0,
    'Cancelling cross-year leave restores the original rolling lot');
echo "Passed scheduled accrual, automatic escalation, rolling expiry and cross-year allocation.\n";

$employeeScope = ['tenant_id' => $tenant, 'company_id' => $company];
$staffId = (int) $staffRecord['id'];
$adminActor = (int) $orgAdmin->id;
$profileChanges = new App\Modules\Employees\Services\ProfileChanges($db);
$profileChanges->request((int) $staff->id, ['phone' => '555-0100', 'emergency_phone' => '555-0123']);
$requestModel = new App\Modules\Employees\Models\ProfileRequestModel($db);
$profileRequest = $requestModel->forEmployee($staffRecord)[0];
$currentProfileActor = auth()->user();
auth()->logout();
auth('session')->login($orgAdmin);
$pendingProfilePage = new App\Modules\Employees\Controllers\ProfileRequestsController();
$pendingProfilePage->initController($request, service('response', null, false), service('logger'));
$pendingProfileHtml = $pendingProfilePage->index($company, $staffId)->getBody();
check(str_contains($pendingProfileHtml, 'id="review-profile-request-' . $profileRequest['id'] . '" data-record-editor')
    && str_contains($pendingProfileHtml, 'name="request_id" value="' . $profileRequest['id'] . '"'),
    'Pending profile requests render a centered review form bound to the correct request');
auth()->logout();
if ($currentProfileActor !== null) {
    auth('session')->login($currentProfileActor);
}
try {
    $profileChanges->decide($employeeScope, $staffId, (int) $profileRequest['id'], (int) $staff->id, 'approved');
    throw new LogicException('Self-approval was accepted');
} catch (DomainException) {
    check($requestModel->forEmployee($staffRecord)[0]['status'] === 'pending', 'Self-approval preserves the pending request');
}
$profileChanges->decide($employeeScope, $staffId, (int) $profileRequest['id'], $adminActor, 'approved');
$approvedProfile = json_decode($attendance->employee((int) $staff->id)['onboarding_profile'], true);
check($approvedProfile['phone'] === '555-0100' && $approvedProfile['emergency_phone'] === '555-0123',
    'Authorized contact changes update personal and emergency phone numbers');
$history = new App\Modules\Employees\Models\EmployeeHistoryModel($db);
check($history->forEmployee($staffRecord)[0]['kind'] === 'assignment', 'Onboarding preserves initial assignments');

$documents = new App\Modules\Employees\Services\EmployeeDocuments($db);
$documents->upload($staffRecord, $adminActor, 'Synthetic PDF', "%PDF-1.4\n%%EOF\n");
$documentModel = new App\Modules\Employees\Models\EmployeeDocumentModel($db);
$documentId = (int) $documentModel->forEmployee($staffRecord)[0]['id'];
check($documentModel->downloadable(array_replace($staffRecord, ['company_id' => $other]), $documentId) === null,
    'Document IDs cannot be accessed across organizations');
$documents->archive($staffRecord, $adminActor, $documentId);
check($documentModel->downloadable($staffRecord, $documentId) === null, 'Archived documents cannot be downloaded');

try {
    importEmployeeFixture($db, $employeeScope, $adminActor, [
        ['Import', 'Fixture', 'import-fixture@example.test', $allowed, '2026-12-09'],
        ['Outside', 'Scope', 'outside-scope@example.test', $otherBranch, '2026-12-09'],
    ]);
    throw new LogicException('Cross-organization import accepted');
} catch (DomainException) {
    check($db->table('hr_employee_onboarding')->where('email', 'import-fixture@example.test')->countAllResults() === 0,
        'A failed workbook batch leaves no drafts');
}
check(importEmployeeFixture($db, $employeeScope, $adminActor, [
    ['Import', 'Fixture', 'import-fixture@example.test', $allowed, '09-12-2026'],
]) === 1, 'A directory with a day-month-year start date creates an onboarding draft');

$lifecycle = new App\Modules\Employees\Services\EmploymentLifecycle($db);
$lifecycle->change($employeeScope, $staffId, $adminActor, 'exited', 'Completed test offboarding');
check($attendance->employee((int) $staff->id) === null && $history->hasExited($staffRecord),
    'Exit suspends attendance and retains employment history');
check(($history->currentExitDates($employeeScope)[$staffId] ?? null) === $serviceToday->format('Y-m-d'),
    'The directory can cap service at a recorded exit');
$lists = new App\Modules\Employees\Services\EmployeeLifecycleLists($db);
$leavers = $lists->forOrganization($attendanceCompany, $employeeScope, 'leavers', []);
check(in_array('NR-0018', array_column($leavers['rows'], 'number'), true), 'Leavers includes employees with a recorded exit');
$exitedLeavers = $lists->forOrganization($attendanceCompany, $employeeScope, 'leavers', [
    'view' => 'exited', 'q' => '0018', 'from' => $serviceToday->format('Y-m-d'),
]);
check(count($exitedLeavers['collection']['rows']) === 1 && $exitedLeavers['collection']['columns'][1] === 'Exit date'
    && $exitedLeavers['collection']['rows'][0]['card']['status'] === ['badge' => 'Exited', 'tone' => 'danger']
    && count($exitedLeavers['tabs']) === 3 && $exitedLeavers['tabs'][2]['count'] === 1,
    'The Exited tab filters by employee number and date and shows the matching count and exit date');
$lifecycle->change($employeeScope, $staffId, $adminActor, 'rehired', 'Test rehire');
check(! $history->hasExited($staffRecord) && $attendance->employee((int) $staff->id) === null,
    'Rehire preserves history and requires an explicit attendance grant restoration');
check(! isset($history->currentExitDates($employeeScope)[$staffId]), 'A rehire clears the current exit date');
check(! in_array('NR-0018', array_column($lists->forOrganization($attendanceCompany, $employeeScope, 'leavers', [])['rows'], 'number'), true),
    'Rehired employees are removed from the current Leavers view');
auth()->logout();
auth('session')->login($orgAdmin);
foreach ([
    [new App\Modules\Employees\Controllers\EmploymentController(), 'Employment timeline'],
    [new App\Modules\Employees\Controllers\EmployeeDocumentsController(), 'Synthetic PDF'],
    [new App\Modules\Employees\Controllers\ProfileRequestsController(), 'Approved'],
] as [$controller, $label]) {
    $controller->initController($request, service('response', null, false), service('logger'));
    check(str_contains($controller->index($company, $staffId)->getBody(), $label), 'Employee feature pages render their scoped records');
}
$profilePage = new App\Modules\Employees\Controllers\ProfileRequestsController();
$profilePage->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('get', ['status' => 'approved']);
$approvedRequests = html_entity_decode($profilePage->index($company, $staffId)->getBody());
check(str_contains($approvedRequests, 'id="profile-request-' . $profileRequest['id'] . '"')
    && str_contains($approvedRequests, 'At submission') && str_contains($approvedRequests, '555-0100')
    && ! str_contains($approvedRequests, 'Approve changes'),
    'Reviewed requests retain inbox links and historical comparisons without offering a second decision');
$request->setGlobal('get', ['status' => 'pending']);
check(str_contains($profilePage->index($company, $staffId)->getBody(), 'No profile requests match this status.'),
    'The request page filters by status and shows a useful empty state');
$request->setGlobal('get', []);
$employmentPage = new App\Modules\Employees\Controllers\EmploymentController();
$employmentPage->initController($request, service('response', null, false), service('logger'));
$advancePage = new App\Modules\Payroll\Controllers\EmployeeAdvanceController();
$advancePage->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('post', ['name' => 'Lead Supervisor', 'kind' => 'designation']);
$organization->save($company, 'masters');
$leadDesignation = (int) $db->table('hr_org_catalog')->where($employeeScope + ['name' => 'Lead Supervisor'])->get()->getRow()->id;
$request->setGlobal('post', [
    'action' => 'promote', 'current_designation' => (string) $designation,
    'designation_id' => (string) $leadDesignation, 'reason' => 'Synthetic promotion review',
]);
$employmentPage->save($company, $staffId);
$employmentPage->save($company, $staffId);
check((int) $db->table('hr_employees')->where($employeeScope + ['id' => $staffId])->get()->getRow()->designation_id === $leadDesignation
    && $db->table('hr_employee_history')->where($employeeScope + ['employee_id' => $staffId, 'kind' => 'promotion'])->countAllResults() === 1,
    'Promotion changes the designation and a repeated submission preserves one event');
$advanceInput = [
    'action' => 'record', 'paid_on' => $serviceToday->format('Y-m-d'), 'reference' => 'TEST-ADV-1',
    'amount' => '785.25', 'reason' => 'Synthetic recorded payment',
];
$request->setGlobal('post', $advanceInput);
$advancePage->save($company, $staffId);
$advancePage->save($company, $staffId);
check($advancePage->save($other, $staffId)->getStatusCode() === 403,
    'Advance endpoint denies an employee from another organization');
$advanceRecords = new App\Modules\Payroll\Models\EmployeeAdvanceModel($db);
$advanceRows = $advanceRecords->forEmployee($staffRecord);
check(count($advanceRows) === 1 && (int) $advanceRows[0]['amount_minor'] === 78525,
    'Advance records store exact minor units and remain idempotent');
$request->setGlobal('post', ['action' => 'void', 'advance_id' => (string) $advanceRows[0]['id'], 'reason' => 'Synthetic reference correction']);
$advancePage->save($company, $managerId);
check($advanceRecords->forEmployee($staffRecord)[0]['voided_at'] === null, 'Advance record IDs stay bound to their employee');
$advancePage->save($company, $staffId);
$request->setGlobal('post', $advanceInput);
$advancePage->save($company, $staffId);
check(count($advanceRecords->forEmployee($staffRecord)) === 1, 'Replaying a voided payment does not restore it');
$request->setGlobal('post', array_replace($advanceInput, ['amount' => '758.25']));
$advancePage->save($company, $staffId);
$timeline = $employmentPage->index($company, $staffId)->getBody();
check(str_contains($timeline, 'Promotion recorded') && str_contains($timeline, 'Supervisor → Lead Supervisor')
    && str_contains($timeline, 'Salary increment') && str_contains($timeline, 'INR 30000.05 → INR 40000.00')
    && str_contains($timeline, 'Deduction draft cancelled') && str_contains($timeline, 'Work schedule recorded')
    && str_contains($timeline, 'Advance record voided') && str_contains($timeline, 'INR 758.25 · Reference TEST-ADV-1')
    && str_contains(html_entity_decode($timeline), 'Actions for employment history')
    && str_contains($timeline, 'data-record-editor') && ! str_contains($timeline, 'data-native-submit'),
    'Payroll history shows effective salary changes, employment events, and both advance revisions in the shared editor flow');
$request->setGlobal('get', ['category' => 'payroll']);
$payrollTimeline = $employmentPage->index($company, $staffId)->getBody();
check(str_contains($payrollTimeline, 'Salary increment') && ! str_contains($payrollTimeline, 'Promotion recorded')
    && str_contains($payrollTimeline, '>1 active</span>'), 'The employee history filter narrows the visible timeline and reports its active count');
check(count($advanceRecords->forEmployee($staffRecord)) === 2
    && $db->table('hr_admin_audit')->like('after_json', 'TEST-ADV-1')->countAllResults() === 0,
    'Advance corrections preserve evidence while payment references stay out of the shared audit feed');
auth()->logout();
auth('session')->login($delegate);
$limitedTimeline = $employmentPage->index($company, $staffId)->getBody();
check(str_contains($limitedTimeline, 'Promotion recorded') && ! str_contains($limitedTimeline, 'Salary increment')
    && ! str_contains($limitedTimeline, 'Deduction draft') && ! str_contains($limitedTimeline, 'TEST-ADV-1')
    && ! str_contains($limitedTimeline, 'Record advance payment') && ! str_contains($limitedTimeline, 'value="payroll"')
    && $advancePage->save($company, $staffId)->getStatusCode() === 403,
    'Employee-only permission never exposes payroll history or allows advance writes');
$request->setGlobal('get', []);
auth()->logout();
auth('session')->login($orgAdmin);
echo "Passed unified employment history, promotions, salary changes, and scoped advance corrections.\n";
$request->setGlobal('post', [
    'first_name' => 'Linked', 'last_name' => 'employee', 'active' => '1',
    'user_id' => (string) $delegate->id, 'branch_id' => (string) $allowed,
    'salary_month' => $month, 'monthly_salary' => '48000.75',
]);
$organization->save($company, 'employees');
$linkedEmployee = $db->table('hr_employees')->where('user_id', $delegate->id)->get()->getRowArray();
check($linkedEmployee !== null
    && (int) $db->table('hr_employee_salary_details')->where('employee_id', $linkedEmployee['id'])->get()->getRow()->monthly_minor === 4800075,
    'An employee linked to an existing account receives the salary version on creation');
check(json_decode($linkedEmployee['onboarding_profile'], true)['contracted_hours'] === '42.25',
    'A directly linked new employee uses the latest configured hours');
echo "Passed Organization Admin onboarding, organization boundaries, child record checks and custom permissions.\n";

$defaultsPage = new App\Modules\Organizations\Controllers\PolicyDefaultsController();
$defaultsPage->initController($request, service('response', null, false), service('logger'));
$defaults = new App\Modules\Organizations\Services\PolicyDefaults($db);
$today = $defaults->organizationToday($attendanceCompany, null);
$firstShift = (int) $db->table('hr_org_catalog')->where($attendanceScope + ['kind' => 'shift'])->get()->getRow()->id;
$weeklyOff = (int) $db->table('hr_org_catalog')->where($attendanceScope + ['kind' => 'weekly_off'])->get()->getRow()->id;
$workInput = [
    'kind' => 'work', 'branch' => '0', 'effective_date' => $today, 'revision' => '0',
    'shift_id' => (string) $firstShift, 'weekly_off_id' => (string) $weeklyOff, 'attendance_id' => '', 'leave_id' => '',
    'late_grace_minutes' => '3', 'reason' => 'Synthetic organization work defaults',
];
$request->setGlobal('post', $workInput);
$defaultsPage->save($company);
$defaultsPage->save($company);
check($db->table('hr_policy_defaults')->countAllResults() === 1 && session()->getFlashdata('admin_notice') === 'Defaults saved.',
    'Saving through the settings endpoint is idempotent');
$request->setGlobal('post', array_replace($workInput, ['late_grace_minutes' => '8']));
$defaultsPage->save($company);
check(str_contains((string) session()->getFlashdata('admin_error'), 'changed while you were editing'), 'Stale edits cannot replace a newer revision');
$branchInput = array_replace($workInput, [
    'shift_id' => '', 'weekly_off_id' => 'inherit', 'attendance_id' => 'inherit', 'leave_id' => 'inherit', 'late_grace_minutes' => '15',
]);
$defaults->save($attendanceCompany, $attendanceScope, $leaveAdmin, $allowed, 'work', $branchInput);
$request->setGlobal('get', ['branch' => (string) $otherBranch]);
check($defaultsPage->index($company)->getStatusCode() === 403, 'Other-company branches cannot load defaults');
try {
    $defaults->save($attendanceCompany, $attendanceScope, $leaveAdmin, $otherBranch, 'work', $branchInput);
    throw new RuntimeException('Other-company branch override was saved.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'active branch'), 'Other-company branch writes are rejected');
}
$request->setGlobal('get', ['branch' => (string) $allowed]);
$defaultsPage->initController($request, service('response', null, false), service('logger'));
$page = $defaultsPage->index($company)->getBody();
check(str_contains($page, 'Inherit') && str_contains($page, 'value="15"') && str_contains($page, csrf_token()),
    'Branch settings render inherited values, the override and a CSRF field');

$request->setGlobal('post', [
    'first_name' => 'Defaults', 'last_name' => 'Fixture', 'email' => 'defaults@example.test',
    'branch_id' => (string) $allowed, 'shift_id' => 'default', 'weekly_off_id' => 'default', 'start_date' => $today,
]);
$organization->save($company, 'employees');
$newDraft = $db->table('hr_employee_onboarding')->where('email', 'defaults@example.test')->get()->getRowArray();
check($newDraft !== null && $newDraft['shift_id'] === null && (int) $newDraft['weekly_off_id'] === $weeklyOff,
    'New employee onboarding copies inherited defaults and honors explicit branch unassignment');
$request->setGlobal('post', [
    'first_name' => 'Override', 'last_name' => 'Fixture', 'email' => 'override@example.test',
    'branch_id' => (string) $private, 'shift_id' => '', 'start_date' => $today,
]);
$organization->save($company, 'employees');
$overrideDraft = $db->table('hr_employee_onboarding')->where('email', 'override@example.test')->get()->getRowArray();
check($overrideDraft !== null && $overrideDraft['shift_id'] === null && (int) $overrideDraft['weekly_off_id'] === $weeklyOff,
    'Explicit onboarding selections take precedence over organization defaults');
importEmployeeFixture($db, $attendanceScope, $leaveAdmin, [
    ['Imported', 'Defaults', 'defaults-import@example.test', $private, $today],
]);
$imported = $db->table('hr_employee_onboarding')->where('email', 'defaults-import@example.test')->get()->getRowArray();
check((int) $imported['shift_id'] === $firstShift && (int) $imported['weekly_off_id'] === $weeklyOff
    && json_decode($imported['onboarding_profile'], true)['contracted_hours'] === '42.25',
    'Excel onboarding uses the same organization defaults');
check(! $dayStatus->evaluate($staffRecord, $workDate, $shiftEnd)['late'], 'Arrival exactly at the branch grace boundary is on time');
$arrivalPolicy = new App\Modules\Attendance\Services\AttendanceArrivalPolicy($db);
$defaultShift = $arrivalPolicy->defaultShift($attendanceScope, $private, $today);
check((int) $defaultShift['id'] === $firstShift
    && $arrivalPolicy->graceMinutes($attendanceScope, $private, $today) === 3
    && $arrivalPolicy->graceMinutes($attendanceScope, $allowed, $today) === 15,
    'Arrival policy inherits organization defaults and honors a configured branch allowance');
$localDay = new DateTimeImmutable($today, new DateTimeZone($attendanceCompany['timezone']));
$shiftWindow = App\Modules\Attendance\Services\AttendanceDates::shiftWindow(
    $today, $localDay->modify('+1 day')->format('Y-m-d'), $defaultShift['details'], $localDay->getTimezone()->getName(),
);
$arrivalFacts = [
    'assignments' => [], 'previousPlan' => null, 'holidays' => [], 'leave' => null, 'previousLeave' => null,
    'remote' => null, 'startKnown' => false, 'eligible' => false, 'emergencyDue' => null,
    'grace' => fn () => $arrivalPolicy->graceMinutes($attendanceScope, $private, $today),
    'defaultShift' => fn () => $arrivalPolicy->defaultShift($attendanceScope, $private, $today),
];
$classifyArrival = static function (int $seconds) use ($arrivalFacts, $localDay, $shiftWindow, $today): array {
    $timestamp = $shiftWindow['start'] + $seconds;
    return App\Modules\Attendance\Services\AttendanceDayStatus::classify($localDay, $localDay->setTimestamp($timestamp), $arrivalFacts + [
        'records' => ['sessions' => [[
            'work_date' => $today, 'in_utc' => gmdate(DATE_ATOM, $timestamp), 'out_utc' => null, 'open_slot' => 1,
        ]], 'pending' => []],
    ]);
};
check(! $classifyArrival(180)['late'] && $classifyArrival(181)['late'] && $classifyArrival(181)['label'] === 'Clocked in',
    'The organization grace applies to observed arrivals with a default shift even if employee schedule or placement data is missing');

$companyLeave = ['effective_date' => $today, 'revision' => '0', 'leave_mode' => 'none', 'max_leave_days' => '0', 'reason' => 'Synthetic company eligibility'];
$defaults->save($attendanceCompany, $attendanceScope, $leaveAdmin, null, 'leave', $companyLeave);
$eligibility = new App\Modules\Leave\Services\LeaveEligibility($db);
check($eligibility->types($staffRecord, $today) === [], 'Disabled company eligibility hides new request options');
$branchLeave = array_replace($companyLeave, ['leave_mode' => 'selected', 'leave_type_ids' => [(string) $leaveType], 'max_leave_days' => '1']);
$defaults->save($attendanceCompany, $attendanceScope, $leaveAdmin, $allowed, 'leave', $branchLeave);
check(array_map('intval', array_column($eligibility->types($staffRecord, $today), 'id')) === [$leaveType],
    'Selected branch leave overrides disabled company leave');
$request->setGlobal('get', ['branch' => (string) $allowed, 'date' => $today]);
$defaultsPage->initController($request, service('response', null, false), service('logger'));
$leaveDefaultsPage = $defaultsPage->index($company, 'leave')->getBody();
check(str_contains($leaveDefaultsPage, 'No allowance configured')
    && str_contains($leaveDefaultsPage, 'Manage floating holiday options')
    && str_contains($leaveDefaultsPage, 'name="floating_holiday_limit"')
    && str_contains($leaveDefaultsPage, 'View revision')
    && str_contains($leaveDefaultsPage, esc('View revision effective ' . display_date($today), 'attr')),
    'Leave defaults shows allowance status, the editor field, the options link, and the formatted revision date');
$admin->restoreGrant($leaveAdmin, $attendanceScope, (int) $employeeGrant['id']);
try {
    $leaveFlow->submit($staffRecord, $leaveType, $leaveStart->format('Y-m-d'), $leaveEnd->format('Y-m-d'),
        'full', 'Synthetic limit check', bin2hex(random_bytes(16)), $leaveNow);
    throw new RuntimeException('Leave longer than the configured request limit was accepted.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'chargeable days per request'), 'Unexpected leave decision: ' . $error->getMessage());
}
$future = (new DateTimeImmutable($today))->modify('+30 days')->format('Y-m-d');
$currentRevision = $defaults->revision($attendanceScope, $allowed, 'leave', $today);
$defaults->save($attendanceCompany, $attendanceScope, $leaveAdmin, $allowed, 'leave', array_replace($branchLeave, [
    'effective_date' => $future, 'revision' => (string) $currentRevision['id'], 'leave_mode' => 'inherit', 'max_leave_days' => '',
]));
check($eligibility->types($staffRecord, $future) === [] && count($eligibility->types($staffRecord, $today)) === 1,
    'A scheduled return to inheritance takes effect only on its date');
check($db->table('hr_admin_audit')->like('action', 'policy_defaults.', 'after')->countAllResults() === 5,
    'Each new defaults revision has exactly one audit event');
auth()->logout();
auth('session')->login($manager);
$defaultsPage->initController($request, service('response', null, false), service('logger'));
check($defaultsPage->index($company)->getStatusCode() === 403 && $defaultsPage->save($company)->getStatusCode() === 403,
    'A branch manager cannot read or edit organization defaults');
echo "Passed policy defaults, scoped overrides, onboarding and import, grace period and leave eligibility.\n";

auth()->logout();
auth('session')->login($orgAdmin);
$probationEmployeeModel = new App\Modules\Employees\Models\EmployeeModel($db);
$probationEmployee = $probationEmployeeModel->requireInOrganization($employeeScope, $staffId);
$probationProfile = json_decode($probationEmployee['onboarding_profile'], true, flags: JSON_THROW_ON_ERROR);
$probationToday = new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata'));
$probationProfile['start_date'] = $probationToday->modify('-10 days')->format('Y-m-d');
$probationProfile['probation_unit'] = 'days';
$probationProfile['probation_length'] = 10;
$probationProfile['probation_review_date'] = $probationToday->format('Y-m-d');
$probationEmployeeModel->updateInOrganization($employeeScope, $staffId, [
    'onboarding_profile' => json_encode($probationProfile, JSON_THROW_ON_ERROR),
]);
$probationStaff = $probationEmployeeModel->activeForAccount((int) $staff->id);
$probationDate = $probationToday->format('Y-m-d');
$policyBranch = (int) $probationStaff['branch_id'];
$basePolicyRevision = $defaults->revision($attendanceScope, null, 'leave', $probationDate);
$probationPolicy = array_replace($companyLeave, [
    'effective_date' => $probationDate, 'revision' => (string) $basePolicyRevision['id'], 'probation_leave_mode' => 'selected',
    'probation_leave_type_ids' => [(string) $leaveType],
]);
try {
    $defaults->save($attendanceCompany, $attendanceScope, $leaveAdmin, null, 'leave',
        array_replace($probationPolicy, ['probation_leave_type_ids' => [(string) PHP_INT_MAX]]));
    throw new RuntimeException('An out-of-scope probation leave type was accepted.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'from this organization'), 'Probation rules reject unknown or foreign leave types');
}
$request->setGlobal('post', $probationPolicy);
$defaultsPage->initController($request, service('response', null, false), service('logger'));
$request->setHeader('X-HRM-Form', '1');
$probationPolicyResponse = $formFilter->after($request, $defaultsPage->save($company, 'leave'));
$request->removeHeader('X-HRM-Form');
check(json_decode($probationPolicyResponse->getBody(), true)['location']
    === site_url("organization/$company/settings/defaults/leave") . '?' . http_build_query(['branch' => 0, 'date' => $probationDate]),
    'Probation leave defaults save through the shared AJAX response');
$request->setGlobal('get', ['date' => $probationDate]);
$probationDefaultsMarkup = $defaultsPage->index($company, 'leave')->getBody();
check(str_contains($probationDefaultsMarkup, 'name="probation_leave_mode"')
    && str_contains($probationDefaultsMarkup, 'Leave types during probation')
    && str_contains($probationDefaultsMarkup, 'QA paid leave'), 'Leave defaults renders the saved probation options');
$branchPolicy = array_replace($branchLeave, [
    'effective_date' => $probationDate, 'revision' => (string) $defaults->revision($attendanceScope, $policyBranch, 'leave', $probationDate)['id'],
    'leave_type_ids' => [(string) $leaveType, (string) $policyType], 'probation_leave_mode' => 'inherit',
]);
$defaults->save($attendanceCompany, $attendanceScope, $leaveAdmin, $policyBranch, 'leave', $branchPolicy);
check(array_map('intval', array_column($eligibility->types($probationStaff, $probationDate), 'id')) === [$leaveType],
    'The branch inherits the organization limit after the probation review is due');
$deniedLeaveKey = bin2hex(random_bytes(16));
$requestWeek = $probationToday->modify('next monday');
if ($requestWeek->format('Y') !== $requestWeek->modify('+4 days')->format('Y')) {
    $requestWeek = $requestWeek->modify('+7 days');
}
// The carry-forward fixture may have closed the upcoming year when this suite runs in December.
if ($ledgerModel->hasKind($probationStaff, $policyType, (int) $requestWeek->format('Y'), ['carry_out'])) {
    $requestWeek = $requestWeek->modify('first day of january next year')->modify('next monday');
}
$requestDay = array_key_first((new App\Modules\Leave\Services\LeaveSchedule($db))->allocate(
    $probationStaff, $requestWeek->format('Y-m-d'), $requestWeek->modify('+4 days')->format('Y-m-d'), 'full', $probationToday,
));
try {
    $leaveFlow->submit($probationStaff, $policyType, $requestDay, $requestDay, 'full', 'Synthetic probation leave', $deniedLeaveKey, $probationToday);
    throw new RuntimeException('A leave submission bypassed probation restrictions.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'unavailable during probation')
        && $leaveRequestModel->byKey($probationStaff, $deniedLeaveKey) === null,
        'A direct leave submission enforces probation before any reservation or request is saved: ' . $error->getMessage());
}
$reviewController = new App\Modules\Employees\Controllers\ProbationReviewController();
$reviewController->initController($request, service('response', null, false), service('logger'));
$employeeLists->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('get', []);
$reviewPage = $reviewController->index($company, $staffId)->getBody();
check(str_contains($reviewPage, 'Probation review due') && str_contains(html_entity_decode($reviewPage), 'Actions for probation review')
    && str_contains($reviewPage, 'Confirm probation')
    && str_contains($reviewPage, 'Extend probation') && str_contains($reviewPage, 'name="' . csrf_token() . '"'),
    'Probation review shows both authorized decisions with CSRF protection');
$request->setGlobal('get', ['view' => 'open', 'status' => 'due']);
$dueTodayList = $employeeLists->probation($company)->getBody();
check(str_contains($dueTodayList, 'value="due" selected>Probation review due')
    && str_contains($dueTodayList, 'data-status-tone="warning">Due today</span>'),
    'A probation review due on the local business date is marked Due today');
$request->setGlobal('get', ['view' => 'today', 'q' => $probationEmployee['name']]);
$todayQueue = html_entity_decode($employeeLists->probation($company)->getBody());
check(preg_match('/aria-current="page">\s*Due today\s*<span class="badge badge-neutral">1<\/span>/', $todayQueue) === 1
    && substr_count($todayQueue, 'data-status-tone="warning">Due today</span>') === 2
    && preg_match('/Overdue\s*<span class="badge badge-neutral">0<\/span>/', $todayQueue) === 1,
    'The Due today link selects the same due records in List and Cards and displays a separate overdue count');
$dueTodayUi = html_entity_decode($dueTodayList, ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(substr_count($dueTodayUi, 'href="#confirm-probation-' . $staffId . '" data-editor-trigger') === 2
    && substr_count($dueTodayUi, 'href="#extend-probation-' . $staffId . '" data-editor-trigger') === 2
    && substr_count($dueTodayUi, 'id="confirm-probation-' . $staffId . '" data-record-editor') === 1
    && str_contains($dueTodayUi, 'id="extend-probation-' . $staffId . '" data-record-editor')
    && str_contains($dueTodayUi, 'name="return_to" value="probation-list"')
    && str_contains($dueTodayUi, 'name="next_review_date" data-min="' . $probationToday->modify('+1 day')->format('Y-m-d') . '"')
    && str_contains($dueTodayUi, 'name="' . csrf_token() . '"'),
    'List and Cards use the same employee-specific probation dialogs with version, minimum date, return filters and CSRF');
$overdueProfile = array_replace($probationProfile, ['probation_review_date' => $probationToday->modify('-1 day')->format('Y-m-d')]);
$probationEmployeeModel->updateInOrganization($employeeScope, $staffId, ['onboarding_profile' => json_encode($overdueProfile, JSON_THROW_ON_ERROR)]);
$request->setGlobal('get', ['view' => 'overdue', 'q' => $probationEmployee['name']]);
$overduePage = $employeeLists->probation($company)->getBody();
$probationEmployeeModel->updateInOrganization($employeeScope, $staffId, ['onboarding_profile' => json_encode($probationProfile, JSON_THROW_ON_ERROR)]);
check(str_contains($overduePage, 'data-status-tone="danger">1 day overdue</span>')
    && str_contains($overduePage, display_date($overdueProfile['probation_review_date']))
    && preg_match('/aria-current="page">\s*Overdue\s*<span class="badge badge-neutral">1<\/span>/', $overduePage) === 1
    && preg_match('/Due today\s*<span class="badge badge-neutral">0<\/span>/', $overduePage) === 1,
    'The Overdue view highlights a past deadline and shows the days overdue');
$request->setGlobal('get', []);
check($reviewController->index($other, $staffId)->getStatusCode() === 403
    && $reviewController->save($other, $staffId)->getStatusCode() === 403, 'Probation endpoints enforce organization boundaries');
check(preg_match('/name="version" value="([a-f0-9]{64})"/', $reviewPage, $reviewFields) === 1,
    'Both probation forms carry a decision version');
$probationService = new App\Modules\Employees\Services\ProbationReview($db);
try {
    $probationService->decide($employeeScope, $staffId, (int) $staff->id, 'confirm', 'Self review', '', $reviewFields[1]);
    throw new RuntimeException('Self-review was accepted.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'another administrator'), 'Probation review forbids self-approval');
}
$extend = ['action' => 'extend', 'reason' => 'Synthetic supervised review follow-up', 'version' => $reviewFields[1]];
$request->setGlobal('post', $extend + ['next_review_date' => $probationToday->format('Y-m-d')]);
$reviewController->save($company, $staffId);
check($history->probationHistory($probationEmployee) === [], 'An extension must move the review date forward');
$extensionDate = $probationToday->modify('+20 days')->format('Y-m-d');
$returnFilters = ['return_to' => 'probation-list', 'view' => 'open', 'branch' => (string) $policyBranch, 'q' => $probationEmployee['name']];
$returnQuery = http_build_query(['view' => 'open', 'branch' => $policyBranch, 'q' => $probationEmployee['name']]);
$request->setGlobal('post', $extend + ['next_review_date' => $extensionDate] + $returnFilters);
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
$extensionResponse = $formFilter->after($request, $reviewController->save($company, $staffId));
check($extensionResponse->getStatusCode() === 200
    && json_decode($extensionResponse->getBody(), true)['location'] === site_url("organization/$company/employees/probation") . '?' . $returnQuery,
    'Extending through the list uses shared AJAX and returns to the filtered list');
$request->removeHeader('X-HRM-Form');
$reviewController->save($company, $staffId);
$decisions = $history->probationHistory($probationEmployee);
check(count($decisions) === 1 && $decisions[0]['kind'] === 'probation_extended'
    && json_decode($decisions[0]['details'], true)['next_review_date'] === $extensionDate,
    'The extension moves the review date and replay cannot append a duplicate');
check(! in_array($policyType, array_map('intval', array_column($eligibility->types($probationStaff, $probationDate), 'id')), true),
    'Extending probation keeps the leave restriction active');
$extendedPage = $reviewController->index($company, $staffId)->getBody();
check(str_contains($extendedPage, 'Probation extended') && str_contains($extendedPage, display_date($extensionDate))
    && preg_match('/name="version" value="([a-f0-9]{64})"/', $extendedPage, $confirmFields) === 1,
    'The new deadline is visible and produces a fresh decision version');
$request->setGlobal('post', ['action' => 'confirm', 'reason' => 'Synthetic probation confirmation', 'version' => $confirmFields[1]] + $returnFilters);
$request->setHeader('X-HRM-Form', '1');
$confirmationResponse = $formFilter->after($request, $reviewController->save($company, $staffId));
$request->removeHeader('X-HRM-Form');
check(json_decode($confirmationResponse->getBody(), true)['location'] === site_url("organization/$company/employees/probation") . '?' . $returnQuery,
    'Confirmation through the list returns to the same filters through shared AJAX');
$confirmedPage = $reviewController->index($company, $staffId)->getBody();
check(count($history->probationHistory($probationEmployee)) === 2
    && str_contains($confirmedPage, 'Probation confirmed') && ! str_contains($confirmedPage, 'name="version"'),
    'Confirmation closes probation and preserves earlier decisions');
$eligibility->requireAllowed($probationStaff, $policyType, 2, $probationToday);
check(in_array($policyType, array_map('intval', array_column($eligibility->types($probationStaff, $probationDate), 'id')), true),
    'The confirmed employee can request all normally eligible leave types from the confirmation date');
$request->setGlobal('get', ['view' => 'confirmed', 'q' => $probationEmployee['name']]);
$confirmedReviewList = $employeeLists->probation($company)->getBody();
check(str_contains($confirmedReviewList, $probationEmployee['name']) && ! str_contains($confirmedReviewList, 'id="confirm-probation-' . $staffId . '"')
    && preg_match('/aria-current="page">\s*Confirmed\s*<span class="badge badge-neutral">1<\/span>/', $confirmedReviewList) === 1,
    'Confirmed decisions remain discoverable without mutation controls');
$request->setGlobal('get', ['view' => 'open']);
check(! str_contains($employeeLists->probation($company)->getBody(), $probationEmployee['name']), 'Confirmed employees leave the open review queue');
$request->setGlobal('get', []);
$request->setGlobal('post', $probationProfile + [
    'id' => (string) $staffId, 'branch_id' => (string) $probationEmployee['branch_id'],
]);
$changedTerms = $request->getPost();
$changedTerms['probation_length'] = '11';
$request->setGlobal('post', $changedTerms);
$organization->initController($request, service('response', null, false), service('logger'));
$organization->save($company, 'employees');
check(json_decode($probationEmployeeModel->requireInOrganization($employeeScope, $staffId)['onboarding_profile'], true)['probation_length'] === 10,
    'Editing employee details cannot rewrite probation terms after a decision');
echo "Passed probation eligibility, extension, confirmation, review replay and scope, Future Starters and Leavers.\n";

$bulkUsers = [];
foreach (['One', 'Two'] as $suffix) {
    $users->save(new CodeIgniter\Shield\Entities\User([
        'email' => 'bulk-' . strtolower($suffix) . '@example.test', 'password' => bin2hex(random_bytes(16)), 'active' => 1,
    ]));
    $bulkUser = (int) $users->getInsertID();
    $db->table('hr_employees')->insert($attendanceScope + [
        'branch_id' => $allowed, 'user_id' => $bulkUser, 'name' => 'Bulk ' . $suffix, 'active' => 1, 'weekly_off_id' => $weeklyOff,
    ]);
    $bulkUsers[] = (int) $db->insertID();
    $db->table('hr_access_grants')->insert($attendanceScope + [
        'branch_id' => $allowed, 'branch_key' => $allowed, 'user_id' => $bulkUser, 'role' => 'employee',
        'granted_at' => App\Modules\Organizations\Services\Administration::now(),
    ]);
}
$bulkService = new App\Modules\Employees\Services\EmployeeBulkActions($db);
$bulkActor = (int) $orgAdmin->id;
$employeeRoster->initController($request, service('response', null, false), service('logger'));
$managerFields = ['manager_id' => (string) $bulkUsers[1], 'expected_manager_id' => '0',
    'reason' => 'Synthetic reporting assignment', 'q' => 'Bulk One', 'status' => 'unassigned', 'branch' => (string) $allowed];
$request->setGlobal('post', $managerFields);
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
$managerResponse = $formFilter->after($request, $employeeRoster->saveReportingManager($company, $bulkUsers[0]));
$request->removeHeader('X-HRM-Form');
$employeeRoster->saveReportingManager($company, $bulkUsers[0]);
$managerAudit = $db->table('hr_admin_audit')->where($attendanceScope + [
    'action' => 'employee.manager_changed', 'subject_id' => $bulkUsers[0], 'branch_id' => $allowed,
])->get()->getResultArray();
check(json_decode($managerResponse->getBody(), true)['location'] === site_url("organization/$company/employees/reporting-lines")
    . '?' . http_build_query(['q' => 'Bulk One', 'status' => 'unassigned', 'branch' => $allowed])
    && count($managerAudit) === 1 && (int) $managerAudit[0]['actor_id'] === $bulkActor
    && json_decode($managerAudit[0]['after_json'], true)['reason'] === $managerFields['reason'],
    'Assigning a manager returns to the filtered directory through shared AJAX and audits a replay only once');
$changeManager = array_replace($managerFields, ['manager_id' => (string) $managerId]);
$request->setGlobal('post', $changeManager);
$employeeRoster->saveReportingManager($company, $bulkUsers[0]);
check(str_contains((string) session()->getFlashdata('admin_error'), 'reporting manager changed'), 'Stale manager edits cannot overwrite a later assignment');
$request->setGlobal('post', array_replace($changeManager, ['expected_manager_id' => (string) $bulkUsers[1]]));
$employeeRoster->saveReportingManager($company, $bulkUsers[0]);
$changedReport = $probationEmployeeModel->requireInOrganization($attendanceScope, $bulkUsers[0]);
$managerEvents = (new App\Modules\Employees\Models\EmployeeHistoryModel($db))->forEmployee($changedReport);
check((int) $changedReport['manager_id'] === $managerId && count($managerEvents) === 2
    && json_decode($managerEvents[0]['details'], true)['manager_id'] === ['from' => $bulkUsers[1], 'to' => $managerId],
    'Changing a reporting manager records the old and new assignment in employment history');
$removeManager = ['operation' => 'remove', 'expected_manager_id' => (string) $managerId, 'reason' => 'Synthetic reporting removal',
    'q' => 'Bulk One', 'status' => 'assigned', 'branch' => (string) $allowed];
$request->setGlobal('get', ['q' => 'Bulk One']);
$removeMarkup = html_entity_decode($employeeRoster->reportingLines($company)->getBody());
check(substr_count($removeMarkup, 'href="#remove-reporting-manager-' . $bulkUsers[0] . '" data-editor-trigger') === 2
    && str_contains($removeMarkup, 'id="remove-reporting-manager-' . $bulkUsers[0] . '" data-record-editor')
    && str_contains($removeMarkup, 'name="operation" value="remove"') && str_contains($removeMarkup, 'Reason for removal'),
    'Assigned employees have a separate removal confirmation in both layouts');
$request->setGlobal('post', array_replace($removeManager, ['reason' => '']));
$employeeRoster->saveReportingManager($company, $bulkUsers[0]);
check(str_contains((string) session()->getFlashdata('admin_error'), 'Enter a reason'), 'Removing a reporting manager requires a reason');
$request->setGlobal('post', array_replace($removeManager, ['expected_manager_id' => (string) $bulkUsers[1]]));
$employeeRoster->saveReportingManager($company, $bulkUsers[0]);
check(str_contains((string) session()->getFlashdata('admin_error'), 'reporting manager changed')
    && (int) $probationEmployeeModel->requireInOrganization($attendanceScope, $bulkUsers[0])['manager_id'] === $managerId,
    'A stale confirmation cannot remove a replaced reporting manager');
$request->setGlobal('post', $removeManager);
$request->setHeader('X-HRM-Form', '1');
$removeResponse = $formFilter->after($request, $employeeRoster->saveReportingManager($company, $bulkUsers[0]));
$request->removeHeader('X-HRM-Form');
$employeeRoster->saveReportingManager($company, $bulkUsers[0]);
$removedReport = $probationEmployeeModel->requireInOrganization($attendanceScope, $bulkUsers[0]);
$removalHistory = (new App\Modules\Employees\Models\EmployeeHistoryModel($db))->forEmployee($removedReport);
$removalAudit = $db->table('hr_admin_audit')->where($attendanceScope + ['action' => 'employee.manager_changed', 'subject_id' => $bulkUsers[0]])
    ->orderBy('id', 'DESC')->get()->getResultArray();
check(json_decode($removeResponse->getBody(), true)['location'] === site_url("organization/$company/employees/reporting-lines")
    . '?' . http_build_query(['q' => 'Bulk One', 'status' => 'assigned', 'branch' => $allowed])
    && $removedReport['manager_id'] === null && count($removalHistory) === 3 && count($removalAudit) === 3
    && json_decode($removalHistory[0]['details'], true)['manager_id'] === ['from' => $managerId, 'to' => null]
    && json_decode($removalAudit[0]['after_json'], true)['reason'] === $removeManager['reason'],
    'Removal uses shared AJAX, preserves filters, and records history and an audit only once');
check(! str_contains($employeeRoster->reportingLines($company)->getBody(), 'id="remove-reporting-manager-' . $bulkUsers[0] . '"'),
    'An unassigned employee no longer offers removal');
$request->setGlobal('get', []);
$bulkPermissions = ['employees', 'users', 'branches'];
$transfer = ['employee_ids' => $bulkUsers, 'operation' => 'branch', 'branch_id' => (string) $private, 'reason' => 'Synthetic branch move'];
try {
    $bulkService->preview($attendanceScope, $bulkActor, ['employees'], $transfer);
    throw new RuntimeException('Branch transfer accepted without access administration permissions');
} catch (DomainException) {
    check(true, 'Branch transfers are permission gated');
}
$bulkController = new App\Modules\Employees\Controllers\EmployeeBulkActionsController();
$bulkController->initController($request, service('response', null, false), service('logger'));
$homeList = new App\Modules\Employees\Controllers\EmployeesController();
$homeList->initController($request, service('response', null, false), service('logger'));
$db->transBegin();
try {
    foreach ($bulkUsers as $position => $sortEmployee) {
        $db->table('hr_employee_numbers')->insert($attendanceScope + [
            'employee_id' => $sortEmployee, 'number' => $position ? 'SORT-2' : 'SORT-10',
        ]);
        $db->table('hr_admin_audit')->insert($attendanceScope + [
            'branch_id' => $allowed, 'action' => 'employee.created', 'actor_id' => $bulkActor,
            'subject_id' => $sortEmployee, 'occurred_at' => $position ? '2026-01-01T00:00:00Z' : '2026-02-01T00:00:00Z',
            'after_json' => '{}',
        ]);
    }
    foreach (['' => 0, 'created_asc' => 1, 'name_asc' => 0, 'name_desc' => 1,
        'employee_number_asc' => 1, 'employee_number_desc' => 0, 'invalid' => 0] as $sortKey => $first) {
        $request->setMethod('GET')->setGlobal('get', ['q' => 'Bulk', 'branch' => (string) $allowed, 'order_by' => $sortKey]);
        $sortHtml = $homeList->index($company)->getBody();
        preg_match_all('/data-transfer-employee="(\d+)"/', $sortHtml, $sortMatches);
        $pair = [$bulkUsers[$first], $bulkUsers[1 - $first]];
        check(str_contains($sortHtml, '<select name="order_by">')
            && array_map('intval', $sortMatches[1]) === array_merge($pair, $pair),
            "Both employee layouts respect filtered directory ordering for [$sortKey]");
    }
} finally {
    $db->transRollback();
}
$homeFilters = ['q' => 'Bulk One', 'branch' => (string) $allowed];
$request->setMethod('GET')->setGlobal('get', $homeFilters + ['transfer' => (string) $bulkUsers[0]]);
$homeHtml = $homeList->index($company)->getBody();
check(substr_count($homeHtml, 'data-transfer-employee="' . $bulkUsers[0] . '"') === 2
    && substr_count($homeHtml, 'id="home-branch" data-record-editor') === 1
    && str_contains($homeHtml, 'name="source_branch" value="' . $allowed . '"')
    && str_contains($homeHtml, 'name="return_filters[q]" value="Bulk One"'),
    'List and Cards share a branch transfer dialog with current branch and directory filters');
$singleMove = ['employee_ids' => [(string) $bulkUsers[0]], 'directory' => '1', 'source_branch' => (string) $allowed,
    'return_filters' => $homeFilters] + $transfer;
try {
    $bulkService->preview($attendanceScope, $bulkActor, $bulkPermissions, ['source_branch' => (string) $private] + $singleMove);
    check(false, 'Stale employee branch should be rejected');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'home branch changed'), 'Stale list cannot transfer a changed employee');
}
$db->transBegin();
try {
    $request->setMethod('POST')->setGlobal('post', $singleMove);
    $bulkController->preview($company);
    $request->setMethod('GET')->setGlobal('get', ['view' => 'preview']);
    $homeReview = $bulkController->index($company)->getBody();
    check(str_contains($homeReview, 'Bulk One') && ! str_contains($homeReview, 'Bulk Two')
        && preg_match('/name="token" value="([a-f0-9]{32})"/', $homeReview, $homeToken),
        'Directory transfer previews just the selected employee');
    $request->setMethod('POST')->setGlobal('post', ['token' => $homeToken[1]]);
    $homeResult = $bulkController->apply($company);
    check($homeResult->getHeaderLine('Location') === site_url("organization/$company/employees") . '?' . http_build_query($homeFilters)
        && (int) $probationEmployeeModel->requireInOrganization($attendanceScope, $bulkUsers[0])['branch_id'] === $private
        && (int) $probationEmployeeModel->requireInOrganization($attendanceScope, $bulkUsers[1])['branch_id'] === $allowed,
        'Directory transfer preserves filters and changes only one home branch');
} finally {
    $db->transRollback();
}
$request->setMethod('GET');
$request->setGlobal('get', ['q' => 'NR-0018']);
$bulkNumberPage = $bulkController->index($company)->getBody();
if (class_exists(ZipArchive::class)) {
    $selectionFile = tempnam(WRITEPATH, 'selection');
    try {
        writeEmployeeDirectory($selectionFile, [['Employee Number'], ['NR-0018']]);
        check(count($bulkService->spreadsheetSelection($attendanceScope, $selectionFile)) === 1, 'Excel selection resolves an active employee number');
        writeEmployeeDirectory($selectionFile, [['Employee Number'], ['NR-0018'], ['NR-0018']]);
        try {
            $bulkService->spreadsheetSelection($attendanceScope, $selectionFile);
            throw new RuntimeException('Duplicate employee number accepted');
        } catch (DomainException $error) {
            check(str_contains($error->getMessage(), 'Row 3'), 'Spreadsheet selection rejects duplicate employee numbers');
        }
    } finally {
        unlink($selectionFile);
    }
}
check(str_contains($bulkNumberPage, 'NR-0018') && ! str_contains($bulkNumberPage, '>Bulk One<'),
    'Bulk selection searches by employee number');
$request->setGlobal('get', ['q' => 'Bulk', 'branch' => (string) $allowed]);
$selectionBody = $bulkController->index($company)->getBody();
check(str_contains($selectionBody, 'data-record-table') && str_contains($selectionBody, 'data-record-cards')
    && str_contains($selectionBody, 'data-bulk-select-page') && str_contains($selectionBody, '2 active'),
    'Bulk list and cards share a filtered selection with a per-page control');
$request->setGlobal('post', $transfer + ['return_q' => 'Bulk', 'return_branch' => (string) $allowed]);
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
$previewResponse = $formFilter->after($request, $bulkController->preview($company));
check(json_decode($previewResponse->getBody(), true)['location'] === site_url("organization/$company/employees/bulk") . '?view=preview',
    'Bulk actions use the shared AJAX response for the preview');
$request->removeHeader('X-HRM-Form');
$request->setGlobal('get', ['view' => 'preview']);
$previewBody = $bulkController->index($company)->getBody();
check(str_contains($previewBody, 'Review branch transfers') && str_contains($previewBody, 'Bulk One') && str_contains($previewBody, 'Bulk Two')
    && preg_match('/name="token" value="([a-f0-9]{32})"/', $previewBody, $bulkToken) === 1,
    'Bulk preview displays all changes before offering Apply');
$request->setGlobal('get', ['view' => 'edit', 'q' => 'Bulk', 'branch' => (string) $allowed]);
$restoredSelection = html_entity_decode($bulkController->index($company)->getBody());
check(str_contains($restoredSelection, $transfer['reason']) && str_contains($restoredSelection, 'value="branch" selected')
    && substr_count($restoredSelection, ' checked') >= 4,
    'Going back from review restores the selected employees and change details');
$request->setGlobal('get', []);
$request->setGlobal('post', ['token' => $bulkToken[1]]);
$request->setHeader('X-HRM-Form', '1');
$applyResponse = $formFilter->after($request, $bulkController->apply($company));
$request->removeHeader('X-HRM-Form');
check($applyResponse->getStatusCode() === 200 && json_decode($applyResponse->getBody(), true)['location']
    === site_url("organization/$company/employees/bulk") . "?q=Bulk&branch=$allowed",
    'Applying a bulk preview returns through the shared AJAX response and preserves filters');
$bulkController->apply($company);
$grantModel = new App\Modules\Access\Models\OrganizationGrantModel($db);
foreach ($bulkUsers as $bulkId) {
    $moved = $probationEmployeeModel->requireInOrganization($attendanceScope, $bulkId);
    check((int) $moved['branch_id'] === $private && (int) $grantModel->employeeGrants($moved)[0]['branch_id'] === $private,
        'Branch transfer moves the employee and their existing base grant together');
}
check($db->table('hr_employee_bulk_actions')->countAllResults() === 1, 'Repeating a bulk confirmation does not execute it twice');
$jobEdit = ['employee_ids' => [$bulkUsers[0]], 'operation' => 'manager', 'manager_id' => (string) $bulkUsers[1], 'reason' => 'Quick edit fixture'];
try {
    (new App\Modules\Employees\Services\EmployeeBulkActions($db, [$allowed]))->preview($attendanceScope, $bulkActor, $bulkPermissions, $jobEdit);
    throw new RuntimeException('Out-of-scope job change was accepted');
} catch (DomainException) {
    check(true, 'Quick edit enforces employee and manager branch access');
}
$jobPreview = $bulkService->preview($attendanceScope, $bulkActor, $bulkPermissions, $jobEdit);
$bulkService->apply($attendanceScope, $bulkActor, $bulkPermissions, $jobPreview);
$bulkService->apply($attendanceScope, $bulkActor, $bulkPermissions, $jobPreview);
check((int) $probationEmployeeModel->requireInOrganization($attendanceScope, $bulkUsers[0])['manager_id'] === $bulkUsers[1],
    'Quick edit changes the selected manager and permits safe replay');
try {
    $bulkService->preview($attendanceScope, $bulkActor, $bulkPermissions, array_replace($jobEdit,
        ['employee_ids' => [$bulkUsers[1]], 'manager_id' => (string) $bulkUsers[0]]));
    throw new RuntimeException('Cyclic manager assignment accepted');
} catch (DomainException) {
    check(true, 'Bulk manager assignments reject cycles');
}
$futureShift = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->modify('+5 days')->format('Y-m-d');
$shiftBatch = ['employee_ids' => $bulkUsers, 'operation' => 'shift', 'shift_id' => (string) $firstShift, 'effective_date' => $futureShift,
    'reason' => 'Synthetic new shift'];
$shiftPreview = $bulkService->preview($attendanceScope, $bulkActor, $bulkPermissions, $shiftBatch);
$probationEmployeeModel->updateInOrganization($attendanceScope, $bulkUsers[1], ['weekly_off_id' => null]);
try {
    $bulkService->apply($attendanceScope, $bulkActor, $bulkPermissions, $shiftPreview);
    throw new RuntimeException('A stale bulk preview was applied');
} catch (DomainException) {
    check($db->table('hr_employee_schedules')->whereIn('employee_id', $bulkUsers)->countAllResults() === 0,
        'A stale preview cannot partially apply shift changes');
}
$shiftPreview = $bulkService->preview($attendanceScope, $bulkActor, $bulkPermissions, $shiftBatch);
$bulkService->apply($attendanceScope, $bulkActor, $bulkPermissions, $shiftPreview);
$savedSchedule = (new App\Modules\Employees\Services\EmployeeSchedule($db))->onDate($attendanceScope + ['id' => $bulkUsers[0]], $futureShift);
check((int) $savedSchedule['shift']['id'] === $firstShift && (int) $savedSchedule['weekly_off']['id'] === $weeklyOff,
    'Bulk shift changes retain each employee’s other schedule assignments');
$scheduleDate = (new DateTimeImmutable($futureShift))->modify('+1 day')->format('Y-m-d');
$weeklyBatch = ['employee_ids' => [$bulkUsers[1]], 'operation' => 'weekly_off', 'weekly_off_id' => (string) $weeklyOff,
    'effective_date' => $scheduleDate, 'reason' => 'Weekly off fixture'];
$bulkService->apply($attendanceScope, $bulkActor, $bulkPermissions, $bulkService->preview($attendanceScope, $bulkActor, $bulkPermissions, $weeklyBatch));
$newSchedule = (new App\Modules\Employees\Services\EmployeeSchedule($db))->onDate($attendanceScope + ['id' => $bulkUsers[1]], $scheduleDate);
check((int) $newSchedule['weekly_off']['id'] === $weeklyOff && (int) $newSchedule['shift']['id'] === $firstShift,
    'Dated weekly off change preserves the selected shift');
foreach (['department', 'designation'] as $jobKind) {
    $jobTarget = $db->table('hr_org_catalog')->where($attendanceScope + ['kind' => $jobKind])->get(1)->getRowArray();
    if (! $jobTarget) {
        $db->table('hr_org_catalog')->insert($attendanceScope + ['kind' => $jobKind, 'name' => 'Quick edit fixture', 'details' => '']);
        $jobTarget = ['id' => $db->insertID()];
    }
    $jobEmployee = $probationEmployeeModel->requireInOrganization($attendanceScope, $bulkUsers[0]);
    $jobFields = ['employee_ids' => [(string) $bulkUsers[0]], 'operation' => $jobKind, $jobKind . '_id' => (string) $jobTarget['id'],
        'reason' => 'Direct edit fixture', 'profile' => '1', 'job_version' => $bulkService::jobVersion($jobEmployee)];
    $request->setGlobal('post', ['job_version' => 'stale'] + $jobFields);
    $bulkController->preview($company);
    check($probationEmployeeModel->requireInOrganization($attendanceScope, $bulkUsers[0])[$jobKind . '_id'] === null, 'Stale employee edit rejected');
    $request->setGlobal('post', $jobFields);
    $bulkController->preview($company);
    check((int) $probationEmployeeModel->requireInOrganization($attendanceScope, $bulkUsers[0])[$jobKind . '_id'] === (int) $jobTarget['id'],
        'Quick edit saves the selected ' . $jobKind);
}
$workLocations = new App\Modules\Employees\Services\EmployeeWorkBranches($db);
try {
    $workLocations->assignMany($jobEmployee, false, $bulkActor, [$allowed, 99999999], $futureShift, '', 'Rollback test', [$allowed, $private]);
    throw new RuntimeException('Invalid work branch was accepted');
} catch (DomainException) {
    check((new App\Modules\Employees\Models\EmployeeWorkBranchModel($db))->history($jobEmployee, false) === [],
        'Invalid work branch rolls back every assignment');
}
echo "Passed private employee records, contracted hours, document expiry and encrypted transfers, and replay-safe bulk changes.\n";

$legacyPdf = "%PDF-1.4\n% Legacy synthetic fixture\n%%EOF\n";
$legacyContents = base64_encode($legacyPdf);
$legacyFields = ['actor_id' => $bulkActor, 'created_at' => App\Modules\Organizations\Services\Administration::now(),
    'name' => 'Legacy test document', 'mime' => 'application/pdf', 'contents' => $legacyContents];
$employeeLegacy = $activeDocs->addForEmployee($employee, $legacyFields + ['category_id' => $documentCategory, 'expires_on' => $documentExpiry]);
$stagedLegacy = $draftDocs->addForEmployee($imported, $legacyFields + ['archived_at' => $legacyFields['created_at']]);
$foreignDraft = (new App\Modules\Employees\Models\EmployeeOnboardingModel($db))->insert([
    'tenant_id' => $tenant, 'company_id' => $other, 'branch_id' => $otherBranch,
    'name' => 'Legacy scope fixture', 'email' => 'legacy-other@example.test',
]);
$otherLegacy = $draftDocs->addForEmployee(['tenant_id' => $tenant, 'company_id' => $other, 'id' => $foreignDraft], $legacyFields);
$corruptId = $activeDocs->addForEmployee($employee, array_replace($legacyFields, ['contents' => '! invalid base64 !']));
$backfill = new App\Modules\Employees\Services\EmployeeDocumentBackfill($db);
try {
    $backfill->run($company, (int) $delegate->id);
    throw new RuntimeException('Backfill admitted an employee-only delegate');
} catch (DomainException) {
    check($activeDocs->legacyCount($attendanceScope) === 2, 'Unauthorized backfill makes no changes');
}
$inspection = $backfill->run($company, $bulkActor);
check($inspection['valid'] === 2 && $inspection['invalid'] === 1 && $inspection['remaining'] === 3
    && $inspection['converted'] === 0 && $activeDocs->legacyCount($attendanceScope) === 2, 'Backfill dry run verifies both sources without writes');
$key = config('Encryption')->key;
config('Encryption')->key = '';
try {
    $backfill->run($company, $bulkActor, true);
    throw new RuntimeException('Backfill ran with no encryption key');
} catch (DomainException) {
    check($activeDocs->legacyCount($attendanceScope) === 2, 'A missing key leaves all legacy PDFs intact');
} finally {
    config('Encryption')->key = $key;
}
config('Encryption')->key = random_bytes(32);
try {
    $backfill->run($company, $bulkActor, true);
    throw new RuntimeException('Backfill ran with the wrong key for existing encrypted PDFs');
} catch (DomainException) {
    check($activeDocs->legacyCount($attendanceScope) === 2, 'An incorrect key leaves all legacy PDFs intact');
} finally {
    config('Encryption')->key = $key;
}
$converted = $backfill->run($company, $bulkActor, true);
$encryption = new App\Modules\Employees\Services\EmployeeRecordEncryption();
$employeeCipher = $activeDocs->downloadable($employee, $employeeLegacy);
$draftCipher = $db->table('hr_onboarding_documents')->where('id', $stagedLegacy)->get()->getRowArray();
check($converted['converted'] === 2 && $converted['remaining'] === 1 && $converted['invalidSample'] === ['employee/' . $corruptId]
    && $encryption->open($employeeCipher['contents']) === $legacyPdf && $encryption->open($draftCipher['contents']) === $legacyPdf
    && $draftCipher['archived_at'] === $legacyFields['created_at'] && $employeeCipher['expires_on'] === $documentExpiry,
    'Legacy backfill preserves bytes, archival state and expiry metadata');
check((int) $db->table('hr_onboarding_documents')->where('id', $otherLegacy)->get()->getRow()->encrypted === 0,
    'Backfill leaves other organizations untouched');
$repeat = $backfill->run($company, $bulkActor, true);
check($repeat['converted'] === 0 && $repeat['invalid'] === 1
    && $db->table('hr_admin_audit')->where('action', 'employee_document.encrypted')->countAllResults() === 2
    && $activeDocs->downloadable($employee, $employeeLegacy)['contents'] === $employeeCipher['contents'],
    'Backfill retries skip converted PDFs and keep corrupt documents unchanged for review');
$db->table('hr_employee_documents')->where($attendanceScope + ['id' => $corruptId, 'encrypted' => 0])->update(['contents' => $legacyContents]);
$backfillCommand = new App\Modules\Employees\Commands\EncryptLegacyEmployeeDocuments(service('logger'), service('commands'));
check($backfillCommand->run([(string) $company, (string) $bulkActor]) === EXIT_SUCCESS
    && $activeDocs->legacyCount($attendanceScope) === 1, 'CLI defaults to read-only inspection');
check($backfillCommand->run([(string) $company, (string) $bulkActor, 'apply']) === EXIT_SUCCESS
    && $activeDocs->legacyCount($attendanceScope) === 0 && $draftDocs->legacyCount($attendanceScope) === 0,
    'CLI resumes after a repaired source and reports zero remaining PDFs');
echo "Passed legacy PDF backfill dry run, key checks, organization scope, byte verification, and safe retries.\n";

$employeeId = $bulkUsers[0];
$records = new App\Modules\Employees\Models\EmployeeModel($db);
$completionEmployee = $records->requireInOrganization($attendanceScope, $employeeId);
$completionToday = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
$noticeService = new App\Modules\Employees\Services\EmployeeOffboarding($db);
$noticeModel = new App\Modules\Employees\Models\EmployeeOffboardingModel($db);
$noticeInput = [
    'case' => 0, 'revision' => 0, 'action' => 'notice', 'reason' => 'Synthetic resignation',
    'resigned_on' => $completionToday, 'last_working_day' => $completionToday,
];
$offboarding = new App\Modules\Employees\Controllers\EmployeeOffboardingController();
$offboarding->initController($request, service('response', null, false), service('logger'));
$page = $offboarding->index($company, $employeeId)->getBody();
check(str_contains($page, 'Record resignation') && str_contains($page, csrf_token()), 'New case uses the shared editor and CSRF');
$offboarding->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('post', array_replace($noticeInput, ['case' => '', 'revision' => '']));
$request->setHeader('X-HRM-Form', '1');
$noticeResponse = $formFilter->after($request, $offboarding->save($company, $employeeId));
$request->removeHeader('X-HRM-Form');
$case = $noticeModel->latest($completionEmployee);
check($case['state'] === 'notice' && $noticeResponse->getStatusCode() === 200, 'AJAX resignation creates an open notice');
$request->setGlobal('get', [
    'view' => 'notice', 'q' => $completionEmployee['name'], 'branch' => (string) $completionEmployee['branch_id'], 'to' => $completionToday,
]);
$employeeLists->initController($request, service('response', null, false), service('logger'));
$noticeLeavers = html_entity_decode($employeeLists->leavers($company)->getBody());
check(str_contains($noticeLeavers, 'data-org-record-list="leavers" data-responsive-rows')
    && str_contains($noticeLeavers, 'class="lifecycle-record-card"') && str_contains($noticeLeavers, 'data-column="Last working day"')
    && preg_match('/aria-current="page">\s*Notice period\s*<span class="badge badge-neutral">1<\/span>/', $noticeLeavers) === 1
    && substr_count($noticeLeavers, 'data-status-tone="warning">Notice period</span>') === 2
    && str_contains($noticeLeavers, '>3 active</span>') && str_contains($noticeLeavers, site_url("organization/$company/employees/$employeeId/offboarding")),
    'Leavers shows the filtered notice in List and Cards, with a direct offboarding action');
$request->setGlobal('get', []);
$incompleteNotice = $offboarding->index($company, $employeeId)->getBody();
check(str_contains($incompleteNotice, 'Complete the clearance checklist.')
    && ! str_contains($incompleteNotice, 'id="finish-exit"'),
    'The offboarding page explains why exit is unavailable while clearance is incomplete');
try {
    (new App\Modules\Employees\Services\EmploymentLifecycle($db))->change($attendanceScope, $employeeId, $bulkActor, 'exited', 'Synthetic premature exit', 1);
    throw new RuntimeException('A notice exited before clearance.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'clearance'), 'Clearance protects the final exit');
}
$noticeService->change($attendanceScope, $employeeId, $bulkActor, array_replace($noticeInput, [
    'case' => (int) $case['id'], 'revision' => 1, 'action' => 'review', 'clearance' => ['1', '2', '4'],
]), true);

$assets = new App\Modules\Employees\Services\EmployeeAssets($db);
$assetModel = new App\Modules\Employees\Models\EmployeeAssetModel($db);
$assetController = new App\Modules\Employees\Controllers\EmployeeAssetsController();
$assetController->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('get', []);
$assetPage = $offboarding->index($company, $employeeId)->getBody();
check(preg_match('/name="request_key" value="([a-f0-9]{32})"/', $assetPage, $assetFormKey) === 1
    && str_contains($assetPage, 'id="assign-asset" data-record-editor')
    && str_contains(html_entity_decode($assetPage), 'Actions for notice and exit')
    && str_contains($assetPage, 'id="finish-exit" data-record-editor'),
    'Offboarding renders the asset editor and shares the menu for notice and exit actions');
$assetInput = ['asset_tag' => 'qa-it-024', 'asset_name' => 'Synthetic clinic laptop', 'reason' => 'Synthetic handover', 'request_key' => $assetFormKey[1]];
$request->setGlobal('post', $assetInput);
$request->setHeader('X-HRM-Form', '1');
$assetResponse = $formFilter->after($request, $assetController->assign($company, $employeeId));
$request->removeHeader('X-HRM-Form');
$assetController->assign($company, $employeeId);
$assignment = $assetModel->forEmployee($completionEmployee)[0];
$assetId = (int) $assignment['id'];
$assetCase = $noticeModel->latest($completionEmployee);
check(json_decode($assetResponse->getBody(), true)['location'] === site_url("organization/$company/employees/$employeeId/offboarding")
    && $assignment['asset_tag'] === 'QA-IT-024' && count($assetModel->forEmployee($completionEmployee)) === 1
    && (int) $assetCase['clearance'] === 5 && (int) $assetCase['revision'] === 3,
    'AJAX asset assignment is replay-safe and reopens only asset clearance');
$blockedPage = $offboarding->index($company, $employeeId)->getBody();
check(str_contains($blockedPage, 'id="return-asset-' . $assetId . '" data-record-editor')
    && str_contains($blockedPage, 'Company assets returned (returns outstanding)')
    && ! str_contains($blockedPage, 'id="finish-exit"'),
    'Outstanding assets offer a return dialog and block the final exit action');
try {
    $assets->assign($attendanceScope, $bulkUsers[1], $bulkActor, 'QA-IT-024', 'Synthetic duplicate', 'Synthetic duplicate', bin2hex(random_bytes(16)));
    throw new RuntimeException('A second employee was assigned the same active asset.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'outstanding assignment'), 'An active tag is unique in the company');
}
try {
    $assets->recordReturn($attendanceScope, $bulkUsers[1], $assetId, $bulkActor, 'Synthetic forged return');
    throw new RuntimeException('An asset was returned through a different employee record.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'assigned to this employee'), 'Asset IDs are scoped to their current assignment');
}
check($assetController->recordReturn($other, $employeeId, $assetId)->getStatusCode() === 403,
    'Asset returns require employee access in the same organization');
$reviewClearance = array_replace($noticeInput, [
    'case' => (int) $case['id'], 'revision' => (int) $assetCase['revision'], 'action' => 'review', 'clearance' => ['1', '2', '4'],
]);
try {
    $noticeService->change($attendanceScope, $employeeId, $bulkActor, $reviewClearance, true);
    throw new RuntimeException('An outstanding asset was waived using a forged clearance submission.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'asset clearance'), 'Tracked returns are required by the clearance write path');
}
try {
    (new App\Modules\Employees\Services\EmploymentLifecycle($db))->change($attendanceScope, $employeeId, $bulkActor,
        'exited', 'Synthetic exit with outstanding asset', (int) $assetCase['revision']);
    throw new RuntimeException('Exit accepted an outstanding asset.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'assigned asset returns'), 'The lifecycle service independently enforces asset clearance');
}
try {
    $assets->recordReturn($attendanceScope, $employeeId, $assetId, (int) $completionEmployee['user_id'], 'Synthetic own return');
    throw new RuntimeException('An employee approved their own asset return.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'another administrator'), 'Self-return is denied');
}
$assetController->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('post', ['reason' => 'Synthetic laptop received']);
$request->setHeader('X-HRM-Form', '1');
$returnResponse = $formFilter->after($request, $assetController->recordReturn($company, $employeeId, $assetId));
$request->removeHeader('X-HRM-Form');
$assetController->recordReturn($company, $employeeId, $assetId);
check(json_decode($returnResponse->getBody(), true)['location'] === site_url("organization/$company/employees/$employeeId/offboarding")
    && ! $assetModel->hasOutstanding($completionEmployee)
    && $db->table('hr_admin_audit')->where(['action' => 'employee_asset.returned', 'subject_id' => $assetId])->countAllResults() === 1,
    'The shared AJAX return records one audited transition on replay');
$assets->assign($attendanceScope, $bulkUsers[1], $bulkActor, 'QA-IT-024', 'Synthetic clinic laptop', 'Synthetic reissue', bin2hex(random_bytes(16)));
$reissueEmployee = $records->requireInOrganization($attendanceScope, $bulkUsers[1]);
$reissued = $assetModel->forEmployee($reissueEmployee)[0];
$assetController->recordReturn($company, $employeeId, $assetId);
check((int) $reissued['id'] !== $assetId && $assetModel->hasOutstanding($reissueEmployee),
    'Returning a tag releases it for reissue and replay of the previous return cannot release it again');
try {
    (new App\Modules\Employees\Services\EmploymentLifecycle($db))->change($attendanceScope, $bulkUsers[1], $bulkActor,
        'exited', 'Synthetic direct exit with outstanding asset');
    throw new RuntimeException('Exit without a notice bypassed the asset check.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'assigned asset returns'), 'Direct exit requires asset returns even without an open notice');
}
$assets->recordReturn($attendanceScope, $bulkUsers[1], (int) $reissued['id'], $bulkActor, 'Synthetic second return');
$noticeService->change($attendanceScope, $employeeId, $bulkActor, $reviewClearance, true);
$completedClearance = $noticeModel->latest($completionEmployee);
check(str_contains($offboarding->index($company, $employeeId)->getBody(), 'id="finish-exit" data-record-editor'),
    'The exit dialog is available on the last working day after clearance and asset returns');
$exitAttendance = new App\Modules\Attendance\Services\Attendance($db);
$exitAttendanceEmployee = $exitAttendance->employee((int) $completionEmployee['user_id']);
$exitTapIn = new DateTimeImmutable('2 hours ago', new DateTimeZone($exitAttendanceEmployee['timezone']));
$exitTapIn = $exitTapIn->setTime((int) $exitTapIn->format('H'), (int) $exitTapIn->format('i'));
$exitAttendance->tapIn($exitAttendanceEmployee, bin2hex(random_bytes(16)), $exitTapIn);
$exitSession = $exitAttendance->open($exitAttendanceEmployee);
$checkoutHrEmail = 'offboarding-checkout-hr@example.test';
$checkoutHrCode = $admin->invite($bulkActor, $company, (int) $completionEmployee['branch_id'], 'hr', $checkoutHrEmail);
$admin->accept($checkoutHrCode, null, bin2hex(random_bytes(16)));
$checkoutHr = $users->findByCredentials(['email' => $checkoutHrEmail]);
$checkoutHrId = (int) $checkoutHr->id;
auth()->logout();
auth('session')->login($checkoutHr);
$offboarding->initController($request, service('response', null, false), service('logger'));
$attendanceBlocked = html_entity_decode($offboarding->index($company, $employeeId)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(preg_match('/class="offboarding-blockers".*?Before recording exit.*?Tap In on [^<]+<div class="record-actions">\s*<a[^>]+href="#offboarding-attendance-end" data-editor-trigger data-action-tone="danger"[^>]*>.*?Tap Out\s*<\/a>/s', $attendanceBlocked) === 1
    && substr_count($attendanceBlocked, 'href="#offboarding-attendance-end"') === 1
    && str_contains($attendanceBlocked, 'id="offboarding-attendance-end" data-record-editor')
    && str_contains($attendanceBlocked, 'name="actual_end" data-date-picker="datetime-local"')
    && str_contains($attendanceBlocked, $exitTapIn->format('d-m-Y, g:i a T'))
    && ! str_contains($attendanceBlocked, 'id="finish-exit"'),
    'Offboarding shows Tap Out next to the open attendance warning and withholds Record exit');

$exitEmployment = new App\Modules\Employees\Controllers\EmploymentController();
$exitEmployment->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('post', ['action' => 'exited', 'reason' => 'Synthetic stale exit', 'notice_revision' => (string) $completedClearance['revision']]);
$request->setHeader('X-HRM-Form', '1');
$blockedExit = $formFilter->after($request, $exitEmployment->save($company, $employeeId));
$request->removeHeader('X-HRM-Form');
check(json_decode($blockedExit->getBody(), true)['location'] === site_url("organization/$company/employees/$employeeId/offboarding")
    && str_contains((string) session()->getFlashdata('admin_error'), 'Close the open attendance session')
    && $noticeModel->latest($completionEmployee)['state'] === 'notice',
    'Submitting a stale exit form preserves the notice and returns the administrator to Offboarding');
session()->remove('admin_error');

$exitCorrections = new App\Modules\Attendance\Services\AttendanceCorrections($db);
$exitCorrectionModel = new App\Modules\Attendance\Models\AttendanceCorrectionModel($db);
$exitSessionId = (int) $exitSession['id'];
$exitBreakModel = new App\Modules\Attendance\Models\AttendanceBreakModel($db);
$exitBreakScope = $attendanceScope + ['employee_id' => $employeeId, 'session_id' => $exitSessionId];
$breakInstant = static fn (string $relative): string => $exitTapIn->modify($relative)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
$exitBreakModel->insert($exitBreakScope + [
    'start_utc' => $breakInstant('+10 minutes'), 'end_utc' => $breakInstant('+20 minutes'),
    'start_key' => bin2hex(random_bytes(16)), 'end_key' => bin2hex(random_bytes(16)),
]);
$exitBreakModel->insert($exitBreakScope + [
    'start_utc' => $breakInstant('+40 minutes'), 'start_key' => bin2hex(random_bytes(16)), 'open_slot' => 1,
]);
$originalExitBreaks = $exitBreakModel->forSessions($completionEmployee, [$exitSessionId]);
$exitOrg = (new App\Modules\Organizations\Models\OrganizationReadModel($db))->activeCompany($company, (int) $attendanceScope['tenant_id']);
try {
    $exitCorrections->checkoutForOffboarding($exitOrg, $attendanceScope, $bulkUsers[1], $bulkActor, $exitSessionId,
        $exitTapIn->modify('+1 hour')->format('Y-m-d\TH:i'), 'Synthetic wrong employee', bin2hex(random_bytes(16)), new DateTimeImmutable());
    throw new RuntimeException('Offboarding accepted a checkout for another employee’s session.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'for this employee'), 'Offboarding rejects a session attached to another employee');
}
try {
    $exitCorrections->checkoutForOffboarding($exitOrg, $attendanceScope, $employeeId, $bulkActor, $exitSessionId,
        $exitTapIn->modify('+4 hours')->format('Y-m-d\TH:i'), 'Synthetic future checkout', bin2hex(random_bytes(16)), new DateTimeImmutable());
    throw new RuntimeException('Offboarding accepted a future checkout.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'no later than now'), 'Offboarding rejects a future actual end time');
}

$exitEnd = $exitTapIn->modify('+1 hour')->format('Y-m-d\TH:i');
$exitEndUtc = App\Modules\Attendance\Services\AttendanceDates::utc($exitEnd, $exitSession['timezone']);
$exitReason = 'Synthetic missed checkout at exit';
$exitCorrectionId = (int) $exitCorrectionModel->insert($exitBreakScope + [
    'branch_id' => $exitSession['branch_id'], 'work_date' => $exitSession['work_date'], 'timezone' => $exitSession['timezone'],
    'in_utc' => $exitSession['in_utc'], 'out_utc' => $exitEndUtc, 'reason' => $exitReason,
    'status' => 'pending', 'pending_slot' => 1, 'offboarding_submitted_by' => $checkoutHrId,
    'request_key' => bin2hex(random_bytes(16)), 'created_at' => App\Modules\Organizations\Services\Administration::now(),
]);
$offboarding->initController($request, service('response', null, false), service('logger'));
$pendingExit = html_entity_decode($offboarding->index($company, $employeeId)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($pendingExit, 'confirm the previously submitted end time')
    && str_contains($pendingExit, 'href="#offboarding-attendance-end"')
    && str_contains($pendingExit, 'name="pending_id" value="' . $exitCorrectionId . '"')
    && str_contains($pendingExit, 'value="' . $exitEnd . '"')
    && str_contains($pendingExit, $exitReason)
    && ! str_contains($pendingExit, 'id="finish-exit"'),
    'Offboarding Tap Out prefills the legacy request and still blocks exit until checkout is recorded');
$exitCorrectionQueue = new App\Modules\Attendance\Controllers\CorrectionReviewController();
$exitCorrectionQueue->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('get', ['request' => (string) $exitCorrectionId]);
$ownCheckoutReview = $exitCorrectionQueue->index($company)->getBody();
check(str_contains($ownCheckoutReview, 'Offboarding checkout')
    && ! str_contains($ownCheckoutReview, 'Another authorized reviewer must decide this correction.')
    && str_contains($ownCheckoutReview, 'name="decision" value="approved"'),
    'Branch HR can finish a previously submitted Offboarding checkout directly');
// Roll back each decision so the direct Offboarding checkout below can exercise the same legacy request.
foreach (['approved', 'rejected'] as $exitDecision) {
    $db->transBegin();
    try {
        $request->setGlobal('post', [
            'focused' => '1', 'request_id' => (string) $exitCorrectionId,
            'decision' => $exitDecision, 'reason' => 'Synthetic HR checkout decision',
        ]);
        $result = $exitCorrectionQueue->decide($company);
        $savedCheckout = $exitCorrectionModel->findRequest($attendanceScope, $exitCorrectionId);
        $checkoutEvent = $db->table('hr_admin_audit')->where($attendanceScope + [
            'action' => 'attendance_correction.' . $exitDecision, 'actor_id' => $checkoutHrId, 'subject_id' => $exitCorrectionId,
        ])->get()->getRowArray();
        check(str_contains($result->getHeaderLine('Location'), "corrections?request=$exitCorrectionId")
            && $savedCheckout['status'] === $exitDecision && $savedCheckout['pending_slot'] === null
            && json_decode($checkoutEvent['after_json'], true)['hr_staff_decision'] === true,
            'The submitting HR account can resolve a legacy checkout with one audited decision');
    } finally {
        $db->transRollback();
    }
}
$request->setGlobal('get', []);
$request->setGlobal('post', [
    'session_id' => (string) $exitSessionId, 'actual_end' => $exitEnd, 'pending_id' => (string) $exitCorrectionId,
    'reason' => $exitReason, 'request_key' => bin2hex(random_bytes(16)),
]);
$offboarding->initController($request, service('response', null, false), service('logger'));
$request->setHeader('X-HRM-Form', '1');
$exitCheckoutResponse = $formFilter->after($request, $offboarding->recordAttendanceEnd($company, $employeeId));
$request->removeHeader('X-HRM-Form');
$offboarding->recordAttendanceEnd($company, $employeeId);
$correctedExitSession = (new App\Modules\Attendance\Models\AttendanceSessionModel($db))->findForEmployee($completionEmployee, $exitSessionId);
$correctedExitBreaks = $exitBreakModel->forSessions($completionEmployee, [$exitSessionId]);
$legacyCheckout = $exitCorrectionModel->findRequest($attendanceScope, $exitCorrectionId);
$closedSessionPage = $offboarding->index($company, $employeeId)->getBody();
check(json_decode($exitCheckoutResponse->getBody(), true)['location'] === site_url("organization/$company/employees/$employeeId/offboarding")
    && $correctedExitSession['out_utc'] === $exitEndUtc && $correctedExitSession['open_slot'] === null
    && $correctedExitSession['in_utc'] === $exitSession['in_utc']
    && $correctedExitBreaks[0] === $originalExitBreaks[0]
    && $correctedExitBreaks[1]['start_utc'] === $originalExitBreaks[1]['start_utc']
    && $correctedExitBreaks[1]['end_utc'] === $exitEndUtc && $correctedExitBreaks[1]['open_slot'] === null
    && App\Modules\Attendance\Services\AttendanceRecords::netMinutes([$correctedExitSession], [$exitSessionId => $correctedExitBreaks]) === 30
    && $legacyCheckout['status'] === 'superseded' && $legacyCheckout['pending_slot'] === null && $legacyCheckout['reviewer_id'] === null
    && $exitCorrectionModel->pendingForSession($completionEmployee, $exitSessionId) === null
    && $db->table('hr_admin_audit')->where(['action' => 'attendance.offboarding_checkout', 'subject_id' => $exitSessionId, 'actor_id' => $checkoutHrId])->countAllResults() === 1
    && str_contains($closedSessionPage, 'id="finish-exit" data-record-editor'),
    'Direct Offboarding Tap Out closes the session and break once, supersedes the legacy request, and restores Record exit');
check(str_contains($closedSessionPage, 'Offboarding history') && str_contains($closedSessionPage, $exitReason),
    'The saved Tap Out reason remains visible on Offboarding after the form closes');
$request->setGlobal('get', ['view' => 'reviewed', 'request' => (string) $exitCorrectionId]);
$exitCorrectionQueue->initController($request, service('response', null, false), service('logger'));
check(str_contains($exitCorrectionQueue->index($company)->getBody(), 'Superseded'), 'The old request is still available in correction history');
$request->setGlobal('get', []);
auth()->logout();
auth('session')->login($orgAdmin);

$assetEmployment = (new App\Modules\Employees\Services\EmployeeHistoryPresenter())->prepare(
    $completionEmployee, $attendanceScope, new DateTimeZone('Asia/Kolkata'), false,
);
check((int) $completedClearance['clearance'] === 7
    && in_array('Company asset assigned', array_column($assetEmployment['events'], 'label'), true)
    && in_array('Company asset returned', array_column($assetEmployment['events'], 'label'), true),
    'Clearance can be completed after return, and employment history keeps the custody changes');

$work = new App\Modules\Employees\Services\EmployeeWorkBranches($db);
$home = (int) $completionEmployee['branch_id'];
$visit = $home === $allowed ? $private : $allowed;
try {
    $work->assign($completionEmployee, false, $bulkActor, null, $otherBranch, $completionToday, '', 'Synthetic cross-company branch');
    throw new RuntimeException('Another company’s work branch was assigned.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'this organization'), 'Cross-company branch assignments fail');
}
$work->assign($completionEmployee, false, $bulkActor, null, $visit, $completionToday, '', 'Synthetic branch visit');
$workBranchesPage = new App\Modules\Employees\Controllers\EmployeeWorkBranchesController();
$workBranchesPage->initController($request, service('response', null, false), service('logger'));
$workBranchesMarkup = $workBranchesPage->index($company, $employeeId)->getBody();
check(str_contains($workBranchesMarkup, 'Additional branch assignments') && str_contains($workBranchesMarkup, 'Home branch')
    && str_contains($workBranchesMarkup, 'data-record-cards') && str_contains($workBranchesMarkup, 'Revoke work branch')
    && str_contains($workBranchesMarkup, 'Synthetic branch visit'),
    'Work branches show scoped assignments in both views with the existing revoke editor');
$request->setGlobal('get', ['status' => 'Scheduled']);
check(str_contains($workBranchesPage->index($company, $employeeId)->getBody(), 'No branch assignments match these filters.'),
    'Work branch status filters distinguish open current assignments from scheduled assignments');
$request->setGlobal('get', []);
$workBranchPresenter = new App\Modules\Employees\Services\WorkBranchPresenter();
$boundary = $workBranchPresenter->prepare(
    [['id' => 1, 'branch_id' => $visit, 'branch_name' => 'Synthetic visit', 'starts_on' => $completionToday,
        'ends_on' => $completionToday, 'revoked_at' => null]],
    [$visit => ['archived_at' => null]], "organization/$company/employees/$employeeId/work-branches",
    $completionToday, ['q' => '', 'status' => 'Current'], false,
);
check($boundary['summary'][0]['count'] === 1 && $boundary['collection']['rows'][0]['cells'][2]['badge'] === 'Current'
    && $boundary['editors'] === [], 'The end date is inclusive and read-only work branch views offer no mutations');
$accountEmployee = $attendance->employee((int) $completionEmployee['user_id']);
$completionTime = new DateTimeImmutable();
$attendance->tapIn($accountEmployee, bin2hex(random_bytes(16)), $completionTime, $visit);
$workingSession = $attendance->open($accountEmployee);
check((int) $workingSession['branch_id'] === $home && (int) $workingSession['work_branch_id'] === $visit,
    'Tap In records the reported branch alongside the home attendance scope');
$attendance->tapOut($accountEmployee, (int) $workingSession['id'], bin2hex(random_bytes(16)), 'Synthetic support shift complete', $completionTime->modify('+1 minute'));

$employeeDocs = new App\Modules\Employees\Services\EmployeeDocuments($db);
$employeeDocs->upload($completionEmployee, $bulkActor, 'Synthetic shared expiry', $legacyPdf, false, null, $completionToday);
$document = (new App\Modules\Employees\Models\EmployeeDocumentModel($db))->forEmployee($completionEmployee)[0];
check($employeeDocs->forSelfService($accountEmployee) === [], 'Documents stay private until shared');
$employeeDocs->controls($completionEmployee, $bulkActor, (int) $document['id'], false, true, true, $completionToday);
check(count($employeeDocs->forSelfService($accountEmployee)) === 1 && $employeeDocs->forSelfService($accountEmployee)[0]['due']
    && $employeeDocs->retentionDue($attendanceScope)[0]['status'] === 'Legal hold', 'Shared reminders and retention reviews are scoped');
$retentionQueue = (new App\Modules\Employees\Services\EmployeeDocumentExpiryDirectory())->prepare(
    $employeeDocs->retentionDue($attendanceScope), "organization/$company/employees/expiring-documents",
    ['status' => 'Legal hold', 'q' => 'Synthetic shared expiry'], true,
);
check($retentionQueue['collection']['rows'][0]['cells'][2]['date'] === $completionToday
    && $retentionQueue['collection']['rows'][0]['cells'][3]['badge'] === 'Legal hold'
    && str_contains($retentionQueue['links'][0]['url'], 'view=retention'),
    'Retention review preserves its queue and shows the review date and legal hold status');
$replacementService = new App\Modules\Employees\Services\EmployeeDocuments($db);
try {
    $replacementService->replace($completionEmployee, $bulkActor, (int) $document['id'], false, $completionToday, $completionToday, $legacyPdf, 'Held test document');
    throw new RuntimeException('Replacement bypassed a legal hold.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'legal hold'), 'Legal hold prevents a queue replacement');
}
$replacementService->upload($completionEmployee, $bulkActor, 'Synthetic replaceable expiry', $legacyPdf, false, null, $completionToday);
$replaceModel = new App\Modules\Employees\Models\EmployeeDocumentModel($db);
$oldVersion = $replaceModel->forEmployee($completionEmployee)[0];
$replacementExpiry = (new DateTimeImmutable($completionToday))->modify('+1 year')->format('Y-m-d');
$replacementService->replace($completionEmployee, $bulkActor, (int) $oldVersion['id'], false, $completionToday, $replacementExpiry, $legacyPdf, 'Synthetic renewal');
$newVersion = $replaceModel->forEmployee($completionEmployee)[0];
$replacementFile = $replaceModel->downloadable($completionEmployee, (int) $newVersion['id']);
check($newVersion['name'] === $oldVersion['name'] && $newVersion['category_id'] === $oldVersion['category_id']
    && $newVersion['expires_on'] === $replacementExpiry && ! $newVersion['employee_visible']
    && $replaceModel->downloadable($completionEmployee, (int) $oldVersion['id']) === null
    && (int) $replacementFile['encrypted'] === 1
    && (new App\Modules\Employees\Services\EmployeeRecordEncryption())->open($replacementFile['contents']) === $legacyPdf,
    'Replacement preserves title and category, archives the prior version, and saves an encrypted private PDF');
try {
    $replacementService->replace($completionEmployee, $bulkActor, (int) $oldVersion['id'], false, $completionToday, $replacementExpiry, $legacyPdf, 'Replay');
    throw new RuntimeException('Replacement was replayed.');
} catch (DomainException $error) {
    check($db->table('hr_admin_audit')->where($attendanceScope + [
        'action' => 'employee_document.replaced', 'subject_id' => $oldVersion['id'],
    ])->countAllResults() === 1, 'Replaying a replacement cannot create another version or audit event');
}
try {
    $employeeDocs->archive($completionEmployee, $bulkActor, (int) $document['id']);
    throw new RuntimeException('A held PDF was archived.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'legal hold'), 'Legal hold prevents archiving');
}

$profileService = new App\Modules\Payroll\Services\EmployeePayrollProfiles($db);
$payrollMonth = substr($completionToday, 0, 7);
$profileService->save($completionEmployee, $bulkActor, 'INR', [
    'salary_month' => $payrollMonth, 'monthly_salary' => '35000', 'basic' => '25000', 'housing' => '5000', 'other' => '5000',
    'annual_ctc' => '450000', 'pf' => 'yes', 'esi' => '', 'pt' => 'no', 'reason' => 'Synthetic salary structure',
]);
$profiles = (new App\Modules\Payroll\Models\EmployeePayrollProfileModel($db))->forEmployee($completionEmployee);
check((int) $profiles[0]['monthly_minor'] === 3500000 && (int) $profiles[0]['annual_ctc_minor'] === 45000000,
    'Salary components and CTC use exact minor units');
// Keep the current-year defaults separate from the historical monthly payroll fixtures.
$db->transBegin();
try {
    require __DIR__ . '/payroll-applicability-smoke.php';
} finally {
    $db->transRollback();
}
$employeeDetails->initController($request, service('response', null, false), service('logger'));
$completionDetails = $employeeDetails->index($company, $employeeId)->getBody();
$visitName = $db->table('hr_branches')->where('id', $visit)->get()->getRow()->name;
check(str_contains($completionDetails, '<dt>Home branch</dt>') && str_contains($completionDetails, '<dt>Last working day</dt>')
    && str_contains($completionDetails, '<h3>Additional work branches</h3>')
    && str_contains($completionDetails, esc($visitName) . ' · ')
    && preg_match('~<dt>Due within 30 days</dt>\s*<dd>1</dd>~', $completionDetails) === 1
    && str_contains($completionDetails, '<h3>Current salary structure</h3>') && str_contains($completionDetails, 'INR 450000.00')
    && ! str_contains($completionDetails, 'Synthetic shared expiry'),
    'The employee page combines employment, branch assignments, document totals and the effective salary structure');
$payslips = new App\Modules\Payroll\Services\EmployeePayslips($db);
$payslipModel = new App\Modules\Payroll\Models\EmployeePayslipModel($db);
$payslips->file($completionEmployee, $bulkActor, $payrollMonth, 'Synthetic reconciliation', $legacyPdf);
$slip = $payslipModel->forEmployee($completionEmployee)[0];
try {
    $payslips->review($completionEmployee, $bulkActor, (int) $slip['id'], 'published', 'Synthetic self review');
    throw new RuntimeException('The preparer approved their own payslip.');
} catch (DomainException $error) {
    check($payslipModel->forEmployee($completionEmployee, true) === [], 'The preparer cannot publish a payslip');
}
$payslips->review($completionEmployee, (int) $delegate->id, (int) $slip['id'], 'published', 'Synthetic independent review');
$published = $payslipModel->record($completionEmployee, (int) $slip['id'], true);
check($published !== null && $encryption->open($published['ciphertext']) === $legacyPdf,
    'Reviewed payslips retain the exact encrypted PDF');
$payslipViewer = auth()->user();
$owner = $users->findById((int) $completionEmployee['user_id']);
auth()->logout();
auth('session')->login($owner);
$myPayslips = new App\Modules\Payroll\Controllers\EmployeePayslipsController();
$myPayslips->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('get', ['year' => substr($payrollMonth, 0, 4), 'type' => 'pdf']);
$payslipDirectory = $myPayslips->mine()->getBody();
check(str_contains($payslipDirectory, 'data-org-record-list="my-payslips"') && str_contains($payslipDirectory, display_month($payrollMonth))
    && str_contains($payslipDirectory, 'Download PDF') && str_contains($payslipDirectory, '2 active'),
    'My payslips renders the scoped published PDF, display month, and active year and type filters');
$request->setGlobal('get', ['type' => 'payroll']);
check(str_contains($myPayslips->mine()->getBody(), 'No payslips match these filters.'), 'My payslips distinguishes filtered results from an empty account');
$request->setGlobal('get', []);
auth()->logout();
auth('session')->login($payslipViewer);
$payrollController = new App\Modules\Payroll\Controllers\EmployeePayrollController();
$payrollController->initController($request, service('response', null, false), service('logger'));
check(str_contains($payrollController->index($company, $employeeId)->getBody(), '450000.00'),
    'Authorized payroll view displays the saved component structure');
$letterController = new App\Modules\Employees\Controllers\EmployeeLettersController();
$letterController->initController($request, service('response', null, false), service('logger'));
check(str_contains($letterController->printLetter($company, $employeeId, 'salary')->getBody(), '35000.00')
    && $letterController->printLetter($other, $employeeId, 'salary')->getStatusCode() === 403,
    'Salary certificate generation reads the scoped current salary');
$photoSource = imagecreatetruecolor(10, 10);
ob_start();
imagepng($photoSource);
$fixturePhoto = ob_get_clean();
$photoService = new App\Modules\Employees\Services\EmployeePhoto($db);
$photoService->save($completionEmployee, false, $bulkActor, $fixturePhoto);
check(str_starts_with($photoService->contents($completionEmployee, false), "\xFF\xD8")
    && $photoService->contents(['tenant_id' => $tenant, 'company_id' => $other, 'id' => $employeeId], false) === null,
    'A private photo is re-encoded and cannot be read from another company');
$employeeDirectoryWithPhoto = $organization->section($company, 'employees')->getBody();
$cardPhotoUrl = site_url("organization/$company/employees/$employeeId/photo/image");
$photoController = new App\Modules\Employees\Controllers\EmployeePhotoController();
$photoController->initController($request, service('response', null, false), service('logger'));
$photoPage = $photoController->index($company, $employeeId)->getBody();
check(str_contains(html_entity_decode($photoPage), 'Actions for employee photo')
    && str_contains($photoPage, 'Replace photo') && str_contains($photoPage, 'id="remove-employee-photo" data-record-editor'),
    'Photo replacement and removal share a record menu and use centered editors');
$photoResponse = $photoController->image($company, $employeeId);
check(substr_count($employeeDirectoryWithPhoto, 'src="' . esc($cardPhotoUrl, 'attr') . '"') === 1
    && str_contains($employeeDirectoryWithPhoto, 'loading="lazy" decoding="async"'),
    'Only the card loads the employee photo');
check(str_contains($photoResponse->getHeaderLine('Cache-Control'), 'no-store') && str_starts_with($photoResponse->getBody(), "\xFF\xD8"),
    'The authorized photo response serves a private JPEG');
check($photoController->image($other, $employeeId)->getStatusCode() === 403, 'The card photo endpoint denies cross-organization access');
$exitAccount = $users->findById((int) $completionEmployee['user_id']);
foreach (['hr' => null, 'branch_manager' => (int) $completionEmployee['branch_id'], 'org_admin' => null] as $role => $grantBranch) {
    $token = $admin->invite($bulkActor, $company, $grantBranch, $role, $exitAccount->email);
    $admin->accept($token, $exitAccount, '');
}
$otherAccess = $admin->invite($bulkActor, $other, $otherBranch, 'hr', $exitAccount->email);
$admin->accept($otherAccess, $exitAccount, '');
$otherGrant = $db->table('hr_access_grants')->where(['company_id' => $other, 'user_id' => $exitAccount->id, 'role' => 'hr'])->get()->getRowArray();
$pendingAccess = $admin->invite($bulkActor, $company, null, 'hr', $exitAccount->email);
$exitInvites = $db->table('hr_invites')->where($attendanceScope + ['token_hash' => hash('sha256', $pendingAccess)])->get()->getRowArray();
$exitGrants = new App\Modules\Access\Models\OrganizationGrantModel($db);
$activeGrantIds = $exitGrants->activeIdsForAccount($attendanceScope, (int) $exitAccount->id);
check(count($activeGrantIds) === 4, 'The exit fixture has employee, manager, HR and Organization Admin access');

auth()->logout();
auth('session')->login($checkoutHr);
$exitEmployment->initController($request, service('response', null, false), service('logger'));
$exitFields = ['action' => 'exited', 'reason' => 'Synthetic completed exit', 'notice_revision' => (string) $completedClearance['revision']];
$request->setGlobal('post', array_replace($exitFields, ['notice_revision' => (string) ((int) $completedClearance['revision'] + 1)]));
$exitEmployment->save($company, $employeeId);
check($exitGrants->activeIdsForAccount($attendanceScope, (int) $exitAccount->id) === $activeGrantIds
    && $noticeModel->latest($completionEmployee)['state'] === 'notice', 'A stale exit leaves every grant active');
session()->remove('admin_error');
$request->setGlobal('post', $exitFields);
$request->setHeader('X-HRM-Form', '1');
$finalExit = $formFilter->after($request, $exitEmployment->save($company, $employeeId));
$request->removeHeader('X-HRM-Form');
$exitEmployment->save($company, $employeeId);
check(json_decode($finalExit->getBody(), true)['location'] === site_url("organization/$company/employees/$employeeId/offboarding")
    && $attendance->employee((int) $exitAccount->id) === null && $noticeModel->latest($completionEmployee)['state'] === 'exited'
    && $exitGrants->activeIdsForAccount($attendanceScope, (int) $exitAccount->id) === []
    && $exitGrants->activeIdsForAccount($otherGrant, (int) $exitAccount->id) === [$otherGrant['id']]
    && $db->table('hr_admin_audit')->where($attendanceScope + ['action' => 'grant.revoked', 'actor_id' => $checkoutHrId])
        ->whereIn('subject_id', $activeGrantIds)->countAllResults() === 4,
    'Confirm exit as branch HR disables the employee and revokes all local roles once, with the other organization grant intact');
check($db->table('hr_invites')->where($attendanceScope + ['id' => $exitInvites['id'], 'revoked_at !=' => null])->countAllResults() === 1,
    'Exit cancels the pending invitation in the same organization');
check(str_contains($offboarding->index($company, $employeeId)->getBody(), 'Synthetic completed exit'),
    'The exit reason remains visible when the employee is inactive');
try {
    $admin->accept($pendingAccess, $exitAccount, '');
    throw new RuntimeException('An invitation cancelled at exit was accepted.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'invalid'), 'An invitation cancelled at exit cannot restore access');
}
try {
    $admin->restoreGrant($bulkActor, $attendanceScope, (int) $activeGrantIds[0]);
    throw new RuntimeException('Exit access was restored while employment was ended.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'rehire'), 'Access restoration requires rehire after an exit');
}
$admin->revoke($bulkActor, 'hr_access_grants', (int) $otherGrant['id'], ['tenant_id' => $otherGrant['tenant_id'], 'company_id' => $other]);
session()->remove('admin_error');
$request->setGlobal('post', []);
auth()->logout();
auth('session')->login($orgAdmin);
$noticeService->change($attendanceScope, $employeeId, $bulkActor, array_replace($noticeInput, [
    'case' => (int) $case['id'], 'revision' => (int) $completedClearance['revision'] + 1,
    'action' => 'settlement', 'settlement' => 'closed', 'reference' => 'Synthetic closing reference', 'reason' => 'Synthetic direct closing reason',
]), true);
check($noticeModel->latest($completionEmployee)['settlement'] === 'closed', 'Authorized settlement closes a completed exit');
$settlementPageController = new App\Modules\Payroll\Controllers\ExitSettlementController();
$settlementPageController->initController($request, service('response', null, false), service('logger'));
$settlementPageMarkup = $settlementPageController->index($company, $employeeId)->getBody();
check(str_contains($settlementPageMarkup, 'Employee section navigation')
    && str_contains($settlementPageMarkup, 'Workpaper history') && str_contains($settlementPageMarkup, 'External settlement recorded')
    && str_contains($settlementPageMarkup, 'Synthetic closing reference') && str_contains($settlementPageMarkup, 'Synthetic direct closing reason')
    && $settlementPageController->index($other, $employeeId)->getStatusCode() === 403,
    'An authorized exit settlement uses the shared employee layout and remains company scoped');
$letterController->initController($request, service('response', null, false), service('logger'));
check(str_contains($letterController->printLetter($company, $employeeId, 'experience')->getBody(), display_date($completionToday)),
    'Experience letters include an actual exit date');

check(importEmployeeFixture($db, $attendanceScope, $bulkActor, [
    ['Excel', 'Fixture', 'excel-fixture@example.test', $home, 46400],
]) === 1 && $db->table('hr_employee_onboarding')->where($attendanceScope + ['email' => 'excel-fixture@example.test'])->countAllResults() === 1,
    'Excel rows create scoped drafts through the shared import transaction');
echo "Passed employee notices, asset custody and clearance, settlement, work branches, document access and retention, payslip review, and Excel import.\n";

$locationSetup = new App\Modules\Attendance\Controllers\AttendanceLocationController();
$locationSetup->initController($request, service('response', null, false), service('logger'));
$locationUrl = site_url("organization/$company/attendance/location");
$locationInput = [
    'branch_id' => (string) $allowed, 'revision' => '0', 'enabled' => '1',
    'latitude' => '0', 'longitude' => '0', 'radius_km' => '4', 'reason' => 'Synthetic visiting branch boundary',
];
$request->setGlobal('post', $locationInput);
$request->setHeader('X-HRM-Form', '1');
$locationResponse = $formFilter->after($request, $locationSetup->save($company));
$request->removeHeader('X-HRM-Form');
$locationModel = new App\Modules\Attendance\Models\AttendanceGeofenceModel($db);
$policies = $locationModel->forBranches($attendanceScope, [$allowed, $private]);
check((int) $policies[$allowed]['radius_m'] === 4000 && ! isset($policies[$private])
    && json_decode($locationResponse->getBody(), true)['location'] === $locationUrl, 'Radius changes use the shared AJAX flow and default other branches to off');
foreach (['2.5' => 2500, '2,5' => 2500, '.5' => 500, ',125' => 125, '0.001' => 1, '20000' => 20000000] as $decimal => $metres) {
    check(App\Modules\Attendance\Services\AttendanceGeofence::area(array_replace($locationInput, [
        'radius_km' => (string) $decimal,
    ]))['radius_m'] === $metres, 'Decimal radius input converts exactly to metres');
}
foreach (['0', '0.0001', '2,1234', '20000.001', '2.5 km', '1,234.5'] as $invalidRadius) {
    try {
        App\Modules\Attendance\Services\AttendanceGeofence::area(array_replace($locationInput, ['radius_km' => $invalidRadius]));
        check(false, 'Invalid radius input is rejected');
    } catch (DomainException $error) {
        check(str_contains($error->getMessage(), 'enter a radius'), 'Invalid radius input gets a radius-specific error');
    }
}

$locationActor = new CodeIgniter\Shield\Entities\User([
    'email' => 'radius-hr@example.test', 'password' => bin2hex(random_bytes(16)), 'active' => 1,
]);
check($users->save($locationActor), 'Create synthetic radius reviewer');
$locationActorId = (int) $users->getInsertID();
foreach ([$allowed => 'hr', $private => 'branch_manager'] as $branchId => $role) {
    $db->table('hr_access_grants')->insert($attendanceScope + [
        'branch_id' => $branchId, 'branch_key' => $branchId, 'user_id' => $locationActorId, 'role' => $role,
        'granted_at' => App\Modules\Organizations\Services\Administration::now(),
    ]);
}
auth()->logout();
auth('session')->login($users->findById($locationActorId));
$mixedAccess = App\Modules\Access\Services\AdminAccess::organizationAccess($locationActorId, $exitOrg);
foreach (['employees', 'employee_documents', 'payroll_inputs', 'helpdesk', 'expenses', 'training', 'performance_approve', 'holidays_update'] as $capability) {
    check(App\Modules\Access\Services\AdminAccess::branchesFor($mixedAccess, $capability) === [(int) $allowed],
        'Branch HR authority stays on the HR branch when the account also manages another branch');
}
check(in_array((int) $private, App\Modules\Access\Services\AdminAccess::branchesFor($mixedAccess, 'attendance'), true)
    && App\Modules\Access\Services\AdminAccess::branchesFor($mixedAccess, 'payroll_run_approve') === []
    && App\Modules\Access\Services\AdminAccess::branchesFor($mixedAccess, 'users') === [],
    'Branch managers keep team attendance access while company payroll and access governance require company scope');
$employeeModel = new App\Modules\Employees\Models\EmployeeModel($db);
$sameBranchEmployee = $employeeModel->listForOrganization($attendanceScope, [(int) $allowed])[0];
$outsideEmployee = $employeeModel->listForOrganization($attendanceScope, [(int) $private])[0];
try {
    $admin->write(fn () => $employeeModel->lockAtExpectedBranch($attendanceScope + ['branch_id' => $allowed], (int) $outsideEmployee['id']));
    throw new RuntimeException('An employee write used a stale branch placement.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'branch changed'), 'Employee writes recheck the expected placement under lock');
}
$request->setGlobal('get', []);
foreach ([
    [new App\Modules\Employees\Controllers\EmployeeOffboardingController(), 'index'],
    [new App\Modules\Training\Controllers\TrainingAssignmentsController(), 'index'],
    [new App\Modules\Performance\Controllers\EmployeePerformanceController(), 'index'],
] as [$moduleController, $method]) {
    $moduleController->initController($request, service('response', null, false), service('logger'));
    check($moduleController->{$method}($company, (int) $sameBranchEmployee['id'])->getStatusCode() === 200,
        'Branch HR can open same-branch employee details in the module');
    $moduleController->initController($request, service('response', null, false), service('logger'));
    check($moduleController->{$method}($company, (int) $outsideEmployee['id'])->getStatusCode() === 403,
        'Direct employee URLs deny HR actions at the branch covered only by the manager grant');
}
$branchDefaultsController = new App\Modules\Organizations\Controllers\PolicyDefaultsController();
$branchDefaultsController->initController($request, service('response', null, false), service('logger'));
check(str_contains($branchDefaultsController->index($company, 'leave')->getBody(), 'Edit defaults'),
    'Branch HR can open and edit the defaults for the assigned branch');
$request->setGlobal('get', ['branch' => '0']);
$branchDefaultsController->initController($request, service('response', null, false), service('logger'));
check($branchDefaultsController->index($company, 'leave')->getStatusCode() === 403, 'Branch HR cannot open organization-wide defaults');
$request->setGlobal('get', []);
foreach ([
    new App\Modules\Employees\Controllers\EmployeesController(),
    new App\Modules\Training\Controllers\TrainingAssignmentsController(),
    new App\Modules\Performance\Controllers\PerformanceDirectoryController(),
    new App\Modules\Expenses\Controllers\ExpenseClaimsController(),
    new App\Modules\Helpdesk\Controllers\HelpdeskController(),
    new App\Modules\Communications\Controllers\AnnouncementsController(),
    new App\Modules\Leave\Controllers\LeaveSetupController(),
    new App\Modules\Leave\Controllers\FloatingHolidaysController(),
    new App\Modules\Leave\Controllers\HolidaysController(),
] as $moduleController) {
    $moduleController->initController($request, service('response', null, false), service('logger'));
    check($moduleController->index($company)->getStatusCode() === 200, 'Branch HR can open the scoped module directory without a custom role');
}
$calendarEvents = new App\Modules\Leave\Services\CalendarEvents($db);
$calendarEvents->save($exitOrg, $attendanceScope, $locationActorId, (int) $allowed, '2099-12-20', 'Synthetic HR branch event', '', null, 0, bin2hex(random_bytes(16)));
$hrEvent = $db->table('hr_leave_calendar_events')->where($attendanceScope + ['name' => 'Synthetic HR branch event'])->get()->getRowArray();
check((int) $hrEvent['branch_id'] === (int) $allowed, 'Branch HR may publish an event to the assigned branch');
foreach ([0, (int) $private] as $blockedBranch) {
    try {
        $calendarEvents->save($exitOrg, $attendanceScope, $locationActorId, $blockedBranch, '2099-12-20', 'Synthetic out-of-scope edit', '',
            (int) $hrEvent['id'], 1, '');
        throw new RuntimeException('Branch HR moved an event outside the approved branch.');
    } catch (DomainException $error) {
        check(str_contains($error->getMessage(), 'outside'), 'Branch HR cannot move an event beyond the assigned scope');
    }
}
$calendarEvents->archive($exitOrg, $attendanceScope, $locationActorId, (int) $hrEvent['id'], 1, 'Synthetic event cleanup');
$hrInviteEmail = 'branch-hr-onboarding@example.test';
$db->table('hr_employee_onboarding')->insert($attendanceScope + ['branch_id' => $allowed, 'name' => 'Synthetic branch starter', 'email' => $hrInviteEmail]);
$hrDraftId = (int) $db->insertID();
$hrDraftController = new App\Modules\Employees\Controllers\EmployeeDetailsController();
$hrDraftController->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('post', ['action' => 'invite']);
$hrDraftController->save($company, $hrDraftId, 'onboarding');
$hrInvitationId = (int) $db->table('hr_employee_onboarding')->where($attendanceScope + ['id' => $hrDraftId])->get()->getRowArray()['invite_id'];
check($hrInvitationId > 0 && str_contains($hrDraftController->index($company, $hrDraftId, 'onboarding')->getBody(), 'cancel-employee-invitation'),
    'Branch HR can invite a saved starter and manage the pending invitation from that employee record');
$request->setGlobal('post', ['action' => 'cancel-invitation', 'invite_id' => (string) $hrInvitationId]);
$hrDraftController->save($company, $hrDraftId, 'onboarding');
check($db->table('hr_invites')->where($attendanceScope + ['id' => $hrInvitationId, 'revoked_at !=' => null])->countAllResults() === 1,
    'Branch HR can cancel the scoped invitation without organization access administration');
$request->setGlobal('post', []);
fwrite(STDOUT, "Passed default HR permissions, mixed-grant isolation, module directories, branch defaults and calendar writes.\n");
$locationSetup->initController($request, service('response', null, false), service('logger'));
$locationPage = $locationSetup->index($company)->getBody();
check(str_contains($locationPage, 'id="attendance-location-' . $allowed . '"')
    && ! str_contains($locationPage, 'id="attendance-location-' . $private . '"'), 'A second manager grant does not expand HR geofence configuration scope');
check(preg_match('/name="radius_km"[^>]*value="4"/', $locationPage) === 1
    && preg_match('/data-attendance-radius="4"\s+aria-pressed="true"/', $locationPage) === 1,
    'The branch editor opens with its saved radius and matching preset selected');
check(substr_count($locationPage, 'data-location-pin-editor="attendance-location-' . $allowed . '"') === 3
    && ! str_contains($locationPage, 'data-location-pin-editor="attendance-location-' . $private . '"')
    && ! str_contains($locationPage, 'data-location-address-lookup')
    && $locationModel->forBranches($attendanceScope, [$allowed, $private]) === $policies,
    'Branch pin links appear in List, Cards, and the editor without exposing other branches or creating revisions');
$request->setGlobal('post', array_replace($locationInput, ['branch_id' => (string) $private]));
$locationSetup->save($company);
check(str_contains((string) session()->getFlashdata('admin_error'), 'authorized to manage')
    && $locationSetup->index($other)->getStatusCode() === 403, 'Radius endpoints reject writes to other branches and reads across organizations');
$request->setGlobal('post', $locationInput);
$locationSetup->save($company);
check(str_contains((string) session()->getFlashdata('admin_error'), 'radius changed'), 'A stale editor cannot overwrite a branch radius');
auth()->logout();
auth('session')->login($orgAdmin);

$geofence = new App\Modules\Attendance\Services\AttendanceGeofence($db);
$geofence->configure($attendanceScope, null, $private, $bulkActor, 0, true,
    array_replace($locationInput, ['radius_km' => '6']), 'Synthetic home branch boundary');
$radiusEmployee = $records->requireInOrganization($attendanceScope, $bulkUsers[1]);
$work->assign($radiusEmployee, false, $bulkActor, null, $allowed, $completionToday, '', 'Synthetic visit for radius check');
$radiusEmployee = $attendance->employee((int) $radiusEmployee['user_id']);
$tapTime = new DateTimeImmutable();
$inKey = bin2hex(random_bytes(16));
$outside = ['latitude' => '0.04', 'longitude' => '0', 'accuracy_m' => '12'];
$uncertain = ['latitude' => '0.0355', 'longitude' => '0', 'accuracy_m' => '100'];
$inside = ['latitude' => '0.02', 'longitude' => '0', 'accuracy_m' => '12'];
foreach ([
    [[], 'Allow location access'],
    [['latitude' => ['0'], 'longitude' => '0', 'accuracy_m' => '1'], 'Allow location access'],
    [$outside, 'outside the permitted'],
    [$uncertain, 'too imprecise'],
] as [$location, $expected]) {
    try {
        $attendance->tapIn($radiusEmployee, $inKey, $tapTime, $allowed, $location);
        throw new RuntimeException('A bad location opened a visit session.');
    } catch (DomainException $error) {
        check(str_contains($error->getMessage(), $expected) && $attendance->open($radiusEmployee) === null, 'Rejected positions do not record attendance');
    }
}
$tapController = new App\Modules\Attendance\Controllers\Attendance();
auth()->logout();
auth('session')->login($users->findById((int) $radiusEmployee['user_id']));
$employeeDashboard->initController($request, service('response', null, false), service('logger'));
$radiusDashboard = $employeeDashboard->index()->getBody();
check(str_contains($radiusDashboard, 'data-attendance-radius="4"')
    && str_contains($radiusDashboard, 'aria-describedby="attendance-location-guidance"')
    && str_contains($radiusDashboard, 'data-attendance-branch-hint'),
    'The branch selector supplies the scoped radius and an accessible place to show the selected requirement');
$tapController->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('post', [
    'work_branch_id' => (string) $allowed, 'request_key' => $inKey,
    'location_latitude' => $inside['latitude'], 'location_longitude' => $inside['longitude'], 'location_accuracy_m' => $inside['accuracy_m'],
]);
$request->setHeader('X-HRM-Form', '1');
$tapResponse = $formFilter->after($request, $tapController->tapIn());
$request->removeHeader('X-HRM-Form');
check($attendance->open($radiusEmployee) !== null && $tapResponse->getStatusCode() === 200
    && json_decode($tapResponse->getBody(), true)['location'] === site_url('my-attendance'),
    'The regular tap endpoint passes location evidence and returns via the shared AJAX form handler');
$attendance->tapIn($radiusEmployee, $inKey, $tapTime, $allowed);
$radiusSession = $attendance->open($radiusEmployee);
$outKey = bin2hex(random_bytes(16));
$report = 'Synthetic location-checked shift complete';
$request->setGlobal('post', [
    'session_id' => (string) $radiusSession['id'], 'work_branch_id' => (string) $private, 'request_key' => $outKey, 'report' => $report,
    'location_latitude' => $outside['latitude'], 'location_longitude' => $outside['longitude'], 'location_accuracy_m' => $outside['accuracy_m'],
]);
$tapController->tapOut();
check(str_contains((string) session()->getFlashdata('attendance_error'), 'outside the permitted') && $attendance->open($radiusEmployee) !== null,
    'Tap Out ignores a different posted branch and retains the open session on rejection');
$employeeDashboard->initController($request, service('response', null, false), service('logger'));
$visitCheckout = $employeeDashboard->index()->getBody();
check(str_contains($visitCheckout, 'data-attendance-location="4"')
    && str_contains($visitCheckout, 'Location required within 4 km of your work branch')
    && str_contains($visitCheckout, 'Request a correction'), 'The open visit shows its checkout radius and a correction link');
$geofence->configure($attendanceScope, [$allowed], $allowed, $locationActorId, 1, true,
    array_replace($locationInput, ['radius_km' => '6']), 'Synthetic authorized radius revision');
$attendance->tapOut($radiusEmployee, (int) $radiusSession['id'], $outKey, $report, $tapTime->modify('+1 minute'), $outside);
$attendance->tapOut($radiusEmployee, (int) $radiusSession['id'], $outKey, $report, $tapTime->modify('+1 minute'));
$closed = (new App\Modules\Attendance\Models\AttendanceSessionModel($db))->findForEmployee($radiusEmployee, (int) $radiusSession['id']);
check((int) $closed['in_geofence_id'] === (int) $policies[$allowed]['id'] && (int) $closed['out_geofence_id'] > (int) $closed['in_geofence_id']
    && (int) $closed['in_accuracy_m'] === 12 && (int) $closed['out_distance_m'] > 4000 && ! isset($closed['latitude']),
    'Both taps retain their own version and rounded evidence without storing employee coordinates');

$geofence->configure($attendanceScope, [$allowed], $allowed, $locationActorId, 2, false, [], 'Synthetic switch off');
$attendance->tapIn($radiusEmployee, bin2hex(random_bytes(16)), $tapTime->modify('+2 minutes'), $allowed);
$ordinary = $attendance->open($radiusEmployee);
$attendance->tapOut($radiusEmployee, (int) $ordinary['id'], bin2hex(random_bytes(16)), $report, $tapTime->modify('+3 minutes'));
check($ordinary['in_geofence_id'] === null && $attendance->open($radiusEmployee) === null, 'Disabling the radius restores taps without geolocation');
echo "Passed scoped location controls, inside and outside tap checks, accuracy, independent revisions, and tap replay.\n";

$personalService = new App\Modules\Attendance\Services\EmployeeAttendanceLocations($db);
$personalModel = new App\Modules\Attendance\Models\EmployeeAttendanceLocationModel($db);
$personalPage = new App\Modules\Attendance\Controllers\EmployeeAttendanceLocationsController();
$personalPage->initController($request, service('response', null, false), service('logger'));
$employeeWithLocations = (int) $radiusEmployee['id'];
$personalPath = "organization/$company/attendance/location/employees/$employeeWithLocations";
$homeOffice = [
    'label' => 'Synthetic home office', 'reason' => 'Synthetic remote work assignment', 'enabled' => '1',
    'latitude' => '12.345678', 'longitude' => '77.567891', 'radius_km' => '.6', 'revision' => '0', 'location_key' => bin2hex(random_bytes(16)),
];
auth()->logout();
auth('session')->login($users->findById($locationActorId));
check($personalPage->employee($company, $employeeWithLocations)->getStatusCode() === 403
    && $personalPage->save($company, $employeeWithLocations)->getStatusCode() === 403,
    'Branch HR cannot view or change a personal location for an employee from a different home branch');
try {
    $personalService->save($attendanceScope, null, $employeeWithLocations, (int) $radiusEmployee['user_id'], $homeOffice['location_key'], 0, true, $homeOffice);
    throw new RuntimeException('An employee configured their own approved location.');
} catch (DomainException $error) {
    check(! $personalModel->hasEnabled($radiusEmployee), 'Employees cannot configure their own attendance locations');
}
auth()->logout();
auth('session')->login($orgAdmin);
$personalPage->initController($request, service('response', null, false), service('logger'));
$personalEditor = $personalPage->employee($company, $employeeWithLocations)->getBody();
check(str_contains($personalEditor, 'Add location') && str_contains($personalEditor, 'data-attendance-map')
    && str_contains($personalEditor, 'data-map-provider="google"')
    && str_contains($personalEditor, 'name="address"') && str_contains($personalEditor, 'data-location-address')
    && str_contains($personalEditor, 'data-location-pin-status') && str_contains($personalEditor, 'Save employee location')
    && str_contains($personalEditor, 'Home or remote location') && str_contains($personalEditor, csrf_token()),
    'Adding an employee location uses Google Maps with a CSRF-protected form');
$locationSetup->initController($request, service('response', null, false), service('logger'));
check(str_contains($locationSetup->index($company)->getBody(), 'data-map-provider="auto"'),
    'Branch editors retain automatic map selection');
$homeOffice['address'] = '7 Synthetic Lane, ' . str_repeat('Synthetic district and locality, ', 10) . 'Example City';
$request->setGlobal('post', $homeOffice);
$request->setHeader('X-HRM-Form', '1');
$personalResponse = $formFilter->after($request, $personalPage->save($company, $employeeWithLocations));
$request->removeHeader('X-HRM-Form');
$savedHome = $personalModel->current($radiusEmployee)[0];
check($personalResponse->getStatusCode() === 200 && json_decode($personalResponse->getBody(), true)['location'] === site_url($personalPath)
    && (int) $savedHome['radius_m'] === 600
    && ! str_contains($savedHome['centre_ciphertext'], $homeOffice['longitude'])
    && ! str_contains($savedHome['centre_ciphertext'], $homeOffice['address'])
    && $personalService::locationDetails($savedHome)['address'] === $homeOffice['address']
    && $personalService::centre($savedHome)['latitude'] === $homeOffice['latitude'], 'AJAX save encrypts addresses that fit the branch address limit with the map centre');
$personalPage->save($company, $employeeWithLocations);
check(count($personalModel->current($radiusEmployee)) === 1, 'Replaying the same create request does not add a second location');
$audit = $db->table('hr_admin_audit')->where('action', 'employee_attendance_location.configured')->get()->getRowArray();
check(! str_contains($audit['after_json'], $homeOffice['latitude']) && ! str_contains($audit['after_json'], $homeOffice['label'])
    && ! str_contains($audit['after_json'], $homeOffice['address']), 'Shared audit records exclude personal centres, addresses and location names');
$secondOffice = array_replace($homeOffice, ['label' => 'Synthetic remote office', 'latitude' => '13.456789', 'address' => '']);
$personalService->save($attendanceScope, null, $employeeWithLocations, $bulkActor, bin2hex(random_bytes(16)), 0, true, $secondOffice);
check(count($personalModel->current($radiusEmployee, true)) === 2, 'An employee may have multiple enabled locations');
$beforeLocationRead = $personalModel->current($radiusEmployee);
$withAddress = $personalPage->employee($company, $employeeWithLocations)->getBody();
check(substr_count($withAddress, '<span data-saved-location-address>' . $homeOffice['address'] . '</span>') === 2
    && substr_count($withAddress, 'data-location-pin-editor=') === 4
    && substr_count($withAddress, '<span data-location-pin-address hidden></span>') === 2
    && substr_count($withAddress, '<span data-location-pin-address>Address not recorded</span>') === 2,
    'List and Cards render a Google Maps result slot for every saved location below any existing address');
check($personalModel->current($radiusEmployee) === $beforeLocationRead,
    'Rendering the employee location directory leaves saved location revisions unchanged');
$legacyOffice = array_column($personalModel->current($radiusEmployee), null, 'label')[$secondOffice['label']];
$personalService->save($attendanceScope, null, $employeeWithLocations, $bulkActor, $legacyOffice['location_key'],
    (int) $legacyOffice['revision'], true, array_replace($secondOffice, ['address' => '8 Synthetic Lane, Example City']));
$updatedOffice = $personalModel->findCurrent($radiusEmployee, $legacyOffice['location_key']);
check($personalService::centre($updatedOffice) === $personalService::centre($legacyOffice)
    && $personalService::locationDetails($updatedOffice)['address'] === '8 Synthetic Lane, Example City',
    'An older saved pin can gain an address without changing the geofence centre');
auth()->logout();
auth('session')->login($users->findById((int) $radiusEmployee['user_id']));
$employeeDashboard->initController($request, service('response', null, false), service('logger'));
$protectedDashboard = $employeeDashboard->index()->getBody();
check(str_contains($protectedDashboard, 'data-personal-location-required="1"')
    && str_contains($protectedDashboard, 'id="attendance-location-guidance"')
    && ! str_contains($protectedDashboard, $homeOffice['longitude'])
    && ! str_contains($protectedDashboard, $homeOffice['label'])
    && ! str_contains($protectedDashboard, $homeOffice['address']), 'The employee receives the location requirement without private location settings');
$nextTap = $tapTime->modify('+4 minutes');
try {
    $attendance->tapIn($radiusEmployee, bin2hex(random_bytes(16)), $nextTap, $allowed);
    throw new RuntimeException('A branch with its check off bypassed an enabled personal location.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'Allow location access') && $attendance->open($radiusEmployee) === null,
        'Personal locations require a position even when the branch radius is off');
}
$attendance->tapIn($radiusEmployee, bin2hex(random_bytes(16)), $nextTap, $allowed, $homeOffice + ['accuracy_m' => '20']);
$homeSession = $attendance->open($radiusEmployee);
$attendance->tapOut($radiusEmployee, (int) $homeSession['id'], bin2hex(random_bytes(16)), $report, $nextTap->modify('+1 minute'), $secondOffice + ['accuracy_m' => '20']);
$personalSession = (new App\Modules\Attendance\Models\AttendanceSessionModel($db))->findForEmployee($radiusEmployee, (int) $homeSession['id']);
check((int) $personalSession['in_employee_location_id'] === (int) $savedHome['id']
    && $personalSession['out_employee_location_id'] !== $personalSession['in_employee_location_id']
    && $personalSession['in_geofence_id'] === null && $personalSession['out_geofence_id'] === null,
    'Two different approved employee locations can satisfy the start and end of the same session');
$attendance->tapIn($radiusEmployee, bin2hex(random_bytes(16)), $nextTap->modify('+2 minutes'), $private, $inside);
$officeSession = $attendance->open($radiusEmployee);
check($officeSession['in_employee_location_id'] === null && $officeSession['in_geofence_id'] !== null,
    'An enabled branch remains an approved site for an employee with personal locations');
$attendance->tapOut($radiusEmployee, (int) $officeSession['id'], bin2hex(random_bytes(16)), $report, $nextTap->modify('+3 minutes'), $inside);
echo "Passed private employee geofences, map markup, delegated permissions, and home or branch tap acceptance.\n";

$placeSearch = new App\Modules\Attendance\Controllers\AttendancePlaceSearchController();
$placeSearch->initController($request, service('response', null, false), service('logger'));
check($placeSearch->employee($company, $employeeWithLocations)->getStatusCode() === 403,
    'Employees cannot query map providers through the location settings endpoint');
auth()->logout();
auth('session')->login($users->findById($locationActorId));
$placeSearch->initController($request, service('response', null, false), service('logger'));
check($placeSearch->branch($company, $private)->getStatusCode() === 403
    && $placeSearch->employee($company, $employeeWithLocations)->getStatusCode() === 403,
    'Map search scopes branch and employee lookups to the delegated HR grant');
$request->setGlobal('post', ['source' => 'branches']);
$scopedBranchPicker = json_decode($placeSearch->branch($company, $allowed)->getBody(), true, flags: JSON_THROW_ON_ERROR);
$allowedBranchName = $db->table('hr_branches')->where($attendanceScope + ['id' => $allowed])->get()->getRowArray()['name'];
check(array_column($scopedBranchPicker['results'], 'label') === [$allowedBranchName],
    'Opening the saved branch list exposes only branches assigned to the delegated HR reviewer');
auth()->logout();
auth('session')->login($orgAdmin);
$placeSearch->initController($request, service('response', null, false), service('logger'));
$maps = config(Config\AttendanceMaps::class);
$previousGeocoder = $maps->geocoderUrl;
$maps->geocoderUrl = '';
$branchName = $db->table('hr_branches')->where($attendanceScope + ['id' => $private])->get()->getRowArray()['name'];
$request->setGlobal('post', ['q' => $branchName]);
$savedResults = json_decode($placeSearch->employee($company, $employeeWithLocations)->getBody(), true, flags: JSON_THROW_ON_ERROR)['results'];
check(array_column($savedResults, 'label') === [$branchName] && $savedResults[0]['latitude'] == 0,
    'Employee search falls back to authorized saved branch centres when no private geocoder is configured');

$unpinnedName = 'Fixture branch without a map pin';
$db->table('hr_branches')->insert($attendanceScope + ['name' => $unpinnedName, 'timezone' => 'Asia/Kolkata']);
$request->setGlobal('post', ['q' => $unpinnedName, 'source' => 'branches']);
$unpinned = json_decode($placeSearch->employee($company, $employeeWithLocations)->getBody(), true, flags: JSON_THROW_ON_ERROR)['results'];
check($unpinned === [['label' => $unpinnedName, 'latitude' => null, 'longitude' => null]],
    'Existing branches without a pin remain visible without suggesting a false centre');
$request->setGlobal('post', ['q' => '', 'source' => 'branches']);
$branchPicker = json_decode($placeSearch->employee($company, $employeeWithLocations)->getBody(), true, flags: JSON_THROW_ON_ERROR)['results'];
$expectedBranches = $db->table('hr_branches')->select('name')->where($attendanceScope + ['archived_at' => null])
    ->orderBy('name')->orderBy('id')->get()->getResultArray();
check(array_column($branchPicker, 'label') === array_column($expectedBranches, 'name')
    && in_array($savedResults[0], $branchPicker, true) && in_array($unpinned[0], $branchPicker, true),
    'The employee branch picker lists all active organization branches, including branches without pins');
$request->setGlobal('post', ['q' => 'F', 'source' => 'branches']);
$filteredBranchPicker = json_decode($placeSearch->employee($company, $employeeWithLocations)->getBody(), true, flags: JSON_THROW_ON_ERROR)['results'];
check(in_array($unpinned[0], $filteredBranchPicker, true), 'The saved branch list can be filtered starting with one character');

$fakeGeocoder = new class {
    public array $requests = [];
    public string $location = 'https://www.google.com/maps/search/?api=1&query=19.99%2C73.78';

    public function get(string $url, array $options)
    {
        $this->requests[] = [$url, $options];
        if ($options['query']['q'] === 'Central Road, Fixture City, 200001') {
            $point = ['type' => 'Point', 'coordinates' => [83.1, 25.6]];
            return service('response', null, false)->setJSON(['features' => [
                ['geometry' => $point, 'properties' => ['name' => 'Central Road', 'city' => 'Different City', 'postcode' => '200001']],
                ['geometry' => $point, 'properties' => ['name' => 'Central Road', 'city' => 'Fixture City', 'postcode' => '200001']],
                ['geometry' => $point, 'properties' => ['name' => 'Central Road', 'city' => 'Fixture City', 'postcode' => '200002']],
            ]]);
        }
        if (($options['query']['countrycode'] ?? '') === 'IN'
            || $options['query']['q'] === 'Synthetic Village, Uttar Pradesh 200001') {
            return service('response', null, false)->setJSON(['features' => [
                ['geometry' => ['type' => 'Point', 'coordinates' => [83.1, 25.6]],
                    'properties' => ['osm_key' => 'place', 'osm_value' => 'postcode', 'name' => '200001', 'countrycode' => 'IN']],
                ['geometry' => ['type' => 'Point', 'coordinates' => [83.9, 25.8]],
                    'properties' => ['osm_key' => 'place', 'osm_value' => 'postcode', 'name' => '200002', 'countrycode' => 'IN']],
            ]]);
        }

        return service('response', null, false)->setJSON(['features' => [
            ['geometry' => ['type' => 'Point', 'coordinates' => [73.78, 19.99]],
                'properties' => ['name' => 'Synthetic Park', 'city' => 'Synthetic City']],
            ['geometry' => ['type' => 'Point', 'coordinates' => [300, 19.99]], 'properties' => ['name' => 'Invalid']],
        ]]);
    }

    public function head(string $url, array $options)
    {
        $this->requests[] = [$url, $options];
        return service('response', null, false)->setStatusCode(302)->setHeader('Location', $this->location);
    }
};
Config\Services::injectMock('curlrequest', $fakeGeocoder);
$limitKey = 'hrm_map_search_' . (int) $orgAdmin->id;
$shareLimitKey = 'hrm_map_share_' . (int) $orgAdmin->id;
service('throttler')->remove($limitKey);
service('throttler')->remove($shareLimitKey);
try {
    $request->setGlobal('post', ['q' => 'Synthetic home address', 'source' => 'pin']);
    $placeSearch->initController($request, service('response', null, false), service('logger'));
    check($placeSearch->employee($company, $employeeWithLocations)->getStatusCode() === 400 && $fakeGeocoder->requests === [],
        'Pin entry never forwards address text to a provider');
    $maps->geocoderUrl = 'https://photon.komoot.io/api/';
    $request->setGlobal('post', ['q' => 'Synthetic address']);
    check($placeSearch->employee($company, $employeeWithLocations)->getStatusCode() === 400 && $fakeGeocoder->requests === [],
        'Configuring the public demo as a private endpoint does not send employee address queries');
    $maps->geocoderUrl = 'https://geocoder.example.test/api/';
    $placeSearch->initController($request, service('response', null, false), service('logger'));
    $request->setHeader('X-HRM-Form', '1');
    $mappedResponse = $formFilter->after($request, $placeSearch->employee($company, $employeeWithLocations));
    $request->removeHeader('X-HRM-Form');
    $mapped = json_decode($mappedResponse->getBody(), true, flags: JSON_THROW_ON_ERROR)['results'];
    check($mapped === [['label' => 'Synthetic Park, Synthetic City', 'latitude' => 19.99, 'longitude' => 73.78, 'approximate' => true]]
        && $mappedResponse->getHeaderLine('X-HRM-CSRF') === csrf_hash()
        && str_contains($mappedResponse->getHeaderLine('Cache-Control'), 'no-store'),
        'Authorized employee search returns validated coordinates and a refreshed CSRF token in a private response');
    check($fakeGeocoder->requests[0][0] === $maps->geocoderUrl
        && $fakeGeocoder->requests[0][1]['query'] === ['q' => 'Synthetic address', 'limit' => 5]
        && $fakeGeocoder->requests[0][1]['allow_redirects'] === false,
        'Only search text is sent to the configured geocoder');
    $placeSearch->initController($request, service('response', null, false), service('logger'));
    check($placeSearch->branch($company, $private)->getStatusCode() === 200 && count($fakeGeocoder->requests) === 2,
        'Branch map search uses the same approved provider');

    $request->setGlobal('post', ['pin_link' => 'https://maps.app.goo.gl/SyntheticPin?g_st=example']);
    $placeSearch->initController($request, service('response', null, false), service('logger'));
    $expanded = $placeSearch->employee($company, $employeeWithLocations);
    check(json_decode($expanded->getBody(), true, flags: JSON_THROW_ON_ERROR) === ['pinLink' => $fakeGeocoder->location]
        && str_contains($expanded->getHeaderLine('Cache-Control'), 'no-store')
        && $fakeGeocoder->requests[2][0] === 'https://maps.app.goo.gl/SyntheticPin'
        && $fakeGeocoder->requests[2][1]['allow_redirects'] === false,
        'Authorized share lookup makes one request to Google and returns a private response');

    $fakeGeocoder->location = 'https://maps.example.test/maps/search/?query=19.99%2C73.78';
    $placeSearch->initController($request, service('response', null, false), service('logger'));
    check($placeSearch->branch($company, $private)->getStatusCode() === 400 && count($fakeGeocoder->requests) === 4,
        'Share lookup rejects redirects outside Google Maps and never fetches the redirect');

    $request->setGlobal('post', ['pin_link' => 'https://maps.app.goo.gl.example.test/SyntheticPin']);
    $placeSearch->initController($request, service('response', null, false), service('logger'));
    check($placeSearch->employee($company, $employeeWithLocations)->getStatusCode() === 400
        && count($fakeGeocoder->requests) === 4, 'Unsupported share links make no outbound request');

    $request->setGlobal('post', ['q' => 'Synthetic Distant Landmark', 'source' => 'public']);
    $placeSearch->initController($request, service('response', null, false), service('logger'));
    check($placeSearch->employee($company, $employeeWithLocations)->getStatusCode() === 400
        && count($fakeGeocoder->requests) === 4, 'An explicit public source cannot bypass the configured private provider');
    $maps->geocoderUrl = '';
    service('throttler')->remove('hrm_map_search_public');
    $placeSearch->initController($request, service('response', null, false), service('logger'));
    $distant = $placeSearch->employee($company, $employeeWithLocations);
    check($distant->getStatusCode() === 200
        && json_decode($distant->getBody(), true, flags: JSON_THROW_ON_ERROR)['results'][0]['latitude'] === 19.99
        && $fakeGeocoder->requests[4][0] === 'https://photon.komoot.io/api/'
        && $fakeGeocoder->requests[4][1]['query'] === ['q' => 'Synthetic Distant Landmark', 'limit' => 5],
        'An authorized employee editor can explicitly search public places without any branch distance filter');

    service('throttler')->remove('hrm_map_search_public');
    $request->setGlobal('post', ['plus_locality' => 'Synthetic Village, Uttar Pradesh 200001']);
    $placeSearch->initController($request, service('response', null, false), service('logger'));
    $postal = $placeSearch->employee($company, $employeeWithLocations);
    check($postal->getStatusCode() === 200
        && json_decode($postal->getBody(), true, flags: JSON_THROW_ON_ERROR)['results'] === [
            ['label' => '200001', 'latitude' => 25.6, 'longitude' => 83.1],
        ] && $fakeGeocoder->requests[5][1]['query'] === ['q' => '200001', 'limit' => 5, 'countrycode' => 'IN'],
        'Short Plus Codes use the matching public postcode without exposing the precise location');

    $request->setGlobal('post', ['plus_locality' => 'Synthetic Village without a PIN']);
    $placeSearch->initController($request, service('response', null, false), service('logger'));
    check($placeSearch->employee($company, $employeeWithLocations)->getStatusCode() === 400
        && count($fakeGeocoder->requests) === 6, 'A locality without a postcode is never forwarded to the public provider');

    service('throttler')->remove('hrm_map_search_public');
    $request->setGlobal('post', ['q' => 'Synthetic Village, Uttar Pradesh 200001', 'source' => 'manual_address']);
    $placeSearch->initController($request, service('response', null, false), service('logger'));
    $manual = $placeSearch->employee($company, $employeeWithLocations);
    check($manual->getStatusCode() === 200
        && json_decode($manual->getBody(), true, flags: JSON_THROW_ON_ERROR)['results'] === [
            ['label' => '200001', 'latitude' => 25.6, 'longitude' => 83.1, 'approximate' => true],
        ] && $fakeGeocoder->requests[6][1]['query'] === ['q' => 'Synthetic Village, Uttar Pradesh 200001', 'limit' => 5],
        'The explicit development address search identifies area matches and excludes other postcodes');
    $maps->geocoderUrl = 'https://geocoder.example.test/api/';
    $placeSearch->initController($request, service('response', null, false), service('logger'));
    check($placeSearch->employee($company, $employeeWithLocations)->getStatusCode() === 400
        && count($fakeGeocoder->requests) === 7, 'Manual development search cannot bypass a configured private provider');

    $request->setGlobal('post', ['q' => 'Central Road', 'source' => 'address', 'city' => 'Fixture City', 'postcode' => '200001']);
    $placeSearch->initController($request, service('response', null, false), service('logger'));
    $refined = json_decode($placeSearch->employee($company, $employeeWithLocations)->getBody(), true, flags: JSON_THROW_ON_ERROR);
    check(array_column($refined['results'], 'label') === [
        'Central Road, Fixture City, 200001', 'Central Road, Different City, 200001',
    ], 'The selected postcode filters results and the named city ranks first');

    auth()->logout();
    auth('session')->login($users->findById($locationActorId));
    $request->setGlobal('post', ['pin_link' => 'https://maps.app.goo.gl/SyntheticPin']);
    $placeSearch->initController($request, service('response', null, false), service('logger'));
    check($placeSearch->employee($company, $employeeWithLocations)->getStatusCode() === 403
        && count($fakeGeocoder->requests) === 8, 'Share lookup requires access to the employee being configured');
} finally {
    $request->removeHeader('X-HRM-Form');
    $maps->geocoderUrl = $previousGeocoder;
    service('throttler')->remove($limitKey);
    service('throttler')->remove($shareLimitKey);
    service('throttler')->remove('hrm_map_search_public');
    Config\Services::resetSingle('curlrequest');
}
echo "Passed authorized map search, share link expansion, Plus Code reference lookup, private address routing, and branch fallback.\n";

$requester = (int) $radiusEmployee['user_id'];
$zone = new DateTimeZone($radiusEmployee['timezone']);
$requestTime = new DateTimeImmutable('now', $zone);
$firstDay = $requestTime->modify('+2 days')->setTime(0, 0);
$expiry = $firstDay->modify('+1 day');
$testLocation = ['latitude' => '55.123456', 'longitude' => '73.654321'];
$form = $testLocation + [
    'label' => 'Synthetic temporary work location', 'starts_on' => $firstDay->format('Y-m-d'),
    'ends_on' => $firstDay->format('Y-m-d'), 'request_key' => bin2hex(random_bytes(16)),
];
$proposals = new App\Modules\Attendance\Models\AttendanceLocationRequestModel($db);
$ownLocations = new App\Modules\Attendance\Controllers\MyWorkLocationsController();
auth()->logout();
auth('session')->login($users->findById($requester));
$ownLocations->initController($request, service('response', null, false), service('logger'));
$workLocationPage = $ownLocations->index()->getBody();
check(str_contains($workLocationPage, 'href="' . esc('#submit-work-location', 'attr') . '" data-editor-trigger')
    && str_contains($workLocationPage, 'data-record-editor data-attendance-location-editor')
    && str_contains($workLocationPage, 'class="attendance-location-form"')
    && str_contains($workLocationPage, 'name="request_key"')
    && str_contains($workLocationPage, 'Use my current location')
    && ! str_contains($workLocationPage, 'name="radius_km"'),
    'Employees can submit a pin through the shared location editor while HR sets the radius');
$request->setGlobal('post', $form);
$request->setHeader('X-HRM-Form', '1');
$submitted = $formFilter->after($request, $ownLocations->submit());
$request->removeHeader('X-HRM-Form');
$ownLocations->submit();
$proposed = $proposals->withKey($radiusEmployee, $form['request_key']);
check(json_decode($submitted->getBody(), true)['location'] === site_url('my-attendance/locations')
    && $proposed['status'] === 'pending' && count($proposals->own($radiusEmployee)) === 1
    && ! str_contains($proposed['centre_ciphertext'], $testLocation['latitude'])
    && count($personalModel->current($radiusEmployee)) === 2,
    'The shared form submits an encrypted, replay-safe request without enabling a location');
$pendingMarkup = $ownLocations->index()->getBody();
preg_match('/<table\b.*?<\/table>/s', $pendingMarkup, $locationTable);
check(substr_count($pendingMarkup, 'data-org-record-list="my-saved-work-locations" data-responsive-rows') === 1
    && str_contains($locationTable[0] ?? '', 'data-status-tone="warning">Pending</span>')
    && str_contains($locationTable[0] ?? '', 'data-status-tone="success">Approved</span>')
    && str_contains(html_entity_decode($locationTable[0] ?? ''), '?request=' . $proposed['id'] . '#location-request-' . $proposed['id'])
    && str_contains($pendingMarkup, 'data-record-cards'),
    'Employees see approved locations and pending requests in one collection with a request link');
$request->setGlobal('get', ['status' => 'Pending']);
$pendingOnly = $ownLocations->index()->getBody();
check(str_contains($pendingOnly, 'value="Pending" selected')
    && str_contains($pendingOnly, 'data-status-tone="warning">Pending</span>')
    && ! str_contains($pendingOnly, 'data-status-tone="success">Approved</span>'),
    'The shared status filter can show pending requests only');
$request->setGlobal('get', ['request' => (string) $proposed['id']]);
$pendingLocationDetail = $ownLocations->index()->getBody();
check(str_contains($pendingLocationDetail, 'id="location-request-' . $proposed['id'] . '"')
    && str_contains($pendingLocationDetail, 'Requested dates') && str_contains($pendingLocationDetail, 'Submitted')
    && str_contains($pendingLocationDetail, 'HR needs to review this pin')
    && ! str_contains($pendingLocationDetail, 'Current attendance location'),
    'A pending location deep link shows the request dates and approval requirement');
$request->setGlobal('get', []);

$approval = $form + ['decision' => 'approved', 'radius_km' => '0.1', 'reason' => 'Synthetic private approval reason', 'address' => '12 Synthetic Work Lane'];
$reviews = new App\Modules\Attendance\Services\AttendanceLocationRequests($db);
try {
    $reviews->decide($attendanceScope, null, $employeeWithLocations, (int) $proposed['id'], $requester, $approval, $requestTime);
    throw new RuntimeException('An employee reviewed their own request.');
} catch (DomainException) {
    check($proposals->requestFor($radiusEmployee, (int) $proposed['id'])['status'] === 'pending', 'Reject self-approval');
}

$reviewController = new App\Modules\Attendance\Controllers\EmployeeLocationReviewController();
$previewController = new App\Modules\Attendance\Controllers\AttendanceLocationTestController();
auth()->logout();
auth('session')->login($users->findById($locationActorId));
$reviewController->initController($request, service('response', null, false), service('logger'));
$previewController->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('post', $approval);
check($reviewController->decide($company, $employeeWithLocations, (int) $proposed['id'])->getStatusCode() === 403
    && $previewController->employee($company, $employeeWithLocations)->getStatusCode() === 403
    && $personalPage->employee($company, $employeeWithLocations)->getStatusCode() === 403
    && $proposals->pending($attendanceScope, [$allowed], $locationActorId) === [],
    'A branch grant outside the employee location scope cannot see, approve, or test a request');

auth()->logout();
auth('session')->login($orgAdmin);
$personalPage->initController($request, service('response', null, false), service('logger'));
$reviewEditor = $personalPage->employee($company, $employeeWithLocations)->getBody();
check(str_contains($reviewEditor, 'data-org-record-list="saved-employee-locations"')
    && str_contains($reviewEditor, 'data-org-record-list="pending-employee-location-requests"')
    && str_contains($reviewEditor, 'Employee section navigation') && str_contains($reviewEditor, 'id="employee-location-requests"')
    && substr_count($reviewEditor, 'data-record-cards') === 2
    && str_contains(html_entity_decode($reviewEditor), 'href="#review-location-' . $proposed['id'] . '" data-editor-trigger')
    && str_contains($reviewEditor, 'id="review-location-' . $proposed['id'] . '" data-record-editor')
    && substr_count($reviewEditor, 'data-location-pin-editor="review-location-' . $proposed['id'] . '">') === 3
    && $proposals->requestFor($radiusEmployee, (int) $proposed['id']) === $proposed
    && str_contains($reviewEditor, 'Approve location')
    && str_contains($reviewEditor, 'Request #' . $proposed['id'])
    && str_contains($reviewEditor, 'Submitted')
    && str_contains($personalPage->index($company)->getBody(), 'Review request'),
    'HR can review pending requests from the location directory and the shared List and Cards layouts');
$request->setGlobal('get', ['status' => 'Scheduled']);
$filteredLocationPage = $personalPage->employee($company, $employeeWithLocations)->getBody();
check(str_contains($filteredLocationPage, 'No locations match these filters.')
    && str_contains($filteredLocationPage, 'id="review-location-' . $proposed['id'] . '" data-record-editor'),
    'Saved location filters do not hide pending requests or break their inbox links');
$request->setGlobal('get', []);

foreach ([[0.0, 'inside'], [0.0008, 'boundary'], [0.002, 'outside']] as [$offset, $expected]) {
    $previewController->initController($request, service('response', null, false), service('logger'));
    $request->setGlobal('post', $approval + [
        'test_latitude' => (string) ((float) $testLocation['latitude'] + $offset),
        'test_longitude' => $testLocation['longitude'], 'test_accuracy' => '20',
    ]);
    $preview = json_decode($previewController->employee($company, $employeeWithLocations)->getBody(), true)['preview'];
    check($preview['status'] === $expected && $preview['radius_m'] === 100, 'Pre-enable radius test uses the same distance and accuracy rules as attendance');
}
check($attendance->open($radiusEmployee) === null && count($personalModel->current($radiusEmployee)) === 2,
    'Radius tests make no changes to attendance or approved locations');

$request->setGlobal('post', $approval);
$reviewController->initController($request, service('response', null, false), service('logger'));
$request->setHeader('X-HRM-Form', '1');
$reviewResponse = $formFilter->after($request, $reviewController->decide($company, $employeeWithLocations, (int) $proposed['id']));
$request->removeHeader('X-HRM-Form');
$reviewController->decide($company, $employeeWithLocations, (int) $proposed['id']);
$approved = $proposals->requestFor($radiusEmployee, (int) $proposed['id']);
check(json_decode($reviewResponse->getBody(), true)['location'] === site_url($personalPath)
    && $approved['status'] === 'approved' && $approved['location_id'] !== null
    && count($personalModel->current($radiusEmployee)) === 3
    && $proposals->pending($attendanceScope, null, (int) $orgAdmin->id) === [],
    'HR approval atomically writes one dated radius rule and removes the request from the pending queue');
check(str_contains($personalPage->index($company)->getBody(), $form['label'])
    && str_contains($personalPage->employee($company, $employeeWithLocations)->getBody(), 'Scheduled')
    && $db->table('hr_admin_audit')->like('after_json', $approval['reason'])->countAllResults() === 0,
    'HR sees upcoming expiries and scheduled status while the review reason stays out of shared audit logs');

$reported = $testLocation + ['accuracy_m' => '20'];
foreach ([$firstDay->modify('-1 second'), $expiry] as $outsideWindow) {
    try {
        $attendance->tapIn($radiusEmployee, bin2hex(random_bytes(16)), $outsideWindow, $private, $reported);
        throw new RuntimeException('A temporary rule matched outside its period.');
    } catch (DomainException $error) {
        check(str_contains($error->getMessage(), 'outside the permitted') && $attendance->open($radiusEmployee) === null,
            'Temporary work locations cannot be used before the first day or after the last day');
    }
}
$attendance->tapIn($radiusEmployee, bin2hex(random_bytes(16)), $firstDay, $private, $reported);
$scheduledSession = $attendance->open($radiusEmployee);
$attendance->tapOut($radiusEmployee, (int) $scheduledSession['id'], bin2hex(random_bytes(16)), $report, $expiry->modify('-1 second'), $reported);
$scheduledSession = (new App\Modules\Attendance\Models\AttendanceSessionModel($db))->findForEmployee($radiusEmployee, (int) $scheduledSession['id']);
check((int) $scheduledSession['in_employee_location_id'] === (int) $approved['location_id']
    && (int) $scheduledSession['out_employee_location_id'] === (int) $approved['location_id'],
    'Both taps accept the approved location within its inclusive home-branch dates');

$rejectedKey = bin2hex(random_bytes(16));
$reviews->submit($radiusEmployee, $rejectedKey, array_replace($form, ['label' => 'Synthetic declined site']), $requestTime);
$rejected = $proposals->withKey($radiusEmployee, $rejectedKey);
$reviews->decide($attendanceScope, null, $employeeWithLocations, (int) $rejected['id'], (int) $orgAdmin->id,
    ['decision' => 'declined', 'reason' => 'Confirm the workplace'], $requestTime);
check($proposals->requestFor($radiusEmployee, (int) $rejected['id'])['status'] === 'declined'
    && count($personalModel->current($radiusEmployee)) === 3, 'Declining a request makes no new location rule');
auth()->logout();
auth('session')->login($users->findById($requester));
$ownLocations->initController($request, service('response', null, false), service('logger'));
$reviewedStatus = $ownLocations->index()->getBody();
check(str_contains($reviewedStatus, 'data-status-tone="success">Approved</span>') && str_contains($reviewedStatus, 'Past requests and HR decisions')
    && str_contains($reviewedStatus, 'Scheduled') && str_contains($reviewedStatus, display_date($form['starts_on']))
    && str_contains($reviewedStatus, $approval['reason']) && ! str_contains($reviewedStatus, $testLocation['latitude']),
    'The employee can see their approved schedule and review reason without exposing saved coordinates in the page');
$request->setGlobal('get', ['q' => 'Synthetic Work Lane', 'status' => 'Scheduled']);
$filteredWorkLocations = $ownLocations->index()->getBody();
check(substr_count($filteredWorkLocations, '<small class="record-name-subtitle">12 Synthetic Work Lane</small>') === 2
    && str_contains($filteredWorkLocations, 'value="Scheduled" selected')
    && str_contains($filteredWorkLocations, '2 active') && str_contains($filteredWorkLocations, 'Past requests and HR decisions'),
    'Saved location search and status filters preserve the request history');
$request->setGlobal('get', ['request' => (string) $approved['id']]);
$approvedLocationDetail = $ownLocations->index()->getBody();
check(str_contains($approvedLocationDetail, 'id="location-request-' . $approved['id'] . '"')
    && str_contains($approvedLocationDetail, 'Current attendance location') && str_contains($approvedLocationDetail, '0.1 km')
    && str_contains($approvedLocationDetail, '12 Synthetic Work Lane') && str_contains($approvedLocationDetail, $approval['reason'])
    && ! str_contains($approvedLocationDetail, $testLocation['longitude']), 'The approved request links to its private rule and shows only display fields');
$approvedRule = array_column($personalModel->current($radiusEmployee), null, 'id')[$approved['location_id']];
$personalService->save($attendanceScope, null, $employeeWithLocations, (int) $orgAdmin->id, $approvedRule['location_key'],
    (int) $approvedRule['revision'], false, array_replace($approval, ['reason' => 'Synthetic availability change']));
$revisedLocationDetail = $ownLocations->index()->getBody();
check(str_contains($revisedLocationDetail, 'Approved by HR') && str_contains($revisedLocationDetail, 'data-status-tone="neutral">Disabled')
    && str_contains($revisedLocationDetail, '12 Synthetic Work Lane'),
    'A request links to the latest revision and distinguishes a disabled location from its original approval');
auth()->logout();
auth('session')->login($staff);
$ownLocations->initController($request, service('response', null, false), service('logger'));
$foreignLocationDetail = $ownLocations->index()->getBody();
check(str_contains($foreignLocationDetail, 'This location request is unavailable.')
    && ! str_contains($foreignLocationDetail, '12 Synthetic Work Lane') && ! str_contains($foreignLocationDetail, $approval['reason']),
    'Another employee cannot open a direct work location request link');
echo "Passed work location requests, scoped review, radius testing, and timed Tap In and Tap Out eligibility.\n";

auth()->logout();
auth('session')->login($orgAdmin);
$request->setGlobal('get', ['employee' => (string) $staffId, 'year' => (string) $monthlyYear]);
$leaveSetupPage = new App\Modules\Leave\Controllers\LeaveSetupController();
$leaveSetupPage->initController($request, service('response', null, false), service('logger'));
$leaveSetupMarkup = $leaveSetupPage->index($company)->getBody();
check(str_contains($leaveSetupMarkup, '<details class="filter-panel">')
    && str_contains(html_entity_decode($leaveSetupMarkup), 'href="#leave-balance-adjustment" data-editor-trigger')
    && str_contains($leaveSetupMarkup, 'id="leave-balance-adjustment" data-record-editor')
    && str_contains($leaveSetupMarkup, 'name="' . csrf_token() . '"')
    && ! str_contains($leaveSetupMarkup, 'data-native-submit'),
    'Leave balance filters and adjustment editor use the shared record and AJAX conventions');
check(substr_count($leaveSetupMarkup, 'class="record-toolbar-count"') === 1
    && str_contains($leaveSetupMarkup, 'data-record-table') && str_contains($leaveSetupMarkup, 'data-record-cards')
    && str_contains($leaveSetupMarkup, 'data-org-record-list="employee-leave-ledger"')
    && ! str_contains($leaveSetupMarkup, 'id="leave-type-form"')
    && ! str_contains($leaveSetupMarkup, 'class="eyebrow"'),
    'Existing balance URLs expose their own List and Cards layouts, history, and adjustment action');
$request->setGlobal('get', ['status' => 'Active']);
$leaveTypesMarkup = $leaveSetupPage->index($company)->getBody();
check(str_contains($leaveTypesMarkup, 'data-org-record-list="leave-types"')
    && str_contains($leaveTypesMarkup, '<option value="Active" selected>')
    && str_contains($leaveTypesMarkup, '>1 active</span>')
    && str_contains(html_entity_decode($leaveTypesMarkup), 'href="#leave-type-form" data-editor-trigger')
    && ! str_contains($leaveTypesMarkup, 'id="leave-balance-adjustment"'),
    'Leave types opens on its own tab with the standard records, active filter count and Add action');
$request->setGlobal('post', [
    'action' => 'adjust', 'employee' => (string) $staffId, 'year' => (string) $leaveYear, 'type_id' => (string) $leaveType,
    'days' => '3.5', 'reason' => 'Synthetic allowance', 'request_key' => $creditKey,
]);
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
$balanceReply = $formFilter->after($request, $leaveSetupPage->save($company));
$request->removeHeader('X-HRM-Form');
check(json_decode($balanceReply->getBody(), true)['location'] === site_url("organization/$company/leave/setup")
    . '?' . http_build_query(['year' => $leaveYear, 'employee' => $staffId])
    && session()->getFlashdata('admin_notice') === 'Leave balance adjustment recorded.',
    'AJAX adjustment returns to the selected employee and year on replay');

$creditPage = new App\Modules\Leave\Controllers\LeaveCreditsController();
$creditPage->initController($request, service('response', null, false), service('logger'));
$creditMarkup = $creditPage->index($company)->getBody();
check(str_contains($creditMarkup, 'data-record-table') && str_contains($creditMarkup, 'data-record-cards')
    && str_contains($creditMarkup, 'name="' . csrf_token() . '"') && ! str_contains($creditMarkup, 'data-native-submit'),
    'Leave credits uses the saved record layout and shared AJAX forms');
foreach (['accrual' => 'Accrual month', 'carry' => 'Balance year to close', 'comp_off' => 'Eligible work date'] as $action => $field) {
    check(str_contains(html_entity_decode($creditMarkup), 'href="#leave-credit-' . $action . '" data-editor-trigger')
        && str_contains($creditMarkup, 'id="leave-credit-' . $action . '" data-record-editor')
        && str_contains($creditMarkup, $field),
        'Each leave posting opens the shared editor with its own period label');
}
$request->setGlobal('post', [
    'action' => 'accrual', 'employee' => (string) $staffId, 'type_id' => (string) $policyType,
    'period' => $monthlyPeriod->format('Y-m'), 'reason' => 'Synthetic accrual replay through AJAX',
]);
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
$creditReply = $formFilter->after($request, $creditPage->save($company));
$request->removeHeader('X-HRM-Form');
check($creditReply->getStatusCode() === 200
    && json_decode($creditReply->getBody(), true)['location'] === site_url("organization/$company/leave/credits")
    && session()->getFlashdata('admin_notice') === 'This accrual was already posted.',
    'The redesigned page retains the shared AJAX redirect and posting replay protection');

$employmentSettings = new App\Modules\Organizations\Controllers\SettingsController();
$employmentSettings->initController($request, service('response', null, false), service('logger'));
$optionsInput = [
    'timezone' => 'Asia/Kolkata', 'contracted_hours_options' => "24\r\n32.5\r\n24.00",
    'employment_type_options' => "Full-time\nClinic relief",
];
$request->setGlobal('post', $optionsInput);
$employmentSettings->save($company);
$settingsWithOptions = $employmentSettings->index($company)->getBody();
check(str_contains($settingsWithOptions, '24.00') && str_contains($settingsWithOptions, '32.50')
    && str_contains($settingsWithOptions, 'Clinic relief') && str_contains($settingsWithOptions, 'More organization setup'),
    'General settings saves and displays normalized options and setup links');
$request->setGlobal('post', ['timezone' => 'Asia/Kolkata', 'contracted_hours_options' => '167.999']);
$employmentSettings->save($company);
$scopedOrg = (new App\Modules\Organizations\Models\OrganizationReadModel($db))->activeCompany($company, $tenant);
check(App\Modules\Organizations\Services\ContractedHours::options($scopedOrg) === ['42.25', '24.00', '32.50'],
    'Invalid quantities do not overwrite the existing choices');

$configuredEmployee = [
    'first_name' => 'Synthetic', 'last_name' => 'Relief', 'email' => 'configuration-relief@example.test',
    'branch_id' => (string) $allowed, 'employment_type' => 'Clinic relief', 'contracted_hours_option' => '24.00',
];
$request->setGlobal('post', $configuredEmployee);
$organization->save($company, 'employees');
$configuredDraft = $db->table('hr_employee_onboarding')->where($employeeScope + ['email' => $configuredEmployee['email']])->get()->getRowArray();
$configuredProfile = json_decode($configuredDraft['onboarding_profile'], true);
check($configuredProfile['contracted_hours'] === '24.00' && $configuredProfile['employment_type'] === 'Clinic relief',
    'New employees may use a configured alternative to the company-wide hours default');

$recordForHours = (new App\Modules\Employees\Models\EmployeeModel($db))->requireInOrganization($employeeScope, $staffId);
$configuredEdit = [
    'name' => $recordForHours['name'], 'branch_id' => (string) $recordForHours['branch_id'],
    'department_id' => (string) $recordForHours['department_id'], 'designation_id' => (string) $recordForHours['designation_id'],
    'contracted_hours_option' => '32.50',
];
$request->setGlobal('post', array_replace($configuredEdit, ['contracted_hours_option' => '55.00']));
$employeeDetails->save($company, $staffId);
check(str_contains((string) session()->getFlashdata('admin_error'), 'Choose contracted hours from General settings'),
    'An employee edit cannot submit hours outside the organization list');
$request->setGlobal('post', $configuredEdit);
$employeeDetails->save($company, $staffId);
$hoursHistory = $employmentPage->index($company, $staffId)->getBody();
check(str_contains($hoursHistory, 'Contracted hours changed') && str_contains($hoursHistory, '37.50 hours/week → 32.50 hours/week'),
    'An explicit contracted-hours change appears in employee history');
$request->setGlobal('post', array_replace($optionsInput, ['contracted_hours_options' => '24']));
$employmentSettings->save($company);
$request->setGlobal('post', array_replace($configuredEdit, ['contracted_hours_option' => 'keep']));
$employeeDetails->save($company, $staffId);
$recordForHours = (new App\Modules\Employees\Models\EmployeeModel($db))->requireInOrganization($employeeScope, $staffId);
check(json_decode($recordForHours['onboarding_profile'], true)['contracted_hours'] === '32.50',
    'Removing a choice leaves previously recorded contracts intact');
echo "Passed organization employment choices, scope, onboarding, and history.\n";

$request->setGlobal('get', []);
$request->setGlobal('post', [
    'kind' => 'attendance', 'view_kind' => 'attendance', 'name' => 'Example attendance policy',
    'rules' => 'Synthetic attendance policy description',
]);
$masterPages->save($company);
$shiftsMarkup = $masterPages->index($company, 'shifts')->getBody();
$weeklyOffMarkup = $masterPages->index($company, 'weekly-off')->getBody();
$attendancePoliciesMarkup = $masterPages->index($company, 'attendance-policies')->getBody();
foreach ([
    [$shiftsMarkup, 'new-shift', 'on the same day'],
    [$weeklyOffMarkup, 'new-weekly_off', 'Saturday'],
    [$attendancePoliciesMarkup, 'new-attendance', 'Synthetic attendance policy description'],
] as [$catalogMarkup, $editorId, $recordText]) {
    check(str_contains($catalogMarkup, 'data-record-table') && str_contains($catalogMarkup, 'data-record-cards')
        && str_contains($catalogMarkup, 'data-org-view="list"') && str_contains($catalogMarkup, 'data-org-view="cards"')
        && str_contains($catalogMarkup, '<details class="filter-panel">')
        && str_contains($catalogMarkup, 'id="' . $editorId . '" data-record-editor')
        && str_contains($catalogMarkup, $recordText),
        'Master pages use the shared record layouts, filters and editors');
}
$request->setGlobal('get', ['q' => 'no-shift-matches-this']);
$emptyShifts = $masterPages->index($company, 'shifts')->getBody();
check(str_contains($emptyShifts, 'Showing 0 of ') && str_contains($emptyShifts, '>1 active</span>')
    && str_contains($emptyShifts, 'No records match these filters.'),
    'Scoped master search shows the active count and an empty result');
$request->setGlobal('post', ['kind' => 'shift', 'view_kind' => 'shift', 'return_q' => 'Example',
    'id' => $firstShift, 'name' => 'Example shift', 'start_time' => '09:00', 'end_time' => '17:00']);
$savedShift = $masterPages->save($company);
check($savedShift->getHeaderLine('Location') === site_url("organization/$company/masters/shifts") . '?q=Example',
    'Editing a shift returns to its dedicated page and preserves the current search');
$request->setGlobal('get', []);
$workDefaultsMarkup = $defaultPages->index($company, 'work')->getBody();
$request->setGlobal('get', ['branch' => (string) $allowed, 'date' => '2000-01-01']);
$pastWorkDefaults = $defaultPages->index($company, 'work')->getBody();
check(substr_count($workDefaultsMarkup, 'data-work-tone=') === 7
    && str_contains($workDefaultsMarkup, 'data-work-section="hours"')
    && str_contains($pastWorkDefaults, 'data-work-tone="missing"')
    && str_contains($pastWorkDefaults, 'data-work-tone="disabled"'),
    'Work defaults distinguish missing assignments, disabled policies and the working-hours editor');
check(str_contains($pastWorkDefaults, '>2 active</span>') && str_contains($pastWorkDefaults, '>Reset</a>')
    && ! str_contains($pastWorkDefaults, 'id="defaults-editor"') && str_contains($pastWorkDefaults, 'Past settings are read-only.'),
    'Work defaults show a reset action for active filters and keep past dates read-only');
$request->setGlobal('get', []);
$rulesPage = new App\Modules\Leave\Controllers\LeaveRulesController();
$rulesPage->initController($request, service('response', null, false), service('logger'));
$leaveRulesMarkup = $rulesPage->index($company)->getBody();
$leaveDefaultsMarkup = $defaultPages->index($company, 'leave')->getBody();
check(str_contains($workDefaultsMarkup, 'configuration-facts') && str_contains($workDefaultsMarkup, 'id="defaults-editor" data-record-editor')
    && str_contains(html_entity_decode($workDefaultsMarkup), 'href="#defaults-editor" data-editor-trigger')
    && str_contains($workDefaultsMarkup, 'data-org-record-list="work-default-revisions"') && str_contains($workDefaultsMarkup, 'data-record-cards')
    && str_contains($leaveRulesMarkup, 'configuration-facts') && str_contains($leaveRulesMarkup, 'id="leave-rule-editor" data-record-editor')
    && str_contains($leaveRulesMarkup, 'data-org-record-list="leave-rule-revisions"') && str_contains($leaveRulesMarkup, 'data-record-cards')
    && str_contains($leaveDefaultsMarkup, 'data-org-record-list="leave-default-revisions"') && str_contains($leaveDefaultsMarkup, 'data-record-cards')
    && str_contains($leaveDefaultsMarkup, 'name="probation_leave_mode"'),
    'Dated defaults and rules have readable summaries and centered record editors');
echo "Passed settings record layouts, filters, and edit redirects.\n";

$branchMarkup = $organization->section($company, 'branches')->getBody();
$rolesMarkup = $organization->section($company, 'roles')->getBody();
$admin->invite((int) $orgAdmin->id, $company, $allowed, 'hr', 'pending-access@example.test');
$invitationsMarkup = $organization->section($company, 'users')->getBody();
$request->setGlobal('get', ['view' => 'grants', 'q' => 'delegate@example.test']);
$usersGrantsMarkup = $organization->section($company, 'users')->getBody();
$accessListMarkup = static fn (string $page): string => explode('</table>', explode('data-record-table', $page, 2)[1] ?? '', 2)[0];
$invitationTable = $accessListMarkup($invitationsMarkup);
$grantTable = $accessListMarkup($usersGrantsMarkup);
check(str_contains($usersGrantsMarkup, 'delegate@example.test')
    && str_contains($usersGrantsMarkup, 'Revoke access')
    && ! str_contains($grantTable, 'org-admin@example.test')
    && str_contains($invitationsMarkup, 'Cancel invitation'),
    'Access tabs keep access administration and invitation actions separate');
$invitationCards = explode('data-record-cards hidden>', $invitationsMarkup, 2)[1] ?? '';
$grantCards = explode('data-record-cards hidden>', $usersGrantsMarkup, 2)[1] ?? '';
check(str_contains($invitationsMarkup, 'data-org-record-list="invitations" data-responsive-rows')
    && str_contains($invitationTable, 'class="record-row-identity"')
    && str_contains($invitationTable, 'data-column="Role"') && str_contains($invitationTable, 'data-status-tone="info"')
    && str_contains($invitationTable, 'data-status-tone="warning"')
    && str_contains(html_entity_decode($invitationTable), 'aria-label="Cancel invitation for pending-access@example.test"')
    && str_contains($grantTable, 'data-column="Scope"') && str_contains($grantTable, 'data-status-tone="success"')
    && str_contains(html_entity_decode($grantTable), 'aria-label="Revoke access for delegate@example.test"'),
    'Both access lists show responsive labels, account icons, distinct badges and accessible record actions');
check(str_contains($invitationCards, 'class="access-record-card"')
    && str_contains($invitationCards, 'data-status-tone="warning"')
    && str_contains($invitationCards, 'data-action-tone="danger"')
    && str_contains($invitationCards, 'class="badge access-role-badge"')
    && str_contains(html_entity_decode($invitationCards), 'aria-label="Cancel invitation for pending-access@example.test"')
    && str_contains($grantCards, 'class="access-record-details"')
    && str_contains(html_entity_decode($grantCards), 'aria-label="Revoke access for delegate@example.test"'),
    'Invitation and grant cards retain their details and expose the same centered editors as List');

$staffAccountId = (int) $staff->id;
foreach ([null, $allowed] as $hrBranch) {
    $staffHrCode = $admin->invite((int) $orgAdmin->id, $company, $hrBranch, 'hr', 'staff@example.test');
    $admin->accept($staffHrCode, $staff, '');
}
$staffHrScope = ['company_id' => $company, 'tenant_id' => $tenant, 'user_id' => $staffAccountId, 'role' => 'hr'];
$companyHrGrant = $db->table('hr_access_grants')->where($staffHrScope + ['branch_id' => null])->get()->getRowArray();
$branchHrGrant = $db->table('hr_access_grants')->where($staffHrScope + ['branch_id' => $allowed])->get()->getRowArray();
$companyHr = App\Modules\Access\Services\AdminAccess::organizationAccess($staffAccountId, $attendanceCompany);
check(array_diff(['users', 'roles', 'audit', 'attendance_review', 'payroll_run_approve', 'performance_approve'], $companyHr['company']) === []
    && ! App\Modules\Access\Services\AdminAccess::platform($staff),
    'Organization-wide HR inherits company capabilities without a Platform Super Admin grant');
$usersPage = new App\Modules\Organizations\Controllers\UsersController();
$usersPage->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('get', ['view' => 'grants', 'q' => 'staff@example.test', 'status' => 'Active']);
$staffHrMarkup = html_entity_decode($usersPage->index($company)->getBody());
check(str_contains($staffHrMarkup, 'HR · Entire organization')
    && str_contains($staffHrMarkup, 'Other active HR grants for this account in this organization: 1.'),
    'The revoke confirmation identifies the grant scope and indicates the remaining HR grant');
$previousMethod = $request->getMethod();
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
$revokeHr = static function (array $grant) use ($request, $formFilter, $usersPage, $company) {
    $request->setGlobal('post', ['action' => 'revoke', 'id' => (string) $grant['id'], 'return_view' => 'grants',
        'return_q' => 'staff@example.test', 'return_status' => 'Active']);
    return $formFilter->after($request, $usersPage->save($company));
};
$hrRevocation = $revokeHr($companyHrGrant);
check($hrRevocation->getStatusCode() === 200 && json_decode($hrRevocation->getBody(), true)['location']
    === site_url("organization/$company/users") . '?view=grants&q=staff%40example.test&status=Revoked',
    'The shared AJAX form returns to the revoked grant and keeps the account search');
$staffAccess = App\Modules\Access\Services\AdminAccess::organizationAccess($staffAccountId, $attendanceCompany);
check($db->table('hr_access_grants')->where($staffHrScope + ['id' => $companyHrGrant['id']])->get()->getRowArray()['revoked_at'] !== null
    && App\Modules\Access\Services\AdminAccess::branchesFor($staffAccess, 'attendance') === [(int) $allowed]
    && ! in_array('attendance', $staffAccess['company'], true),
    'Revoking the company HR grant removes company-wide HR access while the branch grant remains active');
$revokeHr($companyHrGrant);
$revokeHr($branchHrGrant);
$request->removeHeader('X-HRM-Form')->setMethod($previousMethod);
$request->setGlobal('post', []);
check($db->table('hr_admin_audit')->where($attendanceScope + ['action' => 'grant.revoked', 'subject_id' => $companyHrGrant['id']])->countAllResults() === 1
    && ! in_array('attendance', App\Modules\Access\Services\AdminAccess::organizationPermissions($staffAccountId, $attendanceCompany), true)
    && $attendance->employee($staffAccountId) !== null,
    'Replaying a revoke creates no extra audit, and revoking the remaining HR grant removes team access while personal attendance remains available');

$admin->restoreGrant((int) $orgAdmin->id, $attendanceScope, (int) $branchHrGrant['id']);
$branchHrGrant = $db->table('hr_access_grants')->where('id', $branchHrGrant['id'])->get()->getRowArray();
$changeFields = [
    'operation' => 'change_role', 'new_role' => 'branch_manager', 'expected_granted_at' => $branchHrGrant['granted_at'],
    'reason' => 'Test branch access update', 'return_q' => 'staff@example.test', 'return_branch' => (string) $allowed,
];
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
$request->setGlobal('post', array_replace($changeFields, ['new_role' => 'org_admin']));
check($employeeRoster->saveAccessHolder($other, (int) $branchHrGrant['id'])->getStatusCode() === 403,
    'Access Holder updates deny cross-organization requests');
$employeeRoster->saveAccessHolder($company, (int) $branchHrGrant['id']);
check(str_contains(session()->getFlashdata('admin_error'), 'role available')
    && $db->table('hr_access_grants')->where(['id' => $branchHrGrant['id'], 'revoked_at' => null])->countAllResults() === 1,
    'Access Holders cannot elevate an existing grant to Organization Admin');
$request->setGlobal('post', $changeFields);
$changeResponse = $formFilter->after($request, $employeeRoster->saveAccessHolder($company, (int) $branchHrGrant['id']));
$managerGrant = $db->table('hr_access_grants')->where(array_replace($staffHrScope, ['role' => 'branch_manager']) + [
    'branch_id' => $allowed, 'revoked_at' => null,
])->get()->getRowArray();
check($managerGrant !== null && json_decode($changeResponse->getBody(), true)['location']
    === site_url("organization/$company/employees/access-holders") . "?q=staff%40example.test&branch=$allowed"
    && $db->table('hr_access_grants')->where(['id' => $branchHrGrant['id'], 'revoked_at' => null])->countAllResults() === 0,
    'Role change replaces only the selected grant, preserves branch scope, and returns through shared AJAX');
$employeeRoster->saveAccessHolder($company, (int) $branchHrGrant['id']);
check($db->table('hr_admin_audit')->where($attendanceScope + ['action' => 'grant.role_changed', 'subject_id' => $branchHrGrant['id']])->countAllResults() === 1,
    'Role change replay does not create another grant or audit entry');
$request->setGlobal('post', ['operation' => 'revoke', 'expected_granted_at' => $managerGrant['granted_at'], 'reason' => '']);
$employeeRoster->saveAccessHolder($company, (int) $managerGrant['id']);
check($db->table('hr_access_grants')->where(['id' => $managerGrant['id'], 'revoked_at' => null])->countAllResults() === 1,
    'Revoking from Access Holders requires a reason');
$request->setGlobal('post', ['operation' => 'revoke', 'expected_granted_at' => $managerGrant['granted_at'], 'reason' => 'Test access removal']);
$formFilter->after($request, $employeeRoster->saveAccessHolder($company, (int) $managerGrant['id']));
$grantAudit = $db->table('hr_admin_audit')->where($attendanceScope + ['action' => 'grant.revoked', 'subject_id' => $managerGrant['id']])->get()->getRowArray();
check(json_decode($grantAudit['after_json'] ?? '{}', true)['reason'] === 'Test access removal'
    && $attendance->employee($staffAccountId) !== null,
    'The Access Holders revoke audits its reason and other grants continue to work');
$revokedManager = $db->table('hr_access_grants')->where('id', $managerGrant['id'])->get()->getRowArray();
$request->setGlobal('get', ['view' => 'revoked', 'q' => 'staff@example.test', 'role' => 'branch_manager']);
$revokedHolders = html_entity_decode($employeeRoster->accessHolders($company)->getBody());
check(str_contains($revokedHolders, 'Revoked access grants') && str_contains($revokedHolders, 'Revoked on')
    && substr_count($revokedHolders, 'href="#employee-grant-' . $managerGrant['id'] . '-restore"') === 2
    && str_contains($revokedHolders, 'name="view" value="revoked"'),
    'The Revoked tab preserves filters and offers Restore access in both layouts');
$restoreFields = [
    'operation' => 'restore', 'expected_granted_at' => $revokedManager['granted_at'], 'expected_revoked_at' => $revokedManager['revoked_at'],
    'reason' => 'Restore reviewed branch access', 'return_view' => 'revoked', 'return_q' => 'staff@example.test',
];
$request->setGlobal('post', array_replace($restoreFields, ['expected_revoked_at' => '2000-01-01T00:00:00Z']));
$employeeRoster->saveAccessHolder($company, (int) $managerGrant['id']);
check($db->table('hr_access_grants')->where('id', $managerGrant['id'])->get()->getRow()->revoked_at === $revokedManager['revoked_at'],
    'A stale restore leaves the recorded revocation intact');
$request->setGlobal('post', $restoreFields);
check($employeeRoster->saveAccessHolder($other, (int) $managerGrant['id'])->getStatusCode() === 403,
    'Restore denies cross-organization requests');
$restoreResponse = $formFilter->after($request, $employeeRoster->saveAccessHolder($company, (int) $managerGrant['id']));
$restoredManager = $db->table('hr_access_grants')->where('id', $managerGrant['id'])->get()->getRowArray();
$employeeRoster->saveAccessHolder($company, (int) $managerGrant['id']);
$restoreEvents = $db->table('hr_admin_audit')->where($attendanceScope + ['action' => 'grant.restored', 'subject_id' => $managerGrant['id']])->get()->getResultArray();
check($restoredManager['revoked_at'] === null && $restoredManager['role'] === $revokedManager['role']
    && $restoredManager['branch_id'] === $revokedManager['branch_id']
    && json_decode($restoreResponse->getBody(), true)['location'] === site_url("organization/$company/employees/access-holders") . '?view=revoked&q=staff%40example.test'
    && count($restoreEvents) === 1 && json_decode($restoreEvents[0]['after_json'], true)['reason'] === $restoreFields['reason'],
    'Restore reuses the original role and scope, returns to Revoked via shared AJAX, and records the reason once');
$admin->revoke((int) $orgAdmin->id, 'hr_access_grants', (int) $managerGrant['id'], $attendanceScope);
$request->removeHeader('X-HRM-Form')->setMethod($previousMethod);
$request->setGlobal('post', []);

$holidayPage = new App\Modules\Leave\Controllers\HolidaysController();
$holidayPage->initController($request, service('response', null, false), service('logger'));
$holidayMonthQuery = ['year' => $holidayDay->format('Y'), 'month' => $holidayDay->format('n')];
$request->setGlobal('get', $holidayMonthQuery);
$holidayMarkup = $holidayPage->index($company)->getBody();
$request->setGlobal('get', $holidayMonthQuery + ['scope' => '0', 'q' => 'holiday']);
$filteredHolidays = $holidayPage->index($company)->getBody();
check(str_contains($filteredHolidays, 'Company holiday') && ! str_contains($filteredHolidays, 'Branch holiday')
    && str_contains($filteredHolidays, 'value="0" selected')
    && str_contains($holidayMarkup, 'data-editor-date="' . $holidayDay->format('Y-m-d') . '"')
    && str_contains($holidayMarkup, 'id="holiday-form" data-record-editor'),
    'The month calendar filters holiday scope and exposes a date-specific add action');
$calendarEvents = new App\Modules\Leave\Models\CalendarEventModel($db);
$calendarDay = $holidayDay->format('Y-m-d');
$event = $holidayMonthQuery + [
    'work_date' => $calendarDay, 'name' => 'Synthetic company meeting', 'branch' => '',
    'entry_type' => 'event', 'description' => 'Synthetic agenda', 'request_key' => bin2hex(random_bytes(16)),
];
$request->setGlobal('post', $event);
$request->setHeader('X-HRM-Form', '1');
$eventResponse = $formFilter->after($request, $holidayPage->save($company));
$request->removeHeader('X-HRM-Form');
$holidayPage->save($company);
$savedEvents = $calendarEvents->calendar($attendanceScope, $calendarDay, $calendarDay, null);
check(count($savedEvents) === 1 && $savedEvents[0]['description'] === $event['description']
    && json_decode($eventResponse->getBody(), true)['location'] === site_url("organization/$company/leave/holidays") . '?' . http_build_query($holidayMonthQuery)
    && (new App\Modules\Leave\Models\LeaveHolidayModel($db))->activeForArea($attendanceScope, 0, $calendarDay)['name'] === 'Company holiday',
    'Calendar events may share a holiday date, and AJAX replays do not duplicate or alter holidays');
$eventId = (int) $savedEvents[0]['id'];
$request->setGlobal('post', array_replace($event, [
    'name' => 'Synthetic private branch event', 'branch' => (string) $private, 'request_key' => bin2hex(random_bytes(16)),
]));
$holidayPage->save($company);
$request->setGlobal('get', $holidayMonthQuery);
$calendarWithEvents = $holidayPage->index($company)->getBody();
check(str_contains($calendarWithEvents, 'Synthetic company meeting') && str_contains($calendarWithEvents, 'Synthetic private branch event'),
    'Both company and branch events are visible to organization administrators');
auth()->logout();
auth('session')->login($manager);
$holidayPage->initController($request, service('response', null, false), service('logger'));
$branchCalendar = $holidayPage->index($company)->getBody();
check(str_contains($branchCalendar, 'Synthetic company meeting') && ! str_contains($branchCalendar, 'Synthetic private branch event')
    && $holidayPage->save($company)->getStatusCode() === 403,
    'Branch users see company and authorized events, and event writes require management permission');
auth()->logout();
auth('session')->login($orgAdmin);
$holidayPage->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('post', array_replace($event, ['action' => 'edit-event', 'event_id' => (string) $eventId, 'revision' => '1', 'name' => 'Updated calendar meeting']));
$holidayPage->save($company);
$request->setGlobal('post', array_replace($event, ['action' => 'archive-event', 'event_id' => (string) $eventId, 'revision' => '1', 'reason' => 'Synthetic cleanup']));
$holidayPage->save($company);
check($calendarEvents->findScoped($attendanceScope, $eventId)['archived_at'] === null,
    'A stale archive cannot overwrite a newer event revision');
$request->setGlobal('post', array_replace($request->getPost(), ['revision' => '2']));
$holidayPage->save($company);
check($calendarEvents->findScoped($attendanceScope, $eventId)['archived_at'] !== null,
    'Archiving removes the event from the active calendar and retains its history');

$request->setGlobal('get', ['q' => 'Allowed', 'status' => 'Active']);
$filteredBranches = $organization->section($company, 'branches')->getBody();
check(str_contains($filteredBranches, 'Edit Allowed') && ! str_contains($filteredBranches, 'Edit Private')
    && str_contains($filteredBranches, '>2 active</span>'),
    'Branch filters constrain the rows and their associated edit dialogs');
$request->setGlobal('get', ['event' => 'role.created']);
$auditMarkup = $organization->section($company, 'audit')->getBody();
check(str_contains($auditMarkup, 'value="role.created" selected')
    && str_contains($auditMarkup, 'role="rowheader">Role created')
    && ! str_contains($auditMarkup, 'role="rowheader">Invitation created')
    && str_contains($auditMarkup, 'data-responsive-rows')
    && str_contains($auditMarkup, 'class="audit-event-category"'),
    'Access history filters authorized events before pagination');

$auditController = new App\Modules\Organizations\Controllers\AccessAuditController();
$auditController->initController($request, service('response', null, false), service('logger'));
$localAuditDate = new DateTimeImmutable('2025-11-15T23:00:00Z');
$auditFixtureDate = $localAuditDate->setTimezone(new DateTimeZone($db->table('hr_companies')->where('id', $company)->get()->getRowArray()['timezone']))->format('Y-m-d');
$auditFixtureScope = $attendanceScope + ['branch_id' => $allowed];
$db->table('hr_admin_audit')->insert($auditFixtureScope + [
    'action' => 'grant.revoked', 'actor_id' => (int) $staff->id, 'subject_id' => 9876543,
    'occurred_at' => $localAuditDate->format('Y-m-d\TH:i:s\Z'), 'after_json' => '{"hidden":"synthetic-private-value"}',
]);
$request->setGlobal('get', [
    'event' => 'grant.revoked', 'actor' => '#' . $staff->id, 'branch' => (string) $allowed,
    'from' => $auditFixtureDate, 'to' => $auditFixtureDate,
]);
$filteredHistory = $auditController->index($company)->getBody();
check(str_contains($filteredHistory, 'Access grant #9876543')
    && str_contains($filteredHistory, 'New employee updated') && str_contains($filteredHistory, 'data-column="Scope"')
    && ! str_contains($filteredHistory, 'synthetic-private-value'),
    'Access history filters by actor, branch and organization-local dates and renders scoped names without audit payloads');
$request->setGlobal('get', ['from' => '2025-12-01', 'to' => '2025-11-01']);
check(str_contains($auditController->index($company)->getBody(), 'The end date must be on or after the start date.')
    && $auditController->index($other)->getStatusCode() === 403,
    'Invalid date ranges and unauthorized organizations fail closed');

$changeReasonFixtures = [
    ['employee.promoted', $allowed, 'Visible <synthetic reason> for R&D'],
    ['employee.promoted', $private, 'Other branch synthetic reason'],
    ['employee.promoted', null, 'Organization-wide synthetic reason'],
    ['confidential_case.reviewed', $allowed, 'Case-only synthetic reason'],
];
foreach ($changeReasonFixtures as [$event, $branch, $reason]) {
    $admin->record((int) $staff->id, $event, 9876544, $attendanceScope + ['branch_id' => $branch], null,
        ['reason' => $reason, 'hidden' => 'Synthetic raw payload']);
}
$request->setGlobal('get', ['view' => 'changes', 'event' => 'employee', 'actor' => (string) $staff->id]);
$changeHistory = $auditController->index($company)->getBody();
check(str_contains($changeHistory, 'Visible &lt;synthetic reason&gt; for R&amp;D')
    && ! str_contains($changeHistory, 'Visible <synthetic reason>')
    && str_contains($changeHistory, 'Other branch synthetic reason')
    && str_contains($changeHistory, 'Organization-wide synthetic reason')
    && ! str_contains($changeHistory, 'Synthetic raw payload'),
    'Organization Change reasons displays escaped saved reasons with the area and actor filters applied');
auth()->logout();
auth('session')->login($users->findById($locationActorId));
$auditController->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('get', ['actor' => (string) $staff->id]);
$branchHistory = $auditController->index($company)->getBody();
check(str_contains($branchHistory, 'Visible &lt;synthetic reason&gt; for R&amp;D')
    && ! str_contains($branchHistory, 'Visible <synthetic reason>')
    && ! str_contains($branchHistory, 'Other branch synthetic reason')
    && ! str_contains($branchHistory, 'Organization-wide synthetic reason')
    && ! str_contains($branchHistory, 'Case-only synthetic reason'),
    'A mixed branch HR and manager grant shows reasons only for the HR branch and keeps cases private');
$request->setGlobal('get', ['view' => 'changes', 'branch' => (string) $private]);
check(str_contains($auditController->index($company)->getBody(), 'Choose a branch in this organization.'),
    'Forged branch filters cannot disclose reasons');
auth()->logout();
auth('session')->login($orgAdmin);

$request->setGlobal('get', []);
$locationSetup->initController($request, service('response', null, false), service('logger'));
$branchLocationsMarkup = $locationSetup->index($company)->getBody();
$employeeLocationsMarkup = $personalPage->index($company)->getBody();
foreach ([$branchMarkup, $rolesMarkup, $invitationsMarkup, $usersGrantsMarkup, $holidayMarkup,
    $auditMarkup, $branchLocationsMarkup, $employeeLocationsMarkup] as $configurationMarkup) {
    check(str_contains($configurationMarkup, 'data-record-table') && str_contains($configurationMarkup, 'data-record-cards')
        && str_contains($configurationMarkup, 'data-org-view="list"') && str_contains($configurationMarkup, 'data-org-view="cards"')
        && str_contains($configurationMarkup, '<details class="filter-panel">'),
        'Configuration screens render shared List, Cards, and collapsed Filters controls');
}
echo "Passed configuration directories, access tabs, holiday scope, location lists, and audit filters.\n";

$courses = new App\Modules\Training\Controllers\TrainingCoursesController();
$trainingPage = new App\Modules\Training\Controllers\TrainingAssignmentsController();
$evidenceDownload = new App\Modules\Training\Controllers\TrainingEvidenceController();
$myTraining = new App\Modules\Training\Controllers\MyTrainingController();
foreach ([$courses, $trainingPage, $evidenceDownload, $myTraining] as $controller) {
    $controller->initController($request, service('response', null, false), service('logger'));
}
$trainingPath = "organization/$company/training";
$employeeTrainingPath = "organization/$company/employees/$staffId/training";
$trainingEmployee = (new App\Modules\Employees\Models\EmployeeModel($db))->activeForAccount((int) $staff->id);
$trainingToday = new DateTimeImmutable('today', new DateTimeZone($trainingEmployee['timezone']));
$dueDate = $trainingToday->modify('+7 days')->format('Y-m-d');
$courseInput = [
    'action' => 'create', 'code' => 'qa-training', 'name' => 'Synthetic clinic safety', 'validity_months' => '6',
    'description' => 'Synthetic course instructions', 'reason' => 'Synthetic course configuration',
];
$request->setGlobal('post', $courseInput);
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
$courseReply = $formFilter->after($request, $courses->save($company));
$request->removeHeader('X-HRM-Form');
$courseModel = new App\Modules\Training\Models\TrainingCourseModel($db);
$course = $courseModel->byCode($attendanceScope, 'QA-TRAINING');
check($course !== null && json_decode($courseReply->getBody(), true)['location'] === site_url("$trainingPath/courses"),
    'Course creation uses the shared AJAX response');
$courseId = (int) $course['id'];
$courseMarkup = $courses->index($company)->getBody();
check(str_contains($courseMarkup, 'id="training-new-course" data-record-editor')
    && str_contains($courseMarkup, 'data-record-table') && str_contains($courseMarkup, 'data-record-cards'),
    'Course catalog uses the shared centered editor and List/Cards');

$assignmentKey = bin2hex(random_bytes(16));
$request->setGlobal('post', ['employee_id' => (string) $staffId, 'course_id' => (string) $courseId,
    'due_on' => $dueDate, 'request_key' => $assignmentKey, 'reason' => 'Synthetic annual training',
    'return_q' => 'NR-0018', 'return_branch' => (string) $trainingEmployee['branch_id'], 'return_course' => (string) $courseId]);
$request->setHeader('X-HRM-Form', '1');
$assignmentReply = $formFilter->after($request, $trainingPage->assign($company));
$request->removeHeader('X-HRM-Form');
$trainingPage->assign($company);
$assignments = new App\Modules\Training\Models\TrainingAssignmentModel($db);
$assignment = $assignments->byRequest($trainingEmployee, $assignmentKey);
check($assignment !== null && (int) $assignment['validity_months'] === 6 && count($assignments->forEmployee($trainingEmployee)) === 1
    && json_decode($assignmentReply->getBody(), true)['location'] === site_url($trainingPath)
        . '?q=NR-0018&branch=' . $trainingEmployee['branch_id'] . "&course=$courseId",
    'Training assignment snapshots course terms, returns to its filters and cannot be duplicated by a retry');
$trainingId = (int) $assignment['id'];
$training = new App\Modules\Training\Services\TrainingAssignments($db);
try {
    $training->assign($attendanceScope, $staffId, $courseId, $adminActor, $dueDate, bin2hex(random_bytes(16)), 'Synthetic duplicate');
    throw new RuntimeException('Another open assignment was created for the same course.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'open assignment'), 'Training allows only one open assignment for a course and employee');
}

$request->setGlobal('post', ['action' => 'update', 'revision' => '1', 'status' => 'in_progress',
    'due_on' => $trainingToday->modify('+12 days')->format('Y-m-d'), 'reason' => 'Synthetic reschedule',
    'return_to' => 'assignments', 'return_q' => 'NR-0018', 'return_course' => (string) $courseId]);
$request->setHeader('X-HRM-Form', '1');
$progressReply = $formFilter->after($request, $trainingPage->change($company, $staffId, $trainingId));
$request->removeHeader('X-HRM-Form');
$inProgress = $assignments->requireForEmployee($trainingEmployee, $trainingId);
check($inProgress['status'] === 'in_progress' && $inProgress['due_on'] !== $dueDate && $inProgress['initial_due_on'] === $dueDate
    && json_decode($progressReply->getBody(), true)['location'] === site_url($trainingPath) . "?q=NR-0018&course=$courseId",
    'Progress updates return to the filtered training queue through AJAX and preserve the original due date');
$request->setGlobal('get', ['q' => 'NR-0018', 'course' => (string) $courseId, 'branch' => (string) $trainingEmployee['branch_id']]);
$matrixMarkup = $trainingPage->index($company)->getBody();
$request->setGlobal('get', []);
$trainingMarkup = $trainingPage->index($company, $staffId)->getBody();
check(str_contains($matrixMarkup, esc(site_url($employeeTrainingPath), 'attr')) && str_contains($matrixMarkup, 'In progress')
    && str_contains($matrixMarkup, '3 active') && str_contains($matrixMarkup, 'Expiring certificates')
    && str_contains($matrixMarkup, 'data-responsive-rows') && str_contains($matrixMarkup, 'training-assignment-card')
    && substr_count($matrixMarkup, 'Update progress') === 2 && substr_count($matrixMarkup, 'Record completion') === 2
    && str_contains($matrixMarkup, 'id="training-manage-' . $trainingId . '" data-record-editor')
    && str_contains($matrixMarkup, 'name="return_to" value="assignments"')
    && str_contains($trainingMarkup, 'id="training-complete-' . $trainingId . '" data-record-editor')
    && str_contains($trainingMarkup, 'Synthetic annual training') && str_contains($trainingMarkup, 'Synthetic reschedule')
    && str_contains($trainingMarkup, 'enctype="multipart/form-data"') && ! str_contains($trainingMarkup, 'data-native-submit'),
    'The matrix links to employee history and the evidence upload uses a shared AJAX editor');

$request->setGlobal('post', ['action' => 'edit', 'course_id' => (string) $courseId, 'revision' => '1', 'validity_months' => '12'] + $courseInput);
$courses->save($company);
$completion = [
    'completed_on' => $trainingToday->format('Y-m-d'), 'certificate_expires_on' => '',
    'evidence_note' => 'Synthetic private evidence note', 'reason' => 'Synthetic verified completion',
];
try {
    $training->change($attendanceScope, $staffId, $trainingId, $adminActor, 2, 'complete', $completion, null);
    throw new RuntimeException('An expiring certificate was accepted without PDF evidence.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'requires a PDF'), 'Certificates require private PDF evidence');
}
try {
    $training->change($attendanceScope, $staffId, $trainingId, (int) $staff->id, 2, 'complete', $completion, $legacyPdf);
    throw new RuntimeException('The employee recorded their own completion.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'another training administrator'), 'Training refuses self-approval');
}
$training->change($attendanceScope, $staffId, $trainingId, $adminActor, 2, 'complete', $completion, $legacyPdf);
$completed = $assignments->requireForEmployee($trainingEmployee, $trainingId);
$protected = $assignments->evidence($trainingEmployee, $trainingId);
check($completed['status'] === 'completed' && (int) $completed['validity_months'] === 6
    && $completed['certificate_expires_on'] !== null && $completed['certificate_expires_on'] > $completion['completed_on']
    && $protected !== null && $protected !== base64_encode($legacyPdf)
    && (new App\Libraries\PrivatePdf())->contents($protected) === $legacyPdf
    && $db->table('hr_admin_audit')->like('after_json', $completion['evidence_note'])->countAllResults() === 0,
    'Completed certificates preserve the assigned validity and private evidence stays encrypted and out of audit logs');

$training->assign($attendanceScope, $staffId, $courseId, $adminActor, $dueDate, bin2hex(random_bytes(16)), 'Synthetic renewal');
$newAttempt = $assignments->forEmployee($trainingEmployee)[0];
check((int) $newAttempt['id'] !== $trainingId && (int) $newAttempt['validity_months'] === 12
    && count($assignments->forEmployee($trainingEmployee)) === 2, 'Renewal preserves completed training and snapshots the current course validity');
$training->change($attendanceScope, $staffId, (int) $newAttempt['id'], $adminActor, 1, 'cancel', ['reason' => 'Synthetic renewal withdrawn'], null);
$expired = array_replace($completed, ['certificate_expires_on' => $trainingToday->modify('-1 day')->format('Y-m-d')]);
$expiryView = (new App\Modules\Training\Services\TrainingPresenter())->assignments(
    [$expired, $completed], $employeeTrainingPath, ['q' => '', 'status' => 'Expired'], 1, $trainingEmployee, true,
);
check(count($expiryView['collection']['rows']) === 1 && $expiryView['collection']['rows'][0]['cells'][3]['statusLabel'] === 'Expired'
    && $expiryView['trainingSummary'][2]['count'] === 1,
    'Expired certificates can be isolated in the training queue');
$completedTrainingPage = $trainingPage->index($company, $staffId)->getBody();
check(str_contains($completedTrainingPage, 'Employee section navigation') && str_contains($completedTrainingPage, 'record-name-subtitle')
    && str_contains($completedTrainingPage, 'Evidence PDF') && str_contains($completedTrainingPage, 'data-record-cards')
    && str_contains($completedTrainingPage, 'Synthetic verified completion'),
    'Employee training shows deadline shortcuts, course codes and scoped evidence in both layouts');
$request->setGlobal('get', ['status' => 'Completed', 'course' => (string) $courseId]);
$completedTrainingQueue = $trainingPage->index($company)->getBody();
check(str_contains($completedTrainingQueue, display_date($completed['certificate_expires_on']))
    && str_contains($completedTrainingQueue, 'data-status-tone="success"')
    && ! str_contains($completedTrainingQueue, 'Update progress'),
    'The organization queue formats certificate expiry and highlights completed records');
$request->setGlobal('get', []);

check($trainingPage->index($other, $staffId)->getStatusCode() === 403
    && $evidenceDownload->employee($company, $bulkUsers[1], $trainingId)->getStatusCode() === 404,
    'Training pages and evidence fail closed across organizations and employee records');
$request->setGlobal('post', ['action' => 'create', 'code' => 'QA-QUEUE-COMPLETION', 'name' => 'Synthetic queue completion',
    'description' => '', 'validity_months' => '0', 'reason' => 'Verify completion from the queue']);
$courses->save($company);
$queueCourse = (int) $courseModel->byCode($attendanceScope, 'QA-QUEUE-COMPLETION')['id'];
$queueKey = bin2hex(random_bytes(16));
$training->assign($attendanceScope, $staffId, $queueCourse, $adminActor, $dueDate, $queueKey, 'Synthetic queue assignment');
$queueId = (int) $assignments->byRequest($trainingEmployee, $queueKey)['id'];
$request->setGlobal('post', [
    'action' => 'complete', 'revision' => '1', 'completed_on' => $trainingToday->format('Y-m-d'),
    'evidence_note' => 'Synthetic note for a course without certificate expiry', 'reason' => 'Verify organization queue completion',
    'return_to' => 'assignments', 'return_course' => (string) $queueCourse,
]);
$request->setHeader('X-HRM-Form', '1');
$queueCompletion = $formFilter->after($request, $trainingPage->change($company, $staffId, $queueId));
$request->removeHeader('X-HRM-Form');
check($assignments->requireForEmployee($trainingEmployee, $queueId)['status'] === 'completed'
    && json_decode($queueCompletion->getBody(), true)['location'] === site_url($trainingPath) . "?course=$queueCourse",
    'Completion from the organization queue uses the same save workflow and restores the course filter');
auth()->logout();
auth('session')->login($delegate);
$trainingPage->initController($request, service('response', null, false), service('logger'));
check($trainingPage->index($company)->getStatusCode() === 403 && $trainingPage->change($company, $staffId, $queueId)->getStatusCode() === 403,
    'Employee administration alone cannot view or change the training queue');
auth()->logout();
auth('session')->login($staff);
$evidenceDownload->initController($request, service('response', null, false), service('logger'));
$myTrainingMarkup = $myTraining->index()->getBody();
$selfDownload = $evidenceDownload->mine($trainingId);
check(str_contains($myTrainingMarkup, 'Synthetic clinic safety') && str_contains($myTrainingMarkup, 'Download evidence PDF')
    && $selfDownload instanceof CodeIgniter\HTTP\DownloadResponse
    && str_contains($selfDownload->getHeaderLine('Cache-Control'), 'no-store')
    && $selfDownload->getContentLength() === strlen($legacyPdf)
    && ! str_contains($myTrainingMarkup, 'Record training completion'), 'Employees may view and download only their own training records');
auth()->logout();
auth('session')->login($orgAdmin);
echo "Passed training catalog, assignments, progress, certificates, renewal, scoped evidence and employee history.\n";

$request->setGlobal('get', []);
$request->setGlobal('post', ['name' => 'Synthetic confidential reviewer', 'permissions' => ['case_review']]);
$organization->initController($request, service('response', null, false), service('logger'));
$organization->save($company, 'roles');
$caseRole = $db->table('hr_org_catalog')->where($attendanceScope + ['kind' => 'role', 'name' => 'Synthetic confidential reviewer'])->get()->getRowArray();
check($caseRole !== null, 'Organization Admin can grant case review independently of employee directory access');
$rolesPage = new App\Modules\Organizations\Controllers\RolesController();
$rolesPage->initController($request, service('response', null, false), service('logger'));
$roleMarkup = html_entity_decode($rolesPage->index($company)->getBody());
check(str_contains($roleMarkup, 'Platform Super Admin') && str_contains($roleMarkup, 'Organization Admin')
    && str_contains($roleMarkup, 'Branch manager') && str_contains($roleMarkup, 'Own employee record')
    && str_contains($roleMarkup, 'Organization or assigned branch') && str_contains($roleMarkup, '>Built-in</span>')
    && str_contains($roleMarkup, 'Synthetic confidential reviewer') && str_contains($roleMarkup, '>Custom</span>')
    && str_contains($roleMarkup, 'class="role-type-badge"')
    && str_contains($roleMarkup, 'class="record-cell-groups"')
    && str_contains($roleMarkup, '<dt>Confidential cases</dt>')
    && str_contains($roleMarkup, '>Review confidential cases</span>')
    && str_contains($roleMarkup, 'data-role-permission-search')
    && str_contains($roleMarkup, '<details class="role-permission-group" open>')
    && str_contains($roleMarkup, 'name="permissions[]" value="case_review" checked')
    && str_contains($roleMarkup, 'data-role-selection-total>1 selected')
    && str_contains($roleMarkup, 'id="catalog-' . $caseRole['id'] . '" data-record-editor'),
    'Roles lists the platform and organization built-in roles alongside editable organization custom roles');
$sampleRole = [
    'id' => 1, 'name' => 'Synthetic permission summary', 'kind' => 'role',
    'permissions' => json_encode(['employee_view', 'branches_view', 'expense_claims_receipt'], JSON_THROW_ON_ERROR),
];
[$summaryPanel] = (new App\Modules\Organizations\Services\RoleDirectoryPresenter())->prepare([$sampleRole], 'Download receipts');
$summaryRow = $summaryPanel['directoryRows'][0]['cells'][1];
$summaryMarkup = view($summaryPanel['cellViews'][1], ['recordCell' => $summaryRow], ['saveData' => false]);
check(count($summaryPanel['directoryRows']) === 1 && count($summaryRow['visible']) === 2
    && str_contains($summaryMarkup, '<details class="role-access-more" open>')
    && str_contains($summaryMarkup, '1 more module') && str_contains($summaryMarkup, 'Download receipts'),
    'Searching a permission beyond the preview expands its module in the role summary');
$request->setGlobal('get', ['q' => 'assigned branch']);
$filteredRoleMarkup = $rolesPage->index($company)->getBody();
check(str_contains($filteredRoleMarkup, 'Branch manager') && str_contains($filteredRoleMarkup, 'Organization or assigned branch')
    && ! str_contains($filteredRoleMarkup, 'Synthetic confidential reviewer')
    && ! str_contains($filteredRoleMarkup, 'id="catalog-' . $caseRole['id'] . '"')
    && $rolesPage->index($other)->getStatusCode() === 403,
    'Roles can be filtered by scope and remain confined to the authorized organization');
$request->setGlobal('get', []);
$reporterId = (int) $staff->id;
$switchCaseActor = static function ($account): void {
    auth()->logout();
    auth('session')->login($account);
};
$myCases = new App\Modules\Cases\Controllers\MyCasesController();
$routingController = new App\Modules\Cases\Controllers\CaseRoutingController();
$reviewCases = new App\Modules\Cases\Controllers\CaseReviewController();
$caseEvidence = new App\Modules\Cases\Controllers\CaseEvidenceController();
$initCaseController = static function ($controller) use ($request): void {
    $controller->initController($request, service('response', null, false), service('logger'));
};
$confidentialCases = new App\Modules\Cases\Models\ConfidentialCaseModel($db);
$caseWorkflow = new App\Modules\Cases\Services\CaseWorkflow($db);
$caseFiles = new App\Modules\Cases\Models\CaseEvidenceModel($db);
$caseEvents = new App\Modules\Cases\Models\CaseEventModel($db);
$switchCaseActor($staff);
$initCaseController($myCases);
$caseListMarkup = $myCases->index()->getBody();
check(preg_match('/name="request_key" value="([a-f0-9]{32})"/', $caseListMarkup, $caseForm) === 1
    && str_contains($caseListMarkup, 'id="case-submit" data-record-editor'), 'Employee submissions use the shared centered form');
$caseInput = [
    'request_key' => $caseForm[1], 'category' => 'conditions', 'subject' => 'Synthetic private concern',
    'description' => 'Synthetic confidential description',
];
$request->setGlobal('post', $caseInput);
$request->setHeader('X-HRM-Form', '1');
$caseReply = $formFilter->after($request, $myCases->submit());
$request->removeHeader('X-HRM-Form');
$myCases->submit();
$createdCase = $confidentialCases->previousSubmission($trainingEmployee, $caseForm[1]);
$sharedCaseId = (int) $createdCase['id'];
$sharedCase = $confidentialCases->metadata($attendanceScope, $sharedCaseId);
check(json_decode($caseReply->getBody(), true)['location'] === site_url("my-cases/$sharedCaseId")
    && $sharedCase['status'] === 'submitted' && $sharedCase['review_mode'] === 'shared' && $sharedCase['assignee_id'] === null
    && count($caseEvents->history($sharedCase, 'review')) === 1
    && ! str_contains($createdCase['payload'], $caseInput['description']), 'AJAX submission is idempotent and encrypts the case text');

check(! $confidentialCases->hasInboxCases($attendanceScope, 'routing', (int) $orgAdmin->id),
    'Shared submissions alone do not enable legacy routing');

// An existing submission predates shared review and keeps the database default on upgrade.
$legacyCaseKey = bin2hex(random_bytes(16));
$caseId = (int) $confidentialCases->insert($attendanceScope + [
    'employee_id' => $sharedCase['employee_id'], 'branch_id' => $sharedCase['branch_id'],
    'payload' => $createdCase['payload'], 'request_key' => $legacyCaseKey,
    'submitted_at' => $sharedCase['submitted_at'], 'updated_at' => $sharedCase['updated_at'],
]);
$case = $confidentialCases->metadata($attendanceScope, $caseId);
check($case['review_mode'] === 'assigned', 'Pre-existing confidential cases remain assignment-only');
check($caseWorkflow->submit($reporterId, $legacyCaseKey, $caseInput['category'], $caseInput['subject'], $caseInput['description']) === $caseId
    && $confidentialCases->metadata($attendanceScope, $caseId)['review_mode'] === 'assigned', 'Replaying an older case does not move it to the shared queue');
$caseEvents->append($case, [
    'actor_id' => $reporterId, 'kind' => 'submitted', 'occurred_at' => $case['submitted_at'], 'next_status' => 'submitted', 'shared' => 1,
]);

$switchCaseActor($orgAdmin);
$initCaseController($routingController);
$otherAdminGrants = $db->table('hr_access_grants')->select('id')->where($attendanceScope + [
    'revoked_at' => null, 'user_id !=' => $adminActor,
])->whereIn('role', ['org_admin', 'hr'])->get()->getResultArray();
$otherAdminGrantIds = array_column($otherAdminGrants, 'id');
if ($otherAdminGrantIds !== []) {
    $db->table('hr_access_grants')->whereIn('id', $otherAdminGrantIds)->update(['revoked_at' => App\Modules\Organizations\Services\Administration::now()]);
}
try {
    $noReviewerMarkup = $routingController->index($company, $caseId)->getBody();
} finally {
    if ($otherAdminGrantIds !== []) {
        $db->table('hr_access_grants')->whereIn('id', $otherAdminGrantIds)->update(['revoked_at' => null]);
    }
}
check(str_contains($noReviewerMarkup, 'Your account is the only active reviewer')
    && ! str_contains($noReviewerMarkup, 'id="case-route"'),
    'Routing explains why the only reviewer cannot assign a case to their own account');
$reviewBranch = (int) $case['branch_id'];
$otherReviewBranch = $reviewBranch === $allowed ? $private : $allowed;
$branchReviewerEmail = 'case-review-one@example.test';
$code = $admin->invite($adminActor, $company, $reviewBranch, 'hr', $branchReviewerEmail);
$admin->accept($code, null, bin2hex(random_bytes(16)));
$firstReviewer = $users->findByCredentials(['email' => $branchReviewerEmail]);
$otherBranchCode = $admin->invite($adminActor, $company, $otherReviewBranch, 'hr', $branchReviewerEmail);
$code = $admin->invite($adminActor, $company, null, 'custom_' . $caseRole['id'], 'case-review-two@example.test');
$admin->accept($code, null, bin2hex(random_bytes(16)));
$secondReviewer = $users->findByCredentials(['email' => 'case-review-two@example.test']);
$firstReviewerId = (int) $firstReviewer->id;
$secondReviewerId = (int) $secondReviewer->id;
$reviewerGrant = $db->table('hr_access_grants')->where($attendanceScope + [
    'user_id' => $firstReviewerId, 'branch_id' => $reviewBranch, 'role' => 'hr',
])->get()->getRowArray();
check(str_contains($routingController->index($company, $caseId)->getBody(), $branchReviewerEmail),
    'Branch HR is an eligible case reviewer by default');
$switchCaseActor($firstReviewer);
$initCaseController($reviewCases);
check($reviewCases->detail($company, $sharedCaseId)->getStatusCode() === 200
    && str_contains(html_entity_decode($reviewCases->index($company)->getBody()), 'Open Case #' . $sharedCaseId),
    'Branch HR sees in-scope shared cases without another grant');
$switchCaseActor($orgAdmin);
$admin->accept($otherBranchCode, $firstReviewer, '');
$grantController = new App\Modules\Organizations\Controllers\UsersController();
$initCaseController($grantController);
$request->setGlobal('get', ['view' => 'grants', 'q' => $branchReviewerEmail]);
check(str_contains($grantController->index($company)->getBody(), 'Included with HR'), 'Existing branch HR grants display default case review');
$request->setGlobal('get', []);
$reviewGrantPost = ['id' => (string) $reviewerGrant['id'], 'action' => 'enable_case_review', 'reason' => 'Branch review coverage', 'return_view' => 'grants'];
$request->setGlobal('post', $reviewGrantPost);
$request->setHeader('X-HRM-Form', '1');
$grantReply = $formFilter->after($request, $grantController->save($company));
$request->removeHeader('X-HRM-Form');
check(! $db->table('hr_admin_audit')->where($attendanceScope + [
    'action' => 'grant.case_review_enabled', 'subject_id' => $reviewerGrant['id'], 'branch_id' => $reviewBranch,
])->countAllResults(), 'The retired per-grant reviewer action leaves no new permission change');
$initCaseController($reviewCases);
check($reviewCases->detail($company, $sharedCaseId)->getStatusCode() === 404
    && $routingController->index($company, $sharedCaseId)->getStatusCode() === 404,
    'Organization administration and legacy intake do not grant access to shared cases');
$request->setGlobal('post', ['reviewer_id' => (string) $firstReviewerId, 'revision' => '1', 'note' => 'Attempt to route shared case']);
check($routingController->save($company, $sharedCaseId)->getStatusCode() === 404,
    'Direct routing submissions cannot assign a shared case');
$caseWorkflow->attach($attendanceScope, $sharedCaseId, $reporterId, 'employee', 1, $legacyPdf);
$sharedEvidenceId = (int) $caseFiles->metadata($sharedCase)[0]['id'];
$switchCaseActor($firstReviewer);
$initCaseController($reviewCases);
$sharedQueue = html_entity_decode($reviewCases->index($company)->getBody());
check(str_contains($sharedQueue, 'aria-current="page">Shared queue</a>')
    && ! str_contains($sharedQueue, '>Assigned to me</a>') && ! str_contains($sharedQueue, '>Case assignment</a>'),
    'Branch reviewers default to shared cases without empty legacy tabs');
$request->setGlobal('get', ['view' => 'assigned']);
check(str_contains($reviewCases->index($company)->getBody(), 'Shared confidential cases'),
    'Old assigned bookmarks fall back to the shared queue when empty');
$request->setGlobal('get', []);
check(str_contains($sharedQueue, 'Shared confidential cases') && str_contains($sharedQueue, 'Open Case #' . $sharedCaseId)
    && ! str_contains($sharedQueue, 'Open Case #' . $caseId) && ! str_contains($sharedQueue, $caseInput['description']),
    'Enabled branch HR sees shared case metadata without inheriting unassigned older cases');
$sharedDetail = $reviewCases->detail($company, $sharedCaseId)->getBody();
check(str_contains($sharedDetail, 'Request information') && str_contains($sharedDetail, 'Record resolution')
    && str_contains($sharedDetail, $caseInput['description']) && ! str_contains($sharedDetail, 'Assign reviewer'),
    'Reviewers can act on a submitted shared case without assignment');
$reporterNumberModel = new App\Modules\Employees\Models\EmployeeNumberModel($db);
$reporterNumberOwner = $attendanceScope + ['employee_id' => $sharedCase['employee_id']];
$reporterNumber = $reporterNumberModel->assignedTo($reporterNumberOwner)['number'] ?? null;
if ($reporterNumber === null) {
    $reporterNumber = 'NR-CASE-0004';
    $reporterNumberModel->insert($reporterNumberOwner + ['number' => $reporterNumber]);
    $sharedDetail = $reviewCases->detail($company, $sharedCaseId)->getBody();
}
$sharedDetailUi = html_entity_decode($sharedDetail, ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($sharedDetailUi, 'Employee no. ' . $reporterNumber) && ! str_contains($sharedQueue, 'Employee no.'),
    'The authorized case detail shows the scoped reporter number and the shared queue omits it');
$sharedHeading = explode('<div class="workspace-content">', $sharedDetailUi, 2)[0];
check(str_contains($sharedHeading, 'href="#case-resolve" data-editor-trigger')
    && str_contains($sharedHeading, 'data-action-popup-label>More actions</span>')
    && str_contains($sharedHeading, 'href="#case-request_info" data-editor-trigger')
    && str_contains($sharedHeading, 'href="#case-evidence" data-editor-trigger')
    && substr_count($sharedDetailUi, 'href="#case-evidence"') === 1
    && str_contains($sharedDetailUi, 'case-review-timeline'),
    'The reviewer case heading keeps resolution visible and groups secondary actions in one popup');
$request->setGlobal('post', ['revision' => '2', 'action' => 'request_info', 'note' => 'Shared case follow-up']);
$request->setHeader('X-HRM-Form', '1');
$sharedReply = $formFilter->after($request, $reviewCases->save($company, $sharedCaseId));
$request->removeHeader('X-HRM-Form');
check(json_decode($sharedReply->getBody(), true)['location'] === site_url("organization/$company/cases/$sharedCaseId")
    && $confidentialCases->metadata($attendanceScope, $sharedCaseId)['status'] === 'awaiting_employee',
    'A shared case can move directly from Submitted to Awaiting employee through AJAX');
$caseWorkflow->transition($attendanceScope, $sharedCaseId, $reporterId, 'employee', 3, 'respond', 'Shared case employee response');
$switchCaseActor($secondReviewer);
$initCaseController($reviewCases);
$initCaseController($caseEvidence);
check($reviewCases->detail($company, $sharedCaseId)->getStatusCode() === 200
    && $reviewCases->detail($other, $sharedCaseId)->getStatusCode() === 403
    && $caseEvidence->downloadForReview($company, $sharedCaseId, $sharedEvidenceId) instanceof CodeIgniter\HTTP\DownloadResponse,
    'An explicit custom reviewer can open shared content and evidence within their organization');
try {
    $caseWorkflow->transition($attendanceScope, $sharedCaseId, $secondReviewerId, 'review', 2, 'resolve', 'Stale shared resolution');
    throw new RuntimeException('A stale shared case review was saved.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'has changed'), 'Shared reviewers cannot overwrite a newer revision');
}
$caseWorkflow->transition($attendanceScope, $sharedCaseId, $secondReviewerId, 'review', 4, 'resolve', 'Shared case resolution');
$caseWorkflow->transition($attendanceScope, $sharedCaseId, $secondReviewerId, 'review', 5, 'close', 'Shared case closure');
$finishedShared = $confidentialCases->metadata($attendanceScope, $sharedCaseId);
$sharedHistory = $caseEvents->history($finishedShared, 'review');
check($finishedShared['assignee_id'] === null && $finishedShared['status'] === 'closed'
    && ! in_array('routed', array_column($sharedHistory, 'kind'), true)
    && in_array('evidence_downloaded', array_column($sharedHistory, 'kind'), true)
    && (int) end($sharedHistory)['actor_id'] === $secondReviewerId,
    'Shared case actions and evidence access are audited without creating a manual assignment');
$switchCaseActor($orgAdmin);
$routingMarkup = $routingController->index($company, $caseId)->getBody();
check(str_contains($routingMarkup, 'Assign reviewer') && str_contains($routingMarkup, 'case-review-one@example.test')
    && ! str_contains($routingMarkup, $caseInput['subject']) && ! str_contains($routingMarkup, $caseInput['description']),
    'Intake staff see eligible reviewers and routing metadata without seeing the submission');
$initCaseController($reviewCases);
$request->setGlobal('get', ['view' => 'routing']);
$routingQueueMarkup = $reviewCases->index($company)->getBody();
check(str_contains($routingQueueMarkup, '>Case assignment</a>') && ! str_contains($routingQueueMarkup, '>Assigned to me</a>'),
    'An older routable case enables routing without enabling personal assignments');
check(str_contains(html_entity_decode($routingQueueMarkup), 'Assignment details for Case #' . $caseId)
    && ! str_contains($routingQueueMarkup, $caseInput['subject']), 'Routing queue lists only case references and routing metadata');
$request->setGlobal('get', ['view' => 'routing', 'q' => 'Case #' . $caseId, 'status' => 'Submitted']);
$routingFiltered = html_entity_decode($reviewCases->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($routingFiltered, 'aria-label="Cases by status"')
    && str_contains($routingFiltered, 'view=routing&q=Case+%23' . $caseId . '&status=Submitted" aria-current="true"')
    && str_contains($routingFiltered, 'data-org-record-list="cases-routing" data-responsive-rows')
    && ! str_contains($routingFiltered, $caseInput['description']),
    'Case status links preserve routing scope and search while the responsive inbox shows metadata only');
$request->setGlobal('get', []);
check($reviewCases->detail($company, $caseId)->getStatusCode() === 404
    && $reviewCases->detail($other, $caseId)->getStatusCode() === 403, 'Org Admin alone cannot bypass case-level confidentiality');
try {
    $caseWorkflow->route($attendanceScope, $caseId, $adminActor, 1, $adminActor, 'Synthetic self-assignment');
    throw new RuntimeException('Intake assigned a case to itself.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'different authorized reviewer'), 'Intake cannot use self-assignment to open case content');
}
$routeNote = 'Synthetic internal routing note';
$request->setGlobal('post', ['reviewer_id' => (string) $firstReviewerId, 'revision' => '1', 'note' => $routeNote]);
$request->setHeader('X-HRM-Form', '1');
$routeReply = $formFilter->after($request, $routingController->save($company, $caseId));
$request->removeHeader('X-HRM-Form');
check(json_decode($routeReply->getBody(), true)['location'] === site_url("organization/$company/cases/$caseId/routing")
    && $confidentialCases->metadata($attendanceScope, $caseId)['status'] === 'in_review', 'Routing through AJAX assigns the reviewer and starts review');
$caseWorkflow->attach($attendanceScope, $caseId, $reporterId, 'employee', 2, $legacyPdf);
$attachment = $caseFiles->metadata($case)[0];
$evidenceId = (int) $attachment['id'];
check($caseFiles->contents($case, $evidenceId) !== base64_encode($legacyPdf)
    && (new App\Libraries\PrivatePdf())->contents($caseFiles->contents($case, $evidenceId)) === $legacyPdf, 'Evidence is encrypted in private storage');

$switchCaseActor($secondReviewer);
$initCaseController($reviewCases);
$initCaseController($caseEvidence);
check($reviewCases->detail($company, $caseId)->getStatusCode() === 404
    && $caseEvidence->downloadForReview($company, $caseId, $evidenceId)->getStatusCode() === 404, 'A qualified but unassigned reviewer cannot read the case or evidence');
$switchCaseActor($firstReviewer);
$initCaseController($reviewCases);
$initCaseController($routingController);
check($routingController->index($company, $caseId)->getStatusCode() === 403
    && $grantController->save($company)->getStatusCode() === 403,
    'Branch HR case reviewers cannot route cases or manage their review grants');
$db->table('hr_access_grants')->where($attendanceScope + ['id' => $reviewerGrant['id']])->update(['revoked_at' => App\Modules\Organizations\Services\Administration::now()]);
$initCaseController($caseEvidence);
check(! str_contains(html_entity_decode($reviewCases->index($company)->getBody()), 'Open Case #' . $caseId)
    && $reviewCases->detail($company, $caseId)->getStatusCode() === 404
    && $caseEvidence->downloadForReview($company, $caseId, $evidenceId)->getStatusCode() === 404,
    'Revoking the HR grant for the case branch removes assigned case metadata and denies direct content and evidence access');
check($reviewCases->detail($company, $sharedCaseId)->getStatusCode() === 404
    && $caseEvidence->downloadForReview($company, $sharedCaseId, $sharedEvidenceId)->getStatusCode() === 404,
    'Revoking branch review also denies direct shared case and evidence access');
$db->table('hr_access_grants')->where($attendanceScope + ['id' => $reviewerGrant['id']])->update(['revoked_at' => null]);
$request->setGlobal('get', ['view' => 'assigned']);
$reviewQueueMarkup = $reviewCases->index($company)->getBody();
$request->setGlobal('get', ['view' => 'assigned', 'q' => 'unmatched-case-reference']);
check(str_contains($reviewCases->index($company)->getBody(), 'aria-current="page">Assigned to me</a>'),
    'An empty filtered result keeps an accessible assigned queue visible');
$request->setGlobal('get', []);
check(str_contains(html_entity_decode($reviewQueueMarkup), 'Open Case #' . $caseId)
    && ! str_contains($reviewQueueMarkup, $caseInput['description']), 'The reviewer queue links to assigned cases without showing their contents');
$reviewCaseMarkup = $reviewCases->detail($company, $caseId)->getBody();
check(str_contains($reviewCaseMarkup, $caseInput['description']) && str_contains($reviewCaseMarkup, $routeNote)
    && str_contains($reviewCaseMarkup, 'id="case-request_info" data-record-editor')
    && str_contains($reviewCaseMarkup, 'enctype="multipart/form-data"'), 'The assigned reviewer can open case actions and private evidence controls');
$request->setGlobal('post', ['revision' => '3', 'action' => 'request_info', 'note' => 'Synthetic request for clarification']);
$request->setHeader('X-HRM-Form', '1');
$reviewReply = $formFilter->after($request, $reviewCases->save($company, $caseId));
$request->removeHeader('X-HRM-Form');
check(json_decode($reviewReply->getBody(), true)['location'] === site_url("organization/$company/cases/$caseId")
    && $confidentialCases->metadata($attendanceScope, $caseId)['status'] === 'awaiting_employee', 'Requesting information uses the shared AJAX status flow');

$switchCaseActor($staff);
$initCaseController($myCases);
$employeeCaseMarkup = $myCases->detail($caseId)->getBody();
check(str_contains($employeeCaseMarkup, 'Synthetic request for clarification') && ! str_contains($employeeCaseMarkup, $routeNote)
    && ! str_contains($employeeCaseMarkup, 'Record resolution'), 'The reporter sees shared updates without private routing notes or staff actions');
$employeeCaseUi = html_entity_decode($employeeCaseMarkup, ENT_QUOTES | ENT_HTML5, 'UTF-8');
$employeeCaseHeading = explode('<div class="workspace-content">', $employeeCaseUi, 2)[0];
check(str_contains($employeeCaseHeading, 'href="#case-respond" data-editor-trigger')
    && str_contains($employeeCaseHeading, 'data-action-popup-label>More actions</span>')
    && str_contains($employeeCaseHeading, 'href="#case-evidence" data-editor-trigger')
    && str_contains($employeeCaseHeading, 'Back to cases')
    && substr_count($employeeCaseUi, 'href="#case-evidence"') === 1,
    'The employee case heading shows the reply action and groups evidence and navigation in one popup');
$caseWorkflow->transition($attendanceScope, $caseId, $reporterId, 'employee', 4, 'respond', 'Synthetic employee clarification');
$caseWorkflow->route($attendanceScope, $caseId, $adminActor, 5, $secondReviewerId, 'Synthetic reassignment');
$switchCaseActor($firstReviewer);
$initCaseController($caseEvidence);
check($caseEvidence->downloadForReview($company, $caseId, $evidenceId)->getStatusCode() === 404, 'Reassignment immediately removes previous reviewer access');
try {
    $caseWorkflow->transition($attendanceScope, $caseId, $firstReviewerId, 'review', 6, 'resolve', 'Former reviewer cannot resolve');
    throw new RuntimeException('A former reviewer updated the case.');
} catch (App\Modules\Cases\Services\CaseUnavailable) {
    check(true, 'Former reviewer writes fail closed');
}
$caseWorkflow->transition($attendanceScope, $caseId, $secondReviewerId, 'review', 6, 'resolve', 'Synthetic resolution shared with the employee');
$caseWorkflow->transition($attendanceScope, $caseId, $reporterId, 'employee', 7, 'respond', 'Synthetic additional clarification after resolution');
$caseWorkflow->transition($attendanceScope, $caseId, $secondReviewerId, 'review', 8, 'resolve', 'Synthetic updated resolution');
$caseWorkflow->transition($attendanceScope, $caseId, $secondReviewerId, 'review', 9, 'close', 'Synthetic closure note');
$caseFinal = $confidentialCases->metadata($attendanceScope, $caseId);
try {
    $caseWorkflow->transition($attendanceScope, $caseId, $reporterId, 'employee', 10, 'respond', 'Closed case must remain frozen');
    throw new RuntimeException('A closed case was changed.');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'closed'), 'Closed cases are read-only');
}
$switchCaseActor($staff);
$initCaseController($myCases);
$closedEmployeeCase = explode('<template data-toolbar-action-popup>', $myCases->detail($caseId)->getBody(), 2)[0];
check(str_contains($closedEmployeeCase, 'Back to cases') && ! str_contains($closedEmployeeCase, 'data-action-popup-label')
    && ! str_contains($closedEmployeeCase, 'id="case-respond"') && ! str_contains($closedEmployeeCase, 'id="case-evidence"'),
    'Closed employee cases show a direct return link and no mutation controls');
$initCaseController($caseEvidence);
$ownerEvidence = $caseEvidence->downloadMine($caseId, $evidenceId);
check($ownerEvidence instanceof CodeIgniter\HTTP\DownloadResponse && $ownerEvidence->getContentLength() === strlen($legacyPdf)
    && str_contains($ownerEvidence->getHeaderLine('Cache-Control'), 'no-store'), 'Closed case evidence remains private and downloadable to its owner');
$switchCaseActor($users->findById((int) $reissueEmployee['user_id']));
$initCaseController($caseEvidence);
check($caseEvidence->downloadMine($caseId, $evidenceId)->getStatusCode() === 404, 'Another employee cannot download case evidence by guessing IDs');
$confidentialHistory = $caseEvents->history($caseFinal, 'review');
$downloads = array_values(array_filter($confidentialHistory, static fn (array $event): bool => $event['kind'] === 'evidence_downloaded'));
$assignments = array_values(array_filter($confidentialHistory, static fn (array $event): bool => $event['kind'] === 'routed'));
check(count($assignments) === 2 && (int) $assignments[0]['actor_id'] === $adminActor
    && (int) $assignments[0]['next_assignee'] === $firstReviewerId
    && (int) $assignments[1]['previous_assignee'] === $firstReviewerId
    && (int) $assignments[1]['next_assignee'] === $secondReviewerId,
    'Private routing history records who assigned the branch reviewer and who replaced them');
check($caseFinal['status'] === 'closed' && count($downloads) === 1
    && (int) $downloads[0]['actor_id'] === $reporterId && (int) $downloads[0]['evidence_id'] === $evidenceId
    && $db->table('hr_admin_audit')->like('after_json', $caseInput['description'])->countAllResults() === 0
    && ! str_contains(json_encode($confidentialHistory, JSON_THROW_ON_ERROR), $routeNote),
    'Case audit keeps transitions and authorized downloads without plaintext confidential notes in logs');
$switchCaseActor($orgAdmin);
echo "Passed confidential submissions, routing permissions, reassignment, evidence, status transitions and case audit history.\n";

require __DIR__ . '/daily-work-smoke.php';
require __DIR__ . '/field-duty-expense-smoke.php';
require __DIR__ . '/operations-controls-smoke.php';
require __DIR__ . '/approval-inbox-smoke.php';
require __DIR__ . '/attendance-month-smoke.php';
require __DIR__ . '/payroll-preparation-smoke.php';
require __DIR__ . '/payroll-input-smoke.php';
require __DIR__ . '/payroll-draft-run-smoke.php';
require __DIR__ . '/employee-number-smoke.php';
require __DIR__ . '/payroll-attendance-smoke.php';
require __DIR__ . '/delivery-extensions-smoke.php';
require __DIR__ . '/delivery-release-smoke.php';
require __DIR__ . '/workspace-completion-smoke.php';
require __DIR__ . '/organization-dashboard-smoke.php';

auth()->logout();
auth('session')->login($orgAdmin);
$branchDirectory = new App\Modules\Organizations\Controllers\BranchesController();
$branchDirectory->initController($request, service('response', null, false), service('logger'));
$branchProfile = [
    'name' => 'Synthetic location branch', 'timezone' => 'Asia/Kolkata',
    'address' => "12 Example Road\nExample City 100000", 'google_maps_url' => 'https://www.google.com/maps/search/?api=1&query=12.345678%2C76.543210',
];
$request->setMethod('POST');
$request->setGlobal('post', $branchProfile);
$request->setHeader('X-HRM-Form', '1');
$branchResponse = $formFilter->after($request, $branchDirectory->save($company));
$request->removeHeader('X-HRM-Form');
$readBranchProfile = fn (): array => $db->table('hr_branches')->where($attendanceScope + ['name' => $branchProfile['name']])->get()->getRowArray();
$savedBranch = $readBranchProfile();
$branchProfileId = (int) $savedBranch['id'];
check($savedBranch['address'] === $branchProfile['address'] && $savedBranch['google_maps_url'] === $branchProfile['google_maps_url']
    && json_decode($branchResponse->getBody(), true)['location'] === site_url("organization/$company/branches"),
    'Branch creation saves optional address and Google Maps link using the shared AJAX form');
$branchAudit = $db->table('hr_admin_audit')->where($attendanceScope + ['action' => 'branch.created', 'subject_id' => $branchProfileId])->get()->getRowArray();
check(! str_contains($branchAudit['after_json'], '12 Example Road') && ! str_contains($branchAudit['after_json'], '76.543210'),
    'Branch audit records the location fields without revealing the address or map URL');

$request->setGlobal('get', ['q' => 'Example City']);
$branchDetailsPage = $branchDirectory->index($company)->getBody();
check(substr_count($branchDetailsPage, '12 Example Road Example City 100000') === 2
    && substr_count(html_entity_decode($branchDetailsPage), 'Open Synthetic location branch in Google Maps (new tab)') === 2,
    'Branch filters find the address and List and Cards display its location and Google Maps action');
$branchPopups = html_entity_decode($branchDetailsPage);
check(substr_count($branchPopups, 'aria-label="Actions for Synthetic location branch"') === 2
    && preg_match_all('~<ul class="action-popup-menu">\s*<li>.*?</ul>~s', $branchPopups, $branchMenus) === 2,
    'Branch List and Cards each show a single popup trigger for the record');
foreach ($branchMenus[0] as $menu) {
    check(substr_count($menu, '<li>') === 3 && str_contains($menu, 'href="#edit-branch-' . $branchProfileId . '" data-editor-trigger')
        && str_contains($menu, 'href="#branch-status-' . $branchProfileId . '" data-editor-trigger')
        && str_contains($menu, 'target="_blank"'), 'The branch popup retains Edit, Archive and the Google Maps link');
}
$singleAction = view('components/record_actions', [
    'recordName' => 'Synthetic single-action record', 'actions' => [['label' => 'View', 'href' => '#single-record']],
], ['saveData' => false]);
check(str_contains($singleAction, 'class="button"') && ! str_contains($singleAction, 'data-action-popup'),
    'A single record action remains directly visible');
$request->setGlobal('get', []);
$branchLocationModel = new App\Modules\Attendance\Models\AttendanceGeofenceModel($db);
$locationSetup->initController($request, service('response', null, false), service('logger'));
check(str_contains($locationSetup->index($company)->getBody(), 'Use branch map link')
    && $branchLocationModel->forBranches($attendanceScope, [$branchProfileId]) === [],
    'A directory map link is available in the attendance editor before any geofence exists');

$editBranch = ['id' => (string) $branchProfileId, 'name' => $branchProfile['name'], 'timezone' => 'Asia/Kolkata'];
foreach (['https://www.google.com.attacker.test/maps/test', 'https://www.google.com/maps/%2e%2e/url', 'javascript:alert(1)'] as $badLink) {
    $request->setGlobal('post', $editBranch + ['google_maps_url' => $badLink]);
    $branchDirectory->save($company);
    check(str_contains((string) session()->getFlashdata('admin_error'), 'Google Maps') && $readBranchProfile() === $savedBranch,
        'An unsupported Maps URL cannot overwrite branch details');
}
$request->setGlobal('post', $editBranch);
$branchDirectory->save($company);
check($readBranchProfile() === $savedBranch, 'An older branch update preserves location details it did not submit');
$request->setGlobal('post', array_replace($editBranch, ['id' => (string) $otherBranch, 'address' => 'Outside scope']));
$branchDirectory->save($company);
check(str_contains((string) session()->getFlashdata('admin_error'), 'from this organization'), 'Branch location edits reject a foreign branch');
$request->setGlobal('post', $editBranch + ['address' => 'Updated Example Road', 'google_maps_url' => '']);
$branchDirectory->save($company);
$clearedBranchLink = $readBranchProfile();
check($clearedBranchLink['address'] === 'Updated Example Road' && $clearedBranchLink['google_maps_url'] === null
    && App\Modules\Organizations\Services\BranchLocationDetails::mapUrl($clearedBranchLink)
        === 'https://www.google.com/maps/search/?api=1&query=Updated%20Example%20Road'
    && $branchLocationModel->forBranches($attendanceScope, [$branchProfileId]) === [],
    'Clearing the link leaves address search available and creates no attendance policy');
echo "Passed branch address and Maps setup, scoped AJAX updates, URL validation, and read-only attendance integration.\n";

$branchPinInput = [
    'branch_id' => (string) $branchProfileId, 'revision' => '0', 'enabled' => '0',
    'latitude' => '12.345678', 'longitude' => '76.543210', 'radius_km' => '', 'reason' => 'Save synthetic branch pin',
];
$request->setGlobal('post', $branchPinInput);
$request->setHeader('X-HRM-Form', '1');
$pinResponse = $formFilter->after($request, $locationSetup->save($company));
$request->removeHeader('X-HRM-Form');
$savedBranchPin = $branchLocationModel->forBranches($attendanceScope, [$branchProfileId])[$branchProfileId];
check($pinResponse->getStatusCode() === 200 && (int) $savedBranchPin['enabled'] === 0 && $savedBranchPin['radius_m'] === null
    && (float) $savedBranchPin['latitude'] === 12.345678 && (float) $savedBranchPin['longitude'] === 76.543210,
    'Saving a branch pin without a radius keeps the attendance location check off');

$request->setGlobal('post', ['source' => 'branches', 'q' => 'Updated Example Road']);
$placeSearch->initController($request, service('response', null, false), service('logger'));
$branchPinChoices = json_decode($placeSearch->employee($company, $employeeWithLocations)->getBody(), true, flags: JSON_THROW_ON_ERROR);
check($branchPinChoices['results'] === [[
    'label' => $branchProfile['name'], 'latitude' => 12.345678, 'longitude' => 76.54321, 'address' => 'Updated Example Road',
]], 'The employee picker finds branches by address and returns the saved pin while the location check is off');
check((new App\Modules\Organizations\Models\OrganizationReadModel($db))->searchActiveBranches(
    $attendanceScope, [$allowed], 'Updated Example Road',
) === [], 'Branch address search respects the authorized branch scope');
$request->setGlobal('get', ['q' => 'Updated Example Road']);
$filteredBranchPins = $locationSetup->index($company)->getBody();
check(substr_count($filteredBranchPins, '<span data-saved-location-address>Updated Example Road</span>') === 3
    && str_contains($filteredBranchPins, 'data-location-pin-editor="attendance-location-' . $branchProfileId . '"'),
    'Attendance location results display the branch address and pin in List, Cards and the editor');
check(preg_match('/name="radius_km"[^>]*value=""/', $filteredBranchPins) === 1
    && preg_match('/data-attendance-radius="[^"]+"\s+aria-pressed="true"/', $filteredBranchPins) === 0,
    'A branch with only a saved pin opens without a preset selected');
$request->setGlobal('get', []);

$request->setGlobal('post', array_replace($branchPinInput, ['revision' => '1', 'enabled' => '1']));
$locationSetup->save($company);
check(str_contains((string) session()->getFlashdata('admin_error'), 'enter a radius')
    && $branchLocationModel->forBranches($attendanceScope, [$branchProfileId])[$branchProfileId] === $savedBranchPin,
    'Enabling a branch check still requires a valid radius');
$request->setGlobal('post', array_replace($branchPinInput, ['revision' => '1', 'enabled' => '1', 'radius_km' => '2,375']));
$locationSetup->save($company);
$request->setGlobal('get', ['q' => 'Updated Example Road']);
$customRadiusPage = $locationSetup->index($company)->getBody();
check(preg_match('/name="radius_km"[^>]*value="2\.375"/', $customRadiusPage) === 1
    && preg_match('/data-attendance-radius="2\.375"\s+aria-pressed="true"/', $customRadiusPage) === 1
    && preg_match('/data-attendance-radius="4"\s+aria-pressed="false"/', $customRadiusPage) === 1,
    'The branch editor selects the exact saved custom radius without selecting the common presets');
$request->setGlobal('get', []);
echo "Passed branch pin-only save and employee map reuse with attendance enforcement off.\n";

$employeeSectionPages = [
    [new App\Modules\Employees\Controllers\EmployeeDocumentsController(), [], 'employee-private-documents'],
    [new App\Modules\Employees\Controllers\EmployeeLettersController(), [], 'employee-letters'],
    [new App\Modules\Employees\Controllers\EmployeeSensitiveRecordsController(), ['identity'], 'Identity records'],
    [new App\Modules\Employees\Controllers\EmployeeSensitiveRecordsController(), ['bank'], 'Bank details'],
    [new App\Modules\Employees\Controllers\EmployeeSensitiveRecordsController(), ['statutory'], 'Statutory IDs'],
    [new App\Modules\Payroll\Controllers\EmployeePayrollController(), [], 'employee-payroll-structures'],
    [new App\Modules\Employees\Controllers\EmployeeDeductionDraftsController(), [], 'employee-deduction-drafts'],
    [new App\Modules\Payroll\Controllers\EmployeePayslipsController(), [], 'employee-payslips'],
    [new App\Modules\Payroll\Controllers\TaxCertificatesController(), [], 'employee-tax-certificates'],
];
foreach ($employeeSectionPages as [$sectionController, $arguments, $sectionMarker]) {
    $sectionController->initController($request, service('response', null, false), service('logger'));
    $sectionResponse = $sectionController->index($company, $employeeWithLocations, ...$arguments);
    check($sectionResponse->getStatusCode() === 200
        && str_contains($sectionResponse->getBody(), 'aria-label="Employee summary"')
        && str_contains($sectionResponse->getBody(), 'aria-label="Employee section navigation"')
        && str_contains($sectionResponse->getBody(), $sectionMarker),
        'Shared employee record layout renders for ' . $sectionMarker);
}
auth()->logout();
auth('session')->login($manager);
$deniedDeductionPage = new App\Modules\Employees\Controllers\EmployeeDeductionDraftsController();
$deniedDeductionPage->initController($request, service('response', null, false), service('logger'));
check($deniedDeductionPage->index($company, $employeeWithLocations)->getStatusCode() === 403
    && $deniedDeductionPage->save($company, $employeeWithLocations)->getStatusCode() === 403,
    'The standalone deduction drafts page and its form still require payroll permissions');
echo "Passed shared employee Documents and Payroll layouts and deduction access checks.\n";

auth()->logout();
auth('session')->login($orgAdmin);
$revealPermission = App\Modules\Access\Services\AdminAccess::REVEAL_EMPLOYEE_PRIVATE_RECORDS;
$revealEvent = App\Modules\Employees\Services\EmployeeSensitiveRecords::REVEAL_EVENT;
$privateView = static function (string $method, int $organizationId, int $employeeId, string $kind, array $input = []) use ($request, $formFilter) {
    $request->setMethod($method);
    $request->setGlobal('post', $input);
    $controller = new App\Modules\Employees\Controllers\EmployeeSensitiveRecordsController();
    $controller->initController($request, service('response', null, false), service('logger'));

    if ($method === 'POST') {
        $response = $controller->reveal($organizationId, $employeeId, $kind);
        return $formFilter->after($request, $response) ?? $response;
    }
    return $controller->index($organizationId, $employeeId, $kind);
};
$countReveals = static fn (): int => $db->table('hr_admin_audit')->where('action', $revealEvent)->countAllResults();
$revealCount = $countReveals();
$revealReason = ['reason' => 'record_verification'];
$fixtureBranch = (int) $db->table('hr_employees')->where('id', $privateFixtureId)->get()->getRow()->branch_id;
check($privateView('POST', $company, $privateFixtureId, 'bank', $revealReason)->getStatusCode() === 400,
    'The reveal POST requires the shared AJAX form to avoid a browser navigation to raw details');
$request->setHeader('X-HRM-Form', '1');
check($privateView('POST', $company, $privateFixtureId, 'bank')->getStatusCode() === 422
    && $privateView('POST', $company, $privateFixtureId, 'bank', ['reason' => 'TESTACCOUNT1234'])->getStatusCode() === 422
    && $privateView('POST', $other, $privateFixtureId, 'bank', $revealReason)->getStatusCode() === 403
    && $countReveals() === $revealCount,
    'Missing or unknown reasons and cross-company requests do not reveal or audit a successful view');

foreach ([
    'bank' => ['account_number', 'TESTACCOUNT1234'],
    'statutory' => ['uan', '700000000001'],
    'identity' => ['pan', 'AAAAA1234A'],
] as $kind => [$field, $value]) {
    $page = $privateView('GET', $company, $privateFixtureId, $kind);
    check($page->getStatusCode() === 200 && str_contains($page->getBody(), 'data-action-popup')
        && str_contains($page->getBody(), 'View full details') && ! str_contains($page->getBody(), $value)
        && str_contains($page->getBody(), 'name="' . csrf_token() . '"'),
        'The ' . $kind . ' page shows a CSRF-protected reveal form without full details');
    $revealed = $privateView('POST', $company, $privateFixtureId, $kind, $revealReason);
    check($revealed->getStatusCode() === 200 && str_contains($revealed->getHeaderLine('Cache-Control'), 'no-store')
        && json_decode($revealed->getBody(), true)['values'][$field] === $value,
        'The authorized ' . $kind . ' view returns the full details in a non-cacheable response');
    $auditEntry = $db->table('hr_admin_audit')->where(['action' => $revealEvent, 'subject_id' => $privateFixtureId])
        ->orderBy('id', 'DESC')->get()->getRowArray();
    check((int) $auditEntry['actor_id'] === (int) $orgAdmin->id && (int) $auditEntry['company_id'] === $company
        && (int) $auditEntry['tenant_id'] === (int) $tenant && (int) $auditEntry['branch_id'] === $fixtureBranch
        && $auditEntry['before_json'] === null && json_decode($auditEntry['after_json'], true) === [
            'kind' => $kind, 'onboarding' => false, 'reason' => 'record_verification', 'revision' => 1,
        ],
        'The reveal audit records actor, scope, record category and reason without storing the details');
}
check($privateView('POST', $company, $privateFixtureId, 'bank', $revealReason)->getStatusCode() === 200
    && $countReveals() === $revealCount + 4, 'Every successful reveal is audited, including a repeat view');

$auditView = new App\Modules\Organizations\Controllers\AccessAuditController();
$auditView->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('get', ['event' => $revealEvent]);
$auditMarkup = $auditView->index($company)->getBody();
check(str_contains($auditMarkup, 'Full employee details viewed') && str_contains($auditMarkup, 'Verify an employee record')
    && ! str_contains($auditMarkup, 'TESTACCOUNT1234') && ! str_contains($auditMarkup, 'AAAAA1234A'),
    'Access history exposes the authorized audit metadata without showing full identifiers');
$request->setGlobal('get', []);

$maskedRoleLabel = 'Synthetic payroll record viewer';
$request->setGlobal('post', ['name' => $maskedRoleLabel, 'permissions' => ['employees', 'payroll_inputs']]);
$organization->save($company, 'roles');
$maskedRole = $db->table('hr_org_catalog')->where(['kind' => 'role', 'name' => $maskedRoleLabel, 'company_id' => $company])->get()->getRowArray();
$maskedViewerEmail = 'private-record-viewer@example.test';
$maskedViewerInvite = $admin->invite((int) $orgAdmin->id, $company, null, 'custom_' . $maskedRole['id'], $maskedViewerEmail);
$admin->accept($maskedViewerInvite, null, bin2hex(random_bytes(16)));
$maskedViewer = $users->findByCredentials(['email' => $maskedViewerEmail]);
auth()->logout();
auth('session')->login($maskedViewer);
$onlyMasked = $privateView('GET', $company, $privateFixtureId, 'bank');
check($onlyMasked->getStatusCode() === 200 && str_contains($onlyMasked->getBody(), '••••1234')
    && ! str_contains($onlyMasked->getBody(), 'View full details')
    && $privateView('POST', $company, $privateFixtureId, 'bank', $revealReason)->getStatusCode() === 403,
    'Payroll Inputs alone allows only the masked record');

auth()->logout();
auth('session')->login($orgAdmin);
$request->setGlobal('post', [
    'id' => (string) $maskedRole['id'], 'name' => $maskedRoleLabel,
    'permissions' => ['employees', 'payroll_inputs', $revealPermission],
]);
$organization->save($company, 'roles');
auth()->logout();
auth('session')->login($maskedViewer);
check($privateView('POST', $company, $privateFixtureId, 'bank', $revealReason)->getStatusCode() === 200
    && $privateView('POST', $company, $privateFixtureId, 'identity', $revealReason)->getStatusCode() === 403,
    'A delegate with the separate reveal permission still needs the specific record permission');
if (! $mysql) {
    $auditTable = $db->prefixTable('hr_admin_audit');
    $db->query("CREATE TEMP TRIGGER deny_private_reveal_audit BEFORE INSERT ON $auditTable
        WHEN NEW.action = 'employee_private.revealed' BEGIN SELECT RAISE(ABORT, 'Synthetic audit error'); END");
    try {
        $unaudited = $privateView('POST', $company, $privateFixtureId, 'bank', $revealReason);
        check($unaudited->getStatusCode() === 503 && ! str_contains($unaudited->getBody(), 'TESTACCOUNT1234'),
            'A failed audit blocks disclosure of full details');
    } finally {
        $db->query('DROP TRIGGER deny_private_reveal_audit');
        $db->resetTransStatus();
    }
}
$request->removeHeader('X-HRM-Form');
echo "Passed reason-required private record reveals, permission layering, and identifier-free audit history.\n";
require __DIR__ . '/attendance-register-smoke.php';
require __DIR__ . '/working-hours-smoke.php';

$permissionKeys = array_keys(array_merge(...array_values(App\Modules\Organizations\Services\RolePermissions::groups())));
$availablePermissions = App\Modules\Access\Services\AdminAccess::rolePermissions();
check(array_diff($availablePermissions, $permissionKeys) === []
    && array_diff($permissionKeys, $availablePermissions) === [],
    'Every configurable permission has a module and action label');

$switchCaseActor($orgAdmin);
$rolesPage->initController($request, service('response', null, false), service('logger'));
$matrix = $rolesPage->index($company)->getBody();
check(str_contains($matrix, 'class="role-permission-options" role="group" aria-label="Employee"')
    && str_contains($matrix, 'value="employee_view"') && str_contains($matrix, 'value="employee_create"')
    && str_contains($matrix, 'value="employee_update"') && str_contains($matrix, '<span>Full administration</span>'),
    'The role editor displays distinct Employee actions and the existing full permission');
$roleName = 'Synthetic employee action role';
$request->setGlobal('post', ['name' => $roleName, 'permissions' => ['employee_view']]);
$rolesPage->save($company);
$granularRoleId = (int) $db->table('hr_org_catalog')->where($attendanceScope + ['kind' => 'role', 'name' => $roleName])->get()->getRowArray()['id'];
$granularEmail = 'granular-employee@example.test';
$granularInvite = $admin->invite((int) $orgAdmin->id, $company, null, 'custom_' . $granularRoleId, $granularEmail);
$admin->accept($granularInvite, null, bin2hex(random_bytes(16)));
$granularAccount = $users->findByCredentials(['email' => $granularEmail]);
$switchCaseActor($granularAccount);
$granularDirectory = new App\Modules\Employees\Controllers\EmployeesController();
$granularDetails = new App\Modules\Employees\Controllers\EmployeeDetailsController();
$granularPrivate = new App\Modules\Employees\Controllers\EmployeeSensitiveRecordsController();
foreach ([$granularDirectory, $granularDetails, $granularPrivate] as $controller) {
    $controller->initController($request, service('response', null, false), service('logger'));
}
$directoryMarkup = $granularDirectory->index($company)->getBody();
$detailMarkup = $granularDetails->index($company, $privateFixtureId)->getBody();
check(str_contains($directoryMarkup, 'Employee directory') && ! str_contains($directoryMarkup, 'id="record-form"')
    && str_contains($detailMarkup, 'Employee profile') && ! str_contains($detailMarkup, 'id="employee-' . $privateFixtureId . '-edit"')
    && $granularPrivate->index($company, $privateFixtureId, 'bank')->getStatusCode() === 403,
    'Employee View opens the directory and profile while withholding editors and private bank access');

$draftEmail = 'employee-action-fixture@example.test';
$draftPost = ['name' => 'Employee action fixture', 'email' => $draftEmail, 'branch_id' => (string) $allowed];
$draftQuery = static fn () => $db->table('hr_employee_onboarding')->where($attendanceScope + ['email' => $draftEmail]);
$request->setGlobal('post', $draftPost);
$granularDirectory->save($company);
check($draftQuery()->countAllResults() === 0 && session()->getFlashdata('admin_error') === 'Employee Create permission is required.',
    'Employee View cannot create a record by posting directly');
$changeGranularRole = static function (string|array $permission) use ($request, $switchCaseActor, $orgAdmin, $granularAccount, $rolesPage, $company, $granularRoleId, $roleName): void {
    $switchCaseActor($orgAdmin);
    $request->setGlobal('post', ['id' => (string) $granularRoleId, 'name' => $roleName, 'permissions' => (array) $permission]);
    $rolesPage->save($company);
    $switchCaseActor($granularAccount);
};
$changeGranularRole('employee_create');
$request->setGlobal('post', $draftPost);
$granularDirectory->save($company);
$createdDraft = $draftQuery()->get()->getRowArray();
check($createdDraft !== null && str_contains($granularDirectory->index($company)->getBody(), 'id="record-form"'),
    'Employee Create can submit the standard form and open the directory');
$draftEdit = ['action' => 'edit-draft'] + array_replace($draftPost, ['name' => 'Employee action fixture updated']);
$request->setGlobal('post', $draftEdit);
$granularDetails->save($company, (int) $createdDraft['id'], 'onboarding');
check($draftQuery()->get()->getRowArray()['name'] === $draftPost['name']
    && session()->getFlashdata('admin_error') === 'Employee Update permission is required.',
    'Employee Create cannot update a record through the details endpoint');
$changeGranularRole('employee_update');
$request->setGlobal('post', $draftEdit);
$granularDetails->save($company, (int) $createdDraft['id'], 'onboarding');
check($draftQuery()->get()->getRowArray()['name'] === $draftEdit['name']
    && $granularDetails->index($other, (int) $createdDraft['id'], 'onboarding')->getStatusCode() === 403,
    'Employee Update can save an existing draft in its organization');
$request->setGlobal('post', ['action' => 'invite']);
$granularDetails->save($company, (int) $createdDraft['id'], 'onboarding');
check(session()->getFlashdata('admin_error') === 'Full Employee administration is required for this action.'
    && $draftQuery()->get()->getRowArray()['invite_id'] === null,
    'Employee Update cannot issue an invitation through the same endpoint');
echo "Passed grouped role permissions, employee View, Create and Update enforcement, organization boundaries, and workflow isolation.\n";
require __DIR__ . '/module-action-permissions-smoke.php';
require __DIR__ . '/performance-review-smoke.php';
require __DIR__ . '/opening-leave-smoke.php';
require __DIR__ . '/assigned-leave-policy-smoke.php';
$catalogAdmin = new App\Modules\Organizations\Services\Administration($db);
$catalogScope = ['tenant_id' => $tenant, 'company_id' => $company];
$entry = ['kind' => 'department', 'name' => "Children's Care & Research", 'permissions' => '[]', 'details' => null];
$catalogAdmin->saveCatalogEntry($adminId, 'department', $catalogScope, null, $entry);
$stored = $db->table('hr_org_catalog')->where($catalogScope + ['name' => $entry['name']])->get()->getRowArray();
check($stored !== null && $stored['name'] === $entry['name'], 'Scoped department name preserves punctuation');
$entry['name'] = "Children's Care & Research (100% funded)";
$catalogAdmin->saveCatalogEntry($adminId, 'department', $catalogScope, $stored, $entry);
$catalogAdmin->saveCatalogEntry($adminId, 'department', $catalogScope, $stored, $entry);
foreach ([['role', $company], ['department', $other]] as [$invalidKind, $invalidCompany]) {
    try {
        $catalogAdmin->saveCatalogEntry($adminId, $invalidKind, ['company_id' => $invalidCompany] + $catalogScope, $stored, ['name' => 'Invalid']);
        throw new RuntimeException('Out-of-scope catalog change was accepted.');
    } catch (DomainException $expected) {
        check($db->table('hr_org_catalog')->where($catalogScope + ['id' => $stored['id']])->get()->getRow()->name === $entry['name'],
            'Rejected catalog changes leave the original entry intact');
    }
}
echo "Passed catalog creation, updates, repeated saves and scope checks.\n";
require __DIR__ . '/account-password-smoke.php';

