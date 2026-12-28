<?php

declare(strict_types=1);

use App\Modules\Employees\Controllers\EmployeeDetailsController;
use App\Modules\Employees\Controllers\EmployeesController;
use App\Modules\Leave\Controllers\LeaveSetupController;
use App\Modules\Leave\Models\LeaveRequestDayModel;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Leave\Services\LeaveConfiguration;
use App\Modules\Leave\Services\LeaveCredits;
use App\Modules\Leave\Services\LeaveRules;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Controllers\SettingsController;

$switchCaseActor($orgAdmin);
$scope = $attendanceScope;
$leaveSetup = new LeaveSetupController();
$generalSettings = new SettingsController();
$directory = new EmployeesController();
$details = new EmployeeDetailsController();
foreach ([$leaveSetup, $generalSettings, $directory, $details] as $controller) {
    $controller->initController($request, service('response', null, false), service('logger'));
}

$request->setGlobal('post', [
    'action' => 'create', 'return_view' => 'types', 'name' => 'Synthetic opening leave',
    'tracked' => '1', 'opening_days' => '5.5',
]);
$leaveSetup->save($company);
$types = new LeaveTypeModel($db);
$type = $types->named($scope, 'Synthetic opening leave');
check((int) ($type['opening_units'] ?? 0) === 11, 'Leave setup saves the opening default in half days');
$typeId = (int) $type['id'];
check(str_contains($generalSettings->index($company)->getBody(), 'name="opening_defaults[' . $typeId . ']"')
    && preg_match('/name="opening_leave\[' . $typeId . '\]"[^>]*>|value="5\.5"[^>]*name="opening_leave\[' . $typeId . '\]"/',
        $directory->index($company)->getBody()) === 1,
    'General settings and the new employee wizard expose the same leave type');

$email = 'opening-leave-fixture@example.test';
$startDate = (new DateTimeImmutable('today', new DateTimeZone('Asia/Kolkata')))->modify('first day of next month');
$start = $startDate->format('Y-m-d');
$person = ['first_name' => 'Opening', 'last_name' => 'Fixture', 'email' => $email, 'branch_id' => (string) $allowed, 'start_date' => $start];
$request->setGlobal('post', $person + ['opening_leave' => [$typeId => '3.5']]);
$directory->save($company);
$draft = $db->table('hr_employee_onboarding')->where($scope + ['email' => $email])->get()->getRowArray();
check($draft !== null && json_decode($draft['opening_leave_snapshot'], true)['units'][$typeId] === 7,
    'Onboarding saves the adjusted opening amount');

$request->setGlobal('post', ['action' => 'opening', 'return_view' => 'settings', 'opening_defaults' => [$typeId => '8']]);
$request->setHeader('X-HRM-Form', '1');
$response = $formFilter->after($request, $leaveSetup->save($company));
$request->removeHeader('X-HRM-Form');
check(json_decode($response->getBody(), true)['location'] === site_url("organization/$company/settings")
    && (int) $types->findScoped($scope, $typeId)['opening_units'] === 16,
    'General Settings saves the organization opening default through shared AJAX');
$draftPage = $details->index($company, (int) $draft['id'], 'onboarding')->getBody();
check(preg_match('/value="3\.5"[^>]*name="opening_leave\[' . $typeId . '\]"/', $draftPage) === 1,
    'A pending onboarding edit reloads its saved amount after the organization default changes');
check(str_contains($draftPage, 'Planned opening leave') && str_contains($draftPage, '<dd>3.5 days</dd>')
    && str_contains($draftPage, 'data-editor-onboarding-step="attendance"'),
    'A pending employee profile shows their planned total and links directly to the attendance editor step');

$db->table('hr_tenant_delivery_profiles')->where('tenant_id', $scope['tenant_id'])->update(['seat_limit' => 0]);
$request->setGlobal('post', ['action' => 'edit-draft'] + $person + ['opening_leave' => [$typeId => '4.5']]);
$details->save($company, (int) $draft['id'], 'onboarding');
$request->setGlobal('post', ['action' => 'invite']);
$details->save($company, (int) $draft['id'], 'onboarding');
$code = session()->getFlashdata('employee_record_invitation')['code'];
$admin->accept($code, null, bin2hex(random_bytes(16)));
$linked = $db->table('hr_employee_onboarding')->where($scope + ['id' => $draft['id']])->get()->getRowArray();
$ledger = static fn () => $db->table('hr_leave_ledger')->where($scope + ['employee_id' => $linked['employee_id'], 'type_id' => $typeId]);
$credit = $ledger()->get()->getRowArray();
check($credit !== null && $credit['kind'] === 'opening' && (int) $credit['units'] === 9
    && (int) $credit['actor_id'] === (int) $orgAdmin->id && (int) $credit['balance_year'] === (int) substr($start, 0, 4),
    'Accepting an invitation posts the saved override once in the joining year under the configuring actor');
try {
    $admin->accept($code, null, bin2hex(random_bytes(16)));
    check(false, 'A completed invitation cannot post a second opening balance');
} catch (DomainException) {
    check($ledger()->countAllResults() === 1, 'Invitation replay leaves one opening ledger entry');
}

$employeeId = (int) $linked['employee_id'];
$owner = $scope + ['employee_id' => $employeeId];
$year = (int) $startDate->format('Y');
$approvedDate = $startDate->modify('+1 day')->format('Y-m-d');
$pendingDate = $startDate->modify('+2 days')->format('Y-m-d');
foreach (['approved' => [$approvedDate, 2], 'pending' => [$pendingDate, 1]] as $status => [$date, $units]) {
    $db->table('hr_leave_requests')->insert($owner + [
        'branch_id' => $allowed, 'type_id' => $typeId, 'start_date' => $date, 'end_date' => $date,
        'units' => $units, 'timezone' => 'Asia/Kolkata', 'portion' => $units === 2 ? 'full' : 'first_half',
        'status' => $status, 'reason' => 'Synthetic leave profile test', 'request_key' => bin2hex(random_bytes(16)),
        'created_at' => App\Modules\Organizations\Services\Administration::now(),
    ]);
    $leaveId = (int) $db->insertID();
    $db->table('hr_leave_request_days')->insert($owner + [
        'request_id' => $leaveId, 'work_date' => $date, 'units' => $units, 'active_slot' => 1,
    ]);
    if ($status === 'approved') {
        $db->table('hr_leave_ledger')->insert($owner + [
            'type_id' => $typeId, 'request_id' => $leaveId, 'balance_year' => $year, 'units' => -$units,
            'kind' => 'usage', 'reason' => 'Synthetic approval', 'actor_id' => (int) $orgAdmin->id,
            'created_at' => App\Modules\Organizations\Services\Administration::now(),
        ]);
    }
}
$amounts = (new LeaveRequestDayModel($db))->approvedDaysByType($scope + ['id' => $employeeId], $year, $approvedDate);
check((int) $amounts[$typeId]['taken_units'] === 2 && (int) $amounts[$typeId]['upcoming_units'] === 0,
    'The leave usage cut-off counts approved days through the date and excludes pending requests');
$profileCompany = (new OrganizationReadModel($db))->activeCompany($company, (int) $scope['tenant_id']);
$profileConfiguration = new LeaveConfiguration($db);
foreach (['Supplemental leave' => false, 'Archived supplemental leave' => true] as $name => $archived) {
    $profileConfiguration->createType($profileCompany, $scope, (int) $orgAdmin->id, $name, true);
    $extraTypeId = (int) $types->named($scope, $name)['id'];
    $db->table('hr_leave_ledger')->insert($owner + [
        'type_id' => $extraTypeId, 'balance_year' => $year, 'units' => 3, 'kind' => 'adjustment',
        'reason' => 'Synthetic extra leave balance', 'actor_id' => (int) $orgAdmin->id,
        'created_at' => App\Modules\Organizations\Services\Administration::now(),
    ]);
    if ($archived) {
        $profileConfiguration->archiveType($profileCompany, $scope, (int) $orgAdmin->id, $extraTypeId, true);
    }
}
$leaveProfile = $details->index($company, $employeeId)->getBody();
check(str_contains($leaveProfile, "Leave balances · $year")
    && preg_match('/<h4>Synthetic opening leave<\/h4>\s*<\/div>\s*<dl>(.*?)<\/dl>/s', $leaveProfile, $card) === 1
    && preg_match('/<dt>Allowance<\/dt>\s*<dd>4\.5<\/dd>/', $card[1]) === 1
    && preg_match('/<dt>Upcoming approved<\/dt>\s*<dd>1<\/dd>/', $card[1]) === 1
    && preg_match('/<dt>Pending<\/dt>\s*<dd>0\.5<\/dd>/', $card[1]) === 1
    && preg_match('/<dt>Available<\/dt>\s*<dd>3<\/dd>/', $card[1]) === 1,
    'Employee details shows the actual allowance, approved booking, pending half-day, and usable balance');
check(preg_match('/<dl class="employee-leave-totals"[^>]*>(.*?)<\/dl>/s', $leaveProfile, $totals) === 1
    && preg_match('/<dt>Total allowance<\/dt>\s*<dd>7\.5 days<\/dd>/', $totals[1]) === 1
    && preg_match('/<dt>Taken<\/dt>\s*<dd>0 days<\/dd>/', $totals[1]) === 1
    && preg_match('/<dt>Pending<\/dt>\s*<dd>0\.5 days<\/dd>/', $totals[1]) === 1
    && preg_match('/<dt>Available<\/dt>\s*<dd>4\.5 days<\/dd>/', $totals[1]) === 1,
    'Profile totals aggregate exact half-day balances and exclude archived leave from available days');

$leaveDashboard = new App\Modules\Attendance\Controllers\EmployeeDashboardController();
$leaveDashboard->initController($request, service('response', null, false), service('logger'));
$switchCaseActor($users->findByCredentials(['email' => $email]));
$leaveDashboardHtml = $leaveDashboard->index()->getBody();
check(str_contains($leaveDashboardHtml, "Leave balances · $year")
    && str_contains($leaveDashboardHtml, '<span>Balances by leave type</span>')
    && str_contains($leaveDashboardHtml, 'Synthetic opening leave · ' . display_date($approvedDate))
    && str_contains($leaveDashboardHtml, '1 awaiting review')
    && preg_match('/<dt>Available<\/dt>\s*<dd>4\.5 days<\/dd>/', $leaveDashboardHtml) === 1,
    'My Attendance shows the employee’s available leave, half-day requests and upcoming approved leave');
$switchCaseActor($staff);
check(! str_contains($leaveDashboard->index()->getBody(), 'Synthetic opening leave · ' . display_date($approvedDate)),
    'My Attendance does not show another employee’s upcoming leave');

$changeGranularRole(['employee_create']);
check(! str_contains($details->index($company, $employeeId)->getBody(), 'employee-profile-leave-types'),
    'Employee directory access alone does not expose leave balances');
$request->setGlobal('post', array_replace($person, ['email' => 'denied-opening-override@example.test'])
    + ['opening_leave' => [$typeId => '10']]);
$directory->save($company);
check(str_contains((string) session()->getFlashdata('admin_error'), 'leave setup permission'), 'Employee Create alone cannot override leave defaults');
$request->setGlobal('post', array_replace($person, ['email' => 'default-only-opening@example.test']));
$directory->save($company);
$defaultOnly = $db->table('hr_employee_onboarding')->where($scope + ['email' => 'default-only-opening@example.test'])->get()->getRowArray();
check($defaultOnly !== null && json_decode($defaultOnly['opening_leave_snapshot'], true)['units'][$typeId] === 16,
    'Employee Create alone still receives the configured opening balance');
$switchCaseActor($orgAdmin);
$request->setGlobal('get', []);
echo "Passed leave opening defaults, onboarding overrides, saved snapshots, authorization, and one-time ledger posting.\n";

$companyRow = (new OrganizationReadModel($db))->activeCompany($company, (int) $scope['tenant_id']);
$ruleClock = new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata'));
$renewalDate = new DateTimeImmutable(($year + 1) . '-01-01 09:00', new DateTimeZone('Asia/Kolkata'));
$accrual = new LeaveCredits($db);
$configuration = new LeaveConfiguration($db);
$ruleService = new LeaveRules($db);
$actor = (int) $orgAdmin->id;
$newTypes = [];
foreach (['Capped', 'Expire', 'Disabled', 'Manual', 'Late'] as $label) {
    $name = "QA annual rollover $label";
    $configuration->createType($companyRow, $scope, $actor, $name, true);
    $newTypes[$label] = (int) $types->named($scope, $name)['id'];
}
$saveRule = static function (int $id, string $kind, string $mode, string $days, bool $scheduled, ?DateTimeImmutable $date = null)
    use ($ruleService, $companyRow, $scope, $actor, $ruleClock, $renewalDate): void {
    $ruleService->save($companyRow, $scope, $actor, [
        'type_id' => (string) $id, 'branch' => '0', 'revision' => '0', 'kind' => $kind,
        'mode' => $mode, 'days' => $days, 'effective_date' => ($date ?? $renewalDate)->format('Y-m-d'),
        'scheduled' => $scheduled ? '1' : '', 'reason' => 'Synthetic annual rollover configuration',
    ], $ruleClock);
};
$saveRule($newTypes['Capped'], 'accrual', 'annual', '6.5', true);
$saveRule($newTypes['Capped'], 'carry', 'capped', '1.5', true);
$saveRule($newTypes['Expire'], 'carry', 'expire', '', true);
$saveRule($newTypes['Disabled'], 'carry', 'disabled', '', true);
$saveRule($newTypes['Manual'], 'carry', 'capped', '1.5', false);
$saveRule($newTypes['Late'], 'carry', 'expire', '', true, $renewalDate->modify('+1 day'));
$saveRule($typeId, 'carry', 'expire', '', true);

foreach ($newTypes as $id) {
    $db->table('hr_leave_ledger')->insert($owner + [
        'type_id' => $id, 'balance_year' => $year, 'units' => 5, 'kind' => 'opening',
        'reason' => 'Synthetic prior-year credit', 'actor_id' => $actor, 'created_at' => App\Modules\Organizations\Services\Administration::now(),
    ]);
}
$openingLedger = new App\Modules\Leave\Models\LeaveLedgerModel($db);
$balance = static fn (int $type, int $balanceYear): int => $openingLedger->balance($scope + ['id' => $employeeId], $type, $balanceYear);
$first = $accrual->runScheduled($scope, $employeeId, $renewalDate->modify('+1 day'));
check($first['year_closures'] === 2 && $first['blocked_year_closures'] === 1,
    'Scheduled year close applies only opt-in rules in force at year start and defers pending requests');
check($balance($newTypes['Capped'], $year) === 0 && $balance($newTypes['Capped'], $year + 1) === 16
    && $balance($newTypes['Expire'], $year) === 0 && $balance($newTypes['Expire'], $year + 1) === 0
    && $balance($newTypes['Disabled'], $year) === 5 && $balance($newTypes['Manual'], $year) === 5
    && $balance($newTypes['Late'], $year) === 5, 'Renewal and capped carry-forward post exact independent credits');
$replay = $accrual->runScheduled($scope, $employeeId, $renewalDate->modify('+1 day'));
check($replay['year_closures'] === 0 && $balance($newTypes['Capped'], $year + 1) === 16,
    'Replaying a scheduled run does not duplicate annual grants or carry entries');
$accrual->runScheduled($scope, $employeeId, $renewalDate->modify('+1 year'));
check($balance($newTypes['Capped'], $year + 2) === 16, 'The annual grant renews again in the following balance year');
$renewalSettings = html_entity_decode($generalSettings->index($company)->getBody(), ENT_QUOTES, 'UTF-8');
check(str_contains($renewalSettings, 'Leave renewal and carry-forward')
    && str_contains($renewalSettings, 'kind=accrual&type_id=' . $newTypes['Capped'] . '#leave-rule-editor')
    && str_contains($renewalSettings, 'kind=carry&type_id=' . $newTypes['Capped'] . '#leave-rule-editor'),
    'General Settings links each active tracked leave type to the standard rule editors');
echo "Passed annual leave renewal, capped carry-forward, expiry, skipped and blocked closures, and replay safety.\n";
