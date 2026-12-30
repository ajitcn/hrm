<?php

declare(strict_types=1);

$newEmployeeModel = new App\Modules\Employees\Models\EmployeeModel($db);
$subject = $newEmployeeModel->activeForAccount((int) $workAccount->id);
$subjectId = (int) $subject['id'];
$subjectBranch = (int) $subject['branch_id'];
$peerEmail = 'workspace-peer@example.test';
check($users->save(new CodeIgniter\Shield\Entities\User([
    'email' => $peerEmail, 'password' => bin2hex(random_bytes(16)), 'active' => 1,
])), 'The workspace peer fixture can be created');
$peerAccount = $users->findByCredentials(['email' => $peerEmail]);
$db->table('hr_employees')->insert($attendanceScope + [
    'user_id' => $peerAccount->id, 'branch_id' => $subjectBranch, 'name' => 'Synthetic Workspace Peer',
    'active' => 1, 'onboarding_profile' => json_encode(['birth_date' => '1991-05-06', 'start_date' => '2020-05-06'], JSON_THROW_ON_ERROR),
]);
$peer = $newEmployeeModel->activeForAccount((int) $peerAccount->id);
$now = new DateTimeImmutable('2026-05-06T12:00:00+05:30');
$recognition = new App\Modules\Communications\Services\EmployeeRecognition($db);
check($recognition->directory($subject, $now)['milestones'] === [], 'Peer milestones are private by default');
$recognition->preferences($peer, (int) $peerAccount->id, ['birthday' => '1', 'anniversary' => '1']);
$milestones = $recognition->directory($subject, $now)['milestones'];
check(count($milestones) === 2 && ! str_contains(json_encode($milestones, JSON_THROW_ON_ERROR), '1991'),
    'Opt-in exposes the milestone only on the day and omits the birth year');
$recognition->send($subject, (int) $workAccount->id, (int) $peer['id'], 'birthday', $now);
$recognition->send($subject, (int) $workAccount->id, (int) $peer['id'], 'birthday', $now);
check(count($recognition->directory($peer, $now)['received']) === 1, 'Replaying a wish produces one private message');
$recognition->preferences($peer, (int) $peerAccount->id, []);
$expectInputFailure(fn () => $recognition->send($subject, (int) $workAccount->id, (int) $peer['id'], 'birthday', $now),
    'A former opt-in cannot authorize a new wish');

$policyKey = bin2hex(random_bytes(16));
$notices->publish($attendanceScope, $subject['timezone'], (int) $orgAdmin->id, [
    'title' => 'Synthetic policy receipt', 'message' => 'Read this test policy.', 'requires_ack' => '1',
    'branch_id' => $subjectBranch, 'request_key' => $policyKey,
]);
$policy = $noticeModel->existing($attendanceScope, (int) $orgAdmin->id, $policyKey);
$policyId = (int) $policy['id'];
$expectInputFailure(fn () => $notices->markRead($subject, (int) $workAccount->id, $policyId),
    'Policy receipt requires explicit confirmation');
$notices->markRead($subject, (int) $workAccount->id, $policyId, true);
$notices->markRead($subject, (int) $workAccount->id, $policyId, true);
check(count($noticeModel->acknowledgments($attendanceScope, $policyId, 1)) === 1, 'Acknowledgment is scoped and idempotent');
$switchCaseActor($orgAdmin);
$announcementPage = new App\Modules\Communications\Controllers\AnnouncementsController();
$initWork($announcementPage);
$request->setGlobal('get', ['q' => 'Synthetic policy receipt', 'status' => 'Published', 'branch' => (string) $subjectBranch, 'type' => 'policy']);
$announcementsPageMarkup = html_entity_decode($announcementPage->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($announcementsPageMarkup, 'data-org-record-list="organization-announcements" data-responsive-rows')
    && str_contains($announcementsPageMarkup, 'id="view-notice-' . $policyId . '" data-record-editor')
    && str_contains($announcementsPageMarkup, 'class="announcement-card"')
    && str_contains($announcementsPageMarkup, 'View acknowledgments')
    && str_contains($announcementsPageMarkup, 'from_type=policy'),
    'Announcement register links to its centered preview and the scoped acknowledgments list');
$request->setGlobal('get', ['q' => 'Unknown employee', 'from_status' => 'Published', 'from_branch' => (string) $subjectBranch, 'from_type' => 'policy']);
$receiptMarkup = html_entity_decode($announcementPage->receipts($company, $policyId)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($receiptMarkup, 'data-org-record-list="policy-acknowledgments"')
    && str_contains($receiptMarkup, 'No employees match this search.')
    && str_contains($receiptMarkup, 'Recorded acknowledgments</dt><dd>1')
    && str_contains($receiptMarkup, "announcements?status=Published&branch=$subjectBranch&type=policy"),
    'Acknowledgment search shows the policy total and keeps the register filters on the back link');

$switchCaseActor($workAccount);
$request->setGlobal('get', []);
$mySheet = new App\Modules\Work\Controllers\MyTimesheetsController();
$initWork($mySheet);
check(str_contains($mySheet->index()->getBody(), 'Log time'), 'Employees can open the timesheet form');
$submission = ['work_date' => '2026-05-06', 'minutes' => '90', 'description' => 'Synthetic work entry.', 'request_key' => bin2hex(random_bytes(16))];
$request->setMethod('POST');
$request->setHeader('X-HRM-Form', '1');
$request->setGlobal('post', $submission);
$sheetReply = $formFilter->after($request, $mySheet->submit());
$request->removeHeader('X-HRM-Form');
$request->setMethod('GET');
$sheetModel = new App\Modules\Work\Models\TimesheetModel($db);
$sheet = $sheetModel->byKey($subject, $submission['request_key']);
check($sheetReply->getStatusCode() === 200 && $sheet !== null, 'Shared AJAX submits the timesheet');
$sheetService = new App\Modules\Work\Services\Timesheets($db);
$sheetId = (int) $sheet['id'];
check($sheetService->submit($subject, (int) $workAccount->id, $submission, $now) === $sheetId, 'Timesheet replay keeps the original row');
$expectInputFailure(fn () => $sheetService->review($attendanceScope, null, (int) $workAccount->id, $sheetId, 'approved', 'Self approval test.'),
    'Employee cannot approve their own timesheet');
$expectInputFailure(fn () => $sheetService->review($attendanceScope, [$private], (int) $orgAdmin->id, $sheetId, 'approved', 'Outside branch.'),
    'Review is denied outside the authorized branch');
$sheetService->review($attendanceScope, [$subjectBranch], (int) $orgAdmin->id, $sheetId, 'approved', 'Checked the work summary.');
check($sheetModel->findInScope($attendanceScope, $sheetId)['status'] === 'approved', 'Independent review resolves the entry');
$expectInputFailure(fn () => $sheetService->submit($subject, (int) $workAccount->id,
    array_replace($submission, ['minutes' => '1440', 'request_key' => bin2hex(random_bytes(16))]), $now),
    'Combined active timesheets cannot exceed 24 hours for a day');

$certificates = new App\Modules\Payroll\Services\TaxCertificates($db);
$certificateModel = new App\Modules\Payroll\Models\TaxCertificateModel($db);
$certificates->file($subject, (int) $orgAdmin->id, 'BD', [
    'period_start' => '2024-07-01', 'period_end' => '2025-06-30', 'reference' => 'Synthetic certificate reference',
], $legacyPdf);
$certificateId = (int) $certificateModel->listFor($subject, false, 1)[0]['id'];
$certificateController = new App\Modules\Payroll\Controllers\TaxCertificatesController();
$initWork($certificateController);
check($certificateController->myFile($certificateId)->getStatusCode() === 404
    && $certificateModel->findFor($subject, $certificateId)['ciphertext'] !== $legacyPdf, 'Unreviewed certificates stay encrypted and private');
$expectInputFailure(fn () => $certificates->decide($subject, (int) $orgAdmin->id, $certificateId, 'published', 'Prepared this record.'),
    'The preparer cannot review their own tax certificate');
$certificates->decide($subject, (int) $taskManager->id, $certificateId, 'published', 'Verified synthetic document.');
$initWork($certificateController);
$certificateDownload = $certificateController->myFile($certificateId);
check($certificateDownload instanceof CodeIgniter\HTTP\DownloadResponse && $certificateDownload->getContentLength() === strlen($legacyPdf)
    && str_contains($certificateDownload->getHeaderLine('Cache-Control'), 'no-store'), 'Reviewed tax certificates are available privately to their owner');
$switchCaseActor($peerAccount);
$initWork($certificateController);
check($certificateController->myFile($certificateId)->getStatusCode() === 404, 'An unrelated employee cannot retrieve another certificate');
$clock = new DateTimeImmutable();
$reminders = new App\Modules\Communications\Services\WorkflowReminders($db);
check(in_array('Recently published tax certificates', array_column($reminders->forEmployee($subject, $clock), 'label'), true)
    && ! in_array('Recently published tax certificates', array_column($reminders->forEmployee($peer, $clock), 'label'), true),
    'Certificate publication triggers an in-app reminder visible only to its intended employee');
$upcoming = $reminders->attendance($subject, $clock, ['label' => 'Scheduled', 'startsAt' => $clock->getTimestamp() + 600, 'endsAt' => null]);
check(in_array('Your shift starts soon', array_column($upcoming, 'label'), true), 'Shift reminders begin ten minutes before the scheduled start');

$followups = new App\Modules\Attendance\Services\AttendanceFollowups($db);
check($followups->capture($company, $now->setTime(10, 55)) === 0 && $followups->capture($company, $now) > 0
    && $followups->capture($company, $now) === 0, 'The daily branch follow-up captures after 11:00 and safely replays');
$summary = (new App\Modules\Reports\Services\OrganizationOperationsOverview($db))->today($attendanceScope, [$subjectBranch], []);
check($summary['branchCount'] === 1, 'Daily attendance summaries respect authorized branches');

$switchCaseActor($users->findById($adminId));
require __DIR__ . '/smtp-smoke.php';
$tenantPlans = new App\Modules\Platform\Models\TenantDeliveryModel($db);
$profile = $tenantPlans->current($tenant);
$seatCount = $tenantPlans->activeSeats($tenant);
$plans = new App\Modules\Platform\Services\TenantDelivery($db);
$plans->save($tenant, [
    'revision' => $profile['revision'], 'plan_code' => 'TEST-COMPLETE', 'billing_cycle' => 'monthly', 'seat_limit' => $seatCount,
    'plan_controls' => '1', 'enforce_plan' => '1', 'plan_modules' => ['training'], 'reason' => 'Test fixture plan enforcement.',
]);
$deliveryPage = new App\Modules\Platform\Controllers\TenantDeliveryController();
$deliveryPage->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('get', ['tenant' => (string) $tenant]);
$deliveryMarkup = html_entity_decode($deliveryPage->index()->getBody());
check(str_contains($deliveryMarkup, 'id="tenant-plan-heading"') && str_contains($deliveryMarkup, 'TEST-COMPLETE')
    && str_contains($deliveryMarkup, "$seatCount / $seatCount") && str_contains($deliveryMarkup, 'data-status-tone="success">On')
    && str_contains($deliveryMarkup, 'id="tenant-notifications-heading"') && str_contains($deliveryMarkup, 'id="tenant-stripe-heading"')
    && str_contains($deliveryMarkup, 'href="#delivery-profile" data-editor-trigger')
    && str_contains($deliveryMarkup, 'id="delivery-profile" data-record-editor'),
    'Tenant Delivery shows the selected plan, notification channels, Stripe, and the shared editor');
$request->setGlobal('get', ['tenant' => (string) PHP_INT_MAX]);
check($deliveryPage->index()->getStatusCode() === 404, 'Tenant Delivery rejects an unknown tenant selection');
$deliveryPage->initController($request, service('response', null, false), service('logger'));
$savedPlan = $tenantPlans->current($tenant);
$request->setGlobal('post', [
    'revision' => (string) $savedPlan['revision'], 'plan_code' => 'TEST-COMPLETE', 'billing_cycle' => 'monthly',
    'seat_limit' => (string) $seatCount, 'plan_controls' => '1', 'enforce_plan' => '1', 'plan_modules' => ['training'],
    'channels' => ['email'], 'reason' => 'Verify the delivery profile editor.',
]);
$request->setMethod('POST')->setHeader('X-HRM-Form', '1');
$deliverySave = $formFilter->after($request, $deliveryPage->save($tenant));
$request->removeHeader('X-HRM-Form')->setMethod('GET');
$request->setGlobal('post', []);
$request->setGlobal('get', []);
check($deliverySave->getStatusCode() === 200
    && json_decode($deliverySave->getBody(), true)['location'] === site_url('admin/delivery') . '?tenant=' . $tenant
    && json_decode($tenantPlans->current($tenant)['channels'], true) === ['email'],
    'Tenant Delivery saves through shared AJAX and returns to the same tenant');
$entitlements = new App\Modules\Platform\Services\TenantEntitlements($db);
check($entitlements->availableModules($tenant) === ['training'], 'The enforced plan retains only selected modules');
$expectInputFailure(fn () => $admin->write(fn () => $entitlements->requireSeat($tenant)), 'The active seat cap blocks an additional seat');
$switchCaseActor($workAccount);
$newRouteRequest = static fn (string $route): CodeIgniter\HTTP\IncomingRequest => new CodeIgniter\HTTP\IncomingRequest(
    config('App'), new CodeIgniter\HTTP\SiteURI(config('App'), $route), null, new CodeIgniter\HTTP\UserAgent(),
);
$planFilter = new App\Modules\Platform\Filters\PlanModule();
check($planFilter->before($newRouteRequest('my-timesheets'), ['work'])->getStatusCode() === 403, 'The plan is enforced on direct self-service requests');
check($planFilter->before($newRouteRequest('my-training'), ['training']) === null, 'Allowed modules continue to the normal role and scope checks');
$switchCaseActor($orgAdmin);
check($planFilter->before($newRouteRequest("organization/$company/timesheets"), ['work'])->getStatusCode() === 403,
    'The plan also protects direct organization module routes');
$disabledModulesQueue = $teamInboxMarkup('timesheet');
check(! str_contains($disabledModulesQueue, 'value="timesheet"') && ! str_contains($disabledModulesQueue, 'value="expense"')
    && ! str_contains($disabledModulesQueue, 'value="field-duty"'), 'The approval inbox respects the active module plan');
$switchCaseActor($workAccount);
$disabledModulesHistory = $ownInboxMarkup('timesheet');
check(! str_contains($disabledModulesHistory, 'value="timesheet"') && ! str_contains($disabledModulesHistory, 'value="expense"')
    && ! str_contains($disabledModulesHistory, 'value="field-duty"'), 'Employee request history respects the active module plan');
$request->setGlobal('get', []);
$switchCaseActor($orgAdmin);
$completionMigration = new App\Database\Migrations\CompleteWorkspaceWorkflows(Config\Database::forge($db));
$completionMigration->up();
$certIndex = $db->getIndexData('hr_employee_tax_certificates')[$db->DBPrefix . 'tax_certificate_period_version'] ?? null;
check($certIndex !== null && $certIndex->type === 'UNIQUE'
    && $certIndex->fields === ['tenant_id', 'company_id', 'employee_id', 'country', 'period_start', 'period_end', 'version']
    && $certificateModel->findFor($subject, $certificateId, true) !== null,
    'The workspace migration can retry with the short MySQL-safe unique index and preserve existing records');
echo "Passed workflow reminders, policy receipts, milestone privacy, timesheets, encrypted certificates and tenant plan controls.\n";
