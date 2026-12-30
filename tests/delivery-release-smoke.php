<?php

declare(strict_types=1);

$corrections = new App\Modules\Payroll\Services\LoanCorrections($db);
$correctionRecords = new App\Modules\Payroll\Models\LoanCorrectionModel($db);
$testLoans = new App\Modules\Payroll\Models\SalaryLoanModel($db);
$testInstallments = new App\Modules\Payroll\Models\LoanInstallmentModel($db);
$revisedLoan = $loanService->record($attendanceScope, $office, $extensionOrgActor, array_replace($loanForm, [
    'reference' => 'SYNTHETIC-REVISED-LOAN',
]));
$oldLoan = $testLoans->record($attendanceScope, $revisedLoan);
$oldLine = (int) $testInstallments->forLoan($oldLoan)[0]['id'];
$proposal = [
    'correction' => 'reschedule', 'first_month' => $following, 'installment' => '400.00', 'request_key' => bin2hex(random_bytes(16)),
    'reference' => 'SYNTHETIC-SCHEDULE-REVIEW', 'reason' => 'Agreed revised installment.',
];
$correction = $corrections->submit($attendanceScope, $revisedLoan, $extensionPayActor, $proposal);
check($corrections->submit($attendanceScope, $revisedLoan, $extensionPayActor, $proposal) === $correction,
    'Loan corrections accept an exact replay without duplicating the proposal');
$expectInputFailure(fn () => $loanService->draft($attendanceScope, $revisedLoan, $oldLine, $extensionOrgActor, $extensionMonth),
    'A pending correction freezes new deductions on that loan');
$reviewForm = ['correction_id' => $correction, 'decision' => 'approved', 'reason' => 'Reconciled revised synthetic terms.'];
$expectInputFailure(fn () => $corrections->decide($attendanceScope, $revisedLoan, $extensionPayActor, $reviewForm),
    'A preparer cannot approve their own correction');
$corrections->decide($attendanceScope, $revisedLoan, $extensionOrgActor, $reviewForm);
$corrections->decide($attendanceScope, $revisedLoan, $extensionOrgActor, $reviewForm);
$successorId = (int) $correctionRecords->active($attendanceScope, $revisedLoan)['successor_loan_id'];
$successor = $testLoans->record($attendanceScope, $successorId);
check(array_map('intval', array_column($testInstallments->forLoan($successor), 'amount_minor')) === [40000, 40000, 15017],
    'A term correction schedules only the outstanding balance and keeps the old contract');
$expectInputFailure(fn () => $corrections->submit($attendanceScope, $loanId, $extensionPayActor, array_replace($proposal, [
    'reference' => 'SYNTHETIC-PENDING-RECOVERY', 'request_key' => bin2hex(random_bytes(16)),
])), 'An outstanding payroll recovery blocks a loan correction');
$payoff = [
    'correction' => 'payoff', 'confirmed_amount' => '950.16', 'effective_on' => $operationsToday,
    'request_key' => bin2hex(random_bytes(16)), 'reference' => 'SYNTHETIC-EARLY-PAYOFF', 'reason' => 'Recorded synthetic recovery.',
];
$expectInputFailure(fn () => $corrections->submit($attendanceScope, $successorId, $extensionPayActor, $payoff),
    'Early payoff requires the exact outstanding amount');
$payoffId = $corrections->submit($attendanceScope, $successorId, $extensionPayActor, array_replace($payoff, ['confirmed_amount' => '950.17']));
$corrections->decide($attendanceScope, $successorId, $extensionOrgActor, [
    'correction_id' => $payoffId, 'decision' => 'approved', 'reason' => 'Synthetic full payoff confirmed.',
]);
check($correctionRecords->active($attendanceScope, $successorId)['state'] === 'approved',
    'An independently approved payoff closes remaining recovery on the successor');
$writtenOffLoan = $loanService->record($attendanceScope, $office, $extensionOrgActor, array_replace($loanForm, [
    'reference' => 'SYNTHETIC-WRITE-OFF-LOAN',
]));
$writeOffId = $corrections->submit($attendanceScope, $writtenOffLoan, $extensionPayActor, [
    'correction' => 'write_off', 'effective_on' => $operationsToday, 'request_key' => bin2hex(random_bytes(16)),
    'reference' => 'SYNTHETIC-APPROVED-WRITE-OFF', 'reason' => 'Approved synthetic balance write-off.',
]);
$corrections->decide($attendanceScope, $writtenOffLoan, $extensionOrgActor, [
    'correction_id' => $writeOffId, 'decision' => 'approved', 'reason' => 'Synthetic write-off verified.',
]);
$writeOff = $correctionRecords->active($attendanceScope, $writtenOffLoan);
check($writeOff['state'] === 'approved' && (int) $writeOff['outstanding_minor'] === 95017 && $writeOff['successor_loan_id'] === null,
    'An approved write-off records the exact retired amount without generating a new schedule');

$exitCalculator = new App\Modules\Payroll\Services\ExitComponentCalculator();
$exitCalculation = $exitCalculator->calculate(['leave' => ['units' => '2.50', 'rate' => '100.01']]);
check($exitCalculation['leave'] === ['units_hundredths' => 250, 'rate_minor' => 10001, 'amount_minor' => 25003],
    'Exit calculation preserves verified units and rounds a half minor unit up');
$expectInputFailure(fn () => $exitCalculator->calculate(['leave' => ['units' => '2.50']]), 'A calculated exit component requires both units and rate');

$stripe = new App\Modules\Platform\Services\StripeSubscriptions($db);
$stripeModel = new App\Modules\Platform\Models\StripeSubscriptionModel($db);
$switchCaseActor($users->findById($adminId));
$stripe->link($tenant, ['subscription_id' => 'sub_HrmFixture', 'reason' => 'Synthetic Stripe synchronization.'], false);
$clock = time();
$secret = 'whsec_HrmFixture';
$stripePayload = static function (string $id, string $status, int $created, bool $live = false): string {
    return json_encode([
        'id' => $id, 'type' => 'customer.subscription.updated', 'created' => $created, 'livemode' => $live,
        'data' => ['object' => ['id' => 'sub_HrmFixture', 'object' => 'subscription', 'status' => $status]],
    ], JSON_THROW_ON_ERROR);
};
$signed = static fn (string $body, int $time): string => 't=' . $time . ',v1=' . hash_hmac('sha256', "$time.$body", $secret);
$latestEvent = $stripePayload('evt_HrmLatest', 'active', $clock - 5);
$expectInputFailure(fn () => $stripe->receive($latestEvent . ' ', $signed($latestEvent, $clock), $secret, false, $clock),
    'Stripe verifies the original bytes before decoding the event');
$expectInputFailure(fn () => $stripe->receive($latestEvent, $signed($latestEvent, $clock - 301), $secret, false, $clock),
    'Stripe rejects expired signatures');
$wrongMode = $stripePayload('evt_HrmWrongMode', 'canceled', $clock - 4, true);
$expectInputFailure(fn () => $stripe->receive($wrongMode, $signed($wrongMode, $clock), $secret, false, $clock),
    'Stripe test ingestion rejects live event data');
$stripe->receive($latestEvent, $signed($latestEvent, $clock), $secret, false, $clock);
$stripe->receive($latestEvent, $signed($latestEvent, $clock), $secret, false, $clock);
$oldEvent = $stripePayload('evt_HrmOld', 'incomplete', $clock - 15);
$stripe->receive($oldEvent, $signed($oldEvent, $clock), $secret, false, $clock);
$differentSubscription = str_replace('sub_HrmFixture', 'sub_hrmfixture', $stripePayload('evt_DifferentSubscription', 'canceled', $clock - 1));
$stripe->receive($differentSubscription, $signed($differentSubscription, $clock), $secret, false, $clock);
$connectedEvent = str_replace('{"id":', '{"account":"acct_DifferentAccount","id":', $stripePayload('evt_ConnectedAccount', 'canceled', $clock - 1));
$stripe->receive($connectedEvent, $signed($connectedEvent, $clock), $secret, false, $clock);
check($stripeModel->current($tenant, false)['status'] === 'active' && $stripeModel->current($tenant, true) === null
    && $db->table('hr_stripe_subscription_events')->where('tenant_id', $tenant)->countAllResults() === 2,
    'Stripe keeps status from the latest matching account and subscription event');
$envLinks = 'billing.stripeCheckoutLinks';
$_ENV[$envLinks] = json_encode([$tenant => 'https://buy.stripe.com/test_HrmFixture'], JSON_THROW_ON_ERROR);
try {
    check(App\Modules\Platform\Services\StripeSubscriptions::checkoutLink($tenant, false) === 'https://buy.stripe.com/test_HrmFixture'
        && App\Modules\Platform\Services\StripeSubscriptions::checkoutLink($tenant, true) === null
        && App\Modules\Platform\Services\StripeSubscriptions::checkoutLink($tenant + 1, false) === null,
        'Checkout links are limited to the configured tenant and Stripe mode');
} finally {
    unset($_ENV[$envLinks]);
}

$deliveryStripeConfig = [
    'billing.stripeEnabled' => 'true', 'billing.stripeMode' => 'test', 'billing.stripeWebhookSecret' => $secret,
];
$previousStripeConfig = array_intersect_key($_ENV, $deliveryStripeConfig);
$_ENV = array_replace($_ENV, $deliveryStripeConfig);
try {
    $billingPage = new App\Modules\Platform\Controllers\TenantDeliveryController();
    $billingPage->initController($request, service('response', null, false), service('logger'));
    $request->setGlobal('get', ['tenant' => (string) $tenant]);
    $linkedBilling = html_entity_decode($billingPage->index()->getBody());
    check(str_contains($linkedBilling, 'Open Stripe Dashboard') && str_contains($linkedBilling, 'data-status-tone="success">Active')
        && ! str_contains($linkedBilling, 'id="stripe-link"'), 'Tenant Delivery shows the linked test subscription and its active status');

    $_ENV['billing.stripeMode'] = 'live';
    $_ENV[$envLinks] = json_encode([$tenant => 'https://buy.stripe.com/HrmFixture'], JSON_THROW_ON_ERROR);
    $unlinkedBilling = html_entity_decode($billingPage->index()->getBody());
    check(str_contains($unlinkedBilling, 'id="stripe-link" data-record-editor')
        && str_contains($unlinkedBilling, 'href="#stripe-link" data-editor-trigger')
        && str_contains($unlinkedBilling, 'Open Stripe Checkout')
        && str_contains($unlinkedBilling, 'class="action-popup-menu"'),
        'Tenant Delivery groups link and checkout actions when a subscription can be linked');
} finally {
    $_ENV = array_replace(array_diff_key($_ENV, $deliveryStripeConfig, [$envLinks => true]), $previousStripeConfig);
    $request->setGlobal('get', []);
}

$notifier = new App\Modules\Communications\Services\AnnouncementDelivery($db);
$transport = new class extends App\Modules\Communications\Services\AnnouncementTransport {
    public array $received = [];

    public function configured(string $channel): bool
    {
        return $channel === 'email';
    }

    public function send(string $channel, string $destination): bool
    {
        $this->received[] = [$channel, $destination];
        return true;
    }
};
$announcement = (new App\Modules\Communications\Models\AnnouncementModel($db))->existing($attendanceScope, $orgActor, $noticeKey);
$noticeId = (int) $announcement['id'];
$switchCaseActor($workAccount);
$notifications = new App\Modules\Communications\Controllers\MyNotificationsController();
$initWork($notifications);
$request->setMethod('POST');
$request->setGlobal('post', ['email' => '1']);
$request->setHeader('X-HRM-Form', '1');
$notificationResponse = $formFilter->after($request, $notifications->delivery());
$request->removeHeader('X-HRM-Form');
check($notificationResponse->getStatusCode() === 200 && $notifier->forAnnouncement($company, $noticeId, false, $transport)['eligible'] === 1
    && $transport->received === [], 'The shared AJAX consent form enables a dry-run recipient without sending');
$request->setMethod('GET');
$request->setGlobal('get', ['status' => 'Read']);
$request->setHeader('Accept-Language', 'bn-BD,bn;q=0.9');
session()->set('workspace_language', 'hi');
$initWork($notifications);
$noticeMarkup = $notifications->index()->getBody();
preg_match('/name="hrm-form-feedback" content="([^"]+)"/', $noticeMarkup, $encodedFormFeedback);
$formFeedback = json_decode(html_entity_decode($encodedFormFeedback[1] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
check(str_contains($noticeMarkup, 'Announcements')
    && str_contains($noticeMarkup, 'data-reference-language="hi">Hindi')
    && str_contains($noticeMarkup, 'value="Read" selected')
    && ($formFeedback['unreachable'] ?? '') === 'The server could not be reached. Try again.',
    'The language tag and browser language leave inbox labels, filters and shared form feedback in English');
$request->removeHeader('Accept-Language');
session()->remove('workspace_language');
$initWork($notifications);
$request->setGlobal('get', []);
$expectInputFailure(fn () => $notifier->forAnnouncement($company, $noticeId, true, $transport), 'Outbound delivery is disabled by default');
$envKey = 'notifications.outboundEnabled';
$_ENV[$envKey] = 'true';
try {
    check($notifier->forAnnouncement($company, $noticeId, true, $transport)['accepted'] === 1
        && $notifier->forAnnouncement($company, $noticeId, true, $transport)['eligible'] === 0
        && $transport->received === [['email', $workAccount->email]], 'Delivery reserves once and rechecks opt-in and recipient scope');
    $ambiguousTransport = new class extends App\Modules\Communications\Services\AnnouncementTransport {
        public int $calls = 0;

        public function configured(string $channel): bool
        {
            return $channel === 'email';
        }

        public function send(string $channel, string $destination): bool
        {
            $this->calls++;
            throw new RuntimeException('Synthetic transport timed out after accepting the request.');
        }
    };
    $ambiguousKey = bin2hex(random_bytes(16));
    $notices->publish($attendanceScope, $office['timezone'], $orgActor, [
        'title' => 'Synthetic transport failure', 'message' => 'Test unresolved delivery state.',
        'branch_id' => $workBranch, 'request_key' => $ambiguousKey,
    ]);
    $ambiguousNotice = (int) $noticeModel->existing($attendanceScope, $orgActor, $ambiguousKey)['id'];
    $firstAttempt = $notifier->forAnnouncement($company, $ambiguousNotice, true, $ambiguousTransport);
    $repeatAttempt = $notifier->forAnnouncement($company, $ambiguousNotice, true, $ambiguousTransport);
    check($firstAttempt['attempts']['review'] === 1 && $repeatAttempt['attempts']['review'] === 1 && $ambiguousTransport->calls === 1,
        'An ambiguous provider attempt stays visible and a repeat delivery command does not resend it');
} finally {
    unset($_ENV[$envKey]);
}
$notifier->preferences($workActor, []);
$request->setMethod('GET');
$switchCaseActor($orgAdmin);
echo "Passed loan corrections, exit component rounding, signed Stripe event tracking and consent-based notification delivery.\n";

$db->table('hr_companies')->where(['id' => $company, 'tenant_id' => $tenant])->update(['country' => 'BD', 'currency' => 'BDT']);
$bdCompany = (new App\Modules\Organizations\Models\OrganizationReadModel($db))->activeCompany($company, $tenant);
$bdPeriod = '2003-02';
$bdNow = new DateTimeImmutable('2003-03-15T12:00:00Z');
$bdMonth = App\Modules\Payroll\Services\PayrollPreparation::month($bdPeriod, new DateTimeZone($bdCompany['timezone']));
$salaryProfiles->save($workEmployee, $reviewer, 'BDT', [
    'salary_month' => $bdPeriod, 'monthly_salary' => '30000.00', 'basic' => '15000.00', 'housing' => '10000.00',
    'other' => '5000.00', 'reason' => 'Synthetic Bangladesh payroll salary.',
]);
$bdSource = $attendanceDrafts->preview($attendanceScope, $bdCompany, $bdMonth);
$bdDraft = $attendanceDrafts->capture(
    $attendanceScope, $reviewer, $bdPeriod, bin2hex(random_bytes(16)), $attendanceDrafts->hash($bdSource), 'Synthetic Bangladesh gross draft.',
);
$reconciliation->workflow($attendanceScope, $bdDraft, $reviewer, 'open', 0, 'Review Bangladesh attendance.', $bdNow);
foreach ($bdSource['people'] as $candidate => $person) {
    $reconciliation->changeLine($attendanceScope, $bdDraft, $candidate, $reviewer, [
        'action' => 'submit', 'cycle' => '1', 'revision' => '0',
        'mode' => $candidate === $reconCandidate ? 'include' : 'exclude', 'fill' => 'paid',
        'reason' => 'Synthetic classified days.',
    ]);
    $reconciliation->changeLine($attendanceScope, $bdDraft, $candidate, $reconActor, $approval);
}
$reconciliation->workflow($attendanceScope, $bdDraft, $reconActor, 'lock', 1, 'Lock Bangladesh attendance.', $bdNow);
$bdDraftRecord = (new App\Modules\Payroll\Models\PayrollDraftRunModel($db))->record($attendanceScope, $bdDraft);
$bdPreview = $calcService->preview($attendanceScope, $bdCompany, $bdDraftRecord, $reviewer, $bdNow);
$bdCalculation = $calcService->save($attendanceScope, $bdDraft, $reviewer, $calcService->fingerprint($bdPreview), 'Synthetic BDT earnings.', $bdNow);
$bdService = new App\Modules\Payroll\Services\BangladeshPayroll($db);
$bdForm = [
    'taxable' => '30000.00', 'withholding' => '549.07', 'policy_reference' => 'BD-FIXTURE-V1',
    'evidence_reference' => 'TEST-WORKPAPER-01', 'request_key' => bin2hex(random_bytes(16)), 'previous_id' => '0',
];
$bdService->change($attendanceScope, $bdDraft, $bdCalculation, $subject, $reviewer, $bdForm, $bdNow);
$bdService->change($attendanceScope, $bdDraft, $bdCalculation, $subject, $reviewer, $bdForm, $bdNow);
$expectInputFailure(fn () => $bdService->reconciliationRegister($attendanceScope, $bdDraft, $bdCalculation, $reviewer, $bdNow),
    'A Bangladesh export blocks a pending withholding workpaper');
$bdModel = new App\Modules\Payroll\Models\BangladeshPayrollModel($db);
$bdEntry = $bdModel->latest($attendanceScope, $bdCalculation, $subject);
$bdDecision = ['entry_id' => $bdEntry['id'], 'decision' => 'approved', 'reason' => 'Independently reviewed synthetic withholding.'];
$expectInputFailure(fn () => $bdService->change($attendanceScope, $bdDraft, $bdCalculation, $subject, $reviewer, $bdDecision, $bdNow),
    'A Bangladesh workpaper requires independent approval');
$bdService->change($attendanceScope, $bdDraft, $bdCalculation, $subject, $reconActor, $bdDecision, $bdNow);
$expectedNet = $bdPreview['rows'][$reconCandidate]['totals']['beforeStatutory'] - 54907;
$bdController = new App\Modules\Payroll\Controllers\BangladeshPayrollController();
$initWork($bdController);
$bdDetail = $bdController->index($company, $bdDraft, $bdCalculation, $subject);
check(count($bdModel->history($attendanceScope, $bdCalculation, $subject)) === 1
    && $bdModel->latest($attendanceScope, $bdCalculation, $subject)['state'] === 'approved'
    && (int) $bdEntry['projected_net_minor'] === $expectedNet && str_contains($bdDetail->getBody(), 'BDT 549.07'),
    'A BDT gross draft reaches an independently reviewed, rendered workpaper with an exact projected balance');
$bdExport = new App\Modules\Payroll\Controllers\BangladeshPayrollExportController();
$initWork($bdExport);
$register = $bdExport->download($company, $bdDraft, $bdCalculation);
check($register instanceof CodeIgniter\HTTP\DownloadResponse && $register->getContentLength() > 0,
    'Finance can download the current independently approved Bangladesh reconciliation register');
$expectInputFailure(fn () => $bdService->reconciliationRegister($attendanceScope, $bdDraft, $bdCalculation, $reconActor, $bdNow),
    'Workpaper review access alone is insufficient to export a payroll register');
$bdService->change($attendanceScope, $bdDraft, $bdCalculation, $subject, $reconActor, [
    'entry_id' => $bdEntry['id'], 'decision' => 'voided', 'reason' => 'Synthetic correction requested.',
], $bdNow);
check($bdExport->download($company, $bdDraft, $bdCalculation)->getStatusCode() === 409,
    'A voided workpaper is excluded from any subsequent payroll register export');
echo "Passed Bangladesh BDT gross calculation, withholding workpaper, independent review and restricted reconciliation export.\n";

$expectInputFailure(fn () => $snapshots->build($attendanceScope, $bdCompany, $bdDraft, $bdCalculation, $reviewer, $bdNow),
    'A legacy manual Bangladesh workpaper cannot release payroll without a captured approved policy');
$bdTaxInputs = ['payment_date' => '2003-03-10', 'taxable_income' => '30000.00', 'prior_withholding' => '400.00', 'remaining_payments' => '4'];
$bdPolicy = $statutoryService->propose($attendanceScope, $reviewer, [
    'scheme' => 'tds', 'effective_month' => $bdPeriod, 'coverage' => 'configured',
    'source_reference' => 'Synthetic Bangladesh test rule', 'terms' => 'Synthetic terms for a reproducible arithmetic test.',
    'request_key' => bin2hex(random_bytes(16)),
    'formula' => json_encode([
        'tax_year' => 2002, 'tax_year_start_month' => 7, 'rounding' => 'paise', 'supported_through' => '100000.00', 'cess_percent' => '0',
        'bands' => [['to' => '10000.00', 'percent' => '0'], ['to' => null, 'percent' => '10']],
        'examples' => [['month' => $bdPeriod, 'inputs' => $bdTaxInputs, 'employee' => '400.00', 'employer' => '0.00']],
    ], JSON_THROW_ON_ERROR),
]);
$expectInputFailure(fn () => $statutoryService->decide($attendanceScope, $payrollAuthor, $bdPolicy, 'approved', 'Unauthorized approval attempt.'),
    'Bangladesh tax policy requires organization statutory review access');
$statutoryService->decide($attendanceScope, $reconActor, $bdPolicy, 'approved', 'Checked synthetic calculation evidence.');
$bdCurrent = $attendanceDrafts->preview($attendanceScope, $bdCompany, $bdMonth);
$bdCurrentDraft = $attendanceDrafts->capture(
    $attendanceScope, $reviewer, $bdPeriod, bin2hex(random_bytes(16)), $attendanceDrafts->hash($bdCurrent), 'Apply reviewed Bangladesh policy.',
);
$bdCurrentRow = (new App\Modules\Payroll\Models\PayrollDraftRunModel($db))->record($attendanceScope, $bdCurrentDraft);
$bdCurrentPreview = $calcService->preview($attendanceScope, $bdCompany, $bdCurrentRow, $reviewer, $bdNow);
$bdCurrentCalculation = $calcService->save(
    $attendanceScope, $bdCurrentDraft, $reviewer, $calcService->fingerprint($bdCurrentPreview), 'Current synthetic Bangladesh calculation.', $bdNow,
);
$bdAutomatic = $bdTaxInputs + [
    'method' => 'calculated', 'taxable' => '30000.00', 'evidence_reference' => 'TEST-BD-AUTO-1',
    'request_key' => bin2hex(random_bytes(16)), 'previous_id' => '0',
];
$bdService->change($attendanceScope, $bdCurrentDraft, $bdCurrentCalculation, $subject, $reviewer, $bdAutomatic, $bdNow);
$bdCurrentEntry = $bdModel->latest($attendanceScope, $bdCurrentCalculation, $subject);
$bdService->change($attendanceScope, $bdCurrentDraft, $bdCurrentCalculation, $subject, $reconActor, [
    'entry_id' => $bdCurrentEntry['id'], 'decision' => 'approved', 'reason' => 'Separately reconciled the approved formula.',
], $bdNow);
$bdFinal = $snapshots->build($attendanceScope, $bdCompany, $bdCurrentDraft, $bdCurrentCalculation, $reviewer, $bdNow);
check($bdFinal['totals']['statutory'] === 40000 && $bdFinal['totals']['net'] === 2960000
    && $bdFinal['people'][$subject]['statutoryLines']['tds']['policyId'] === $bdPolicy,
    'A reviewed Bangladesh policy produces exact BDT figures from independently calculated fixture amounts');
$bdRun = $finalRuns->submit($attendanceScope, $bdCurrentDraft, $bdCurrentCalculation, $reviewer, bin2hex(random_bytes(16)),
    $snapshots->fingerprint($bdFinal), 'Synthetic Bangladesh final run.', $bdNow);
$finalRuns->change($attendanceScope, $bdRun, $reconActor, 'locked', ['reason' => 'Verified BDT final sources.',
    'lock_selection' => $snapshots->fingerprint($bdFinal)], $bdNow);
$expectInputFailure(fn () => $bdService->change($attendanceScope, $bdCurrentDraft, $bdCurrentCalculation, $subject, $reconActor, [
    'entry_id' => $bdCurrentEntry['id'], 'decision' => 'voided', 'reason' => 'Trying to change locked payroll.',
], $bdNow), 'A locked Bangladesh run preserves its underlying approval');

$bdBankKey = bin2hex(random_bytes(16));
$bdBankLayout = json_encode([
    'filename' => 'bd-review-{run}.csv', 'delimiter' => 'comma', 'line_ending' => 'CRLF', 'encoding' => 'ASCII',
    'quoting' => 'none', 'header' => false, 'date_format' => 'Y-m-d',
    'columns' => [['field' => 'account_number'], ['field' => 'routing_code'], ['field' => 'amount']],
], JSON_THROW_ON_ERROR);
$bankFiles->propose($attendanceScope, $reviewer, 'Synthetic BDT file', 'Synthetic approved bank specification', $bdBankLayout, $bdBankKey);
$bdLayoutId = (int) $bankLayouts->byRequest($attendanceScope, $reviewer, $bdBankKey)['id'];
$bankFiles->decide($attendanceScope, $reconActor, $bdLayoutId, 'approved', 'Compared with the synthetic bank layout.');
$privateService = new App\Modules\Employees\Services\EmployeeSensitiveRecords($db);
$privateRecords = new App\Modules\Employees\Models\EmployeeSensitiveRecordModel($db);
$bdBankRevision = (int) ($privateRecords->findForOwner($workEmployee, false, 'bank')['revision'] ?? 0);
$privateService->save($workEmployee, false, 'bank', $reviewer, $bdBankRevision, [
    'reason' => 'correction', 'bank_name' => 'Synthetic Bangladesh bank', 'account_number' => '0000123456', 'routing_code' => '012345678',
]);
$bankFiles->generate($attendanceScope, $reviewer, $bdRun, $bdLayoutId, '2003-03-10', '', bin2hex(random_bytes(16)));
check($bankFiles->download($attendanceScope, $reviewer, $bdRun)['body'] === "0000123456,012345678,29600.00\r\n",
    'The approved Bangladesh bank layout preserves leading zeros and reconciles byte for byte to the locked total');
$finalRuns->change($attendanceScope, $bdRun, $reviewer, 'settle', [
    'paid_on' => '2003-03-10', 'amount' => '29600.00', 'reference' => 'BD-SYNTHETIC-PAYMENT', 'reason' => 'Verified external test payment.',
], $bdNow);
$bdIdentityRevision = (int) ($privateRecords->findForOwner($workEmployee, false, 'identity')['revision'] ?? 0);
$privateService->save($workEmployee, false, 'identity', $reviewer, $bdIdentityRevision, ['reason' => 'correction', 'etin' => '000000000001']);
$bdFilings = new App\Modules\Payroll\Services\PayrollFilingReports($db);
$bdFiling = $bdFilings->prepare($attendanceScope, $bdCompany, 'tds', '2003-03', 0);
check($bdFiling['employee'] === 40000 && $bdFiling['rows'] === 1 && $bdFiling['missingIdentifiers'] === 0 && $bdFiling['runs'] === [$bdRun],
    'The Bangladesh filing reconciles to settled BDT runs in the actual payment month and excludes the settled INR runs');
$bdFilings->record($attendanceScope, $reviewer, 'tds', '2003-03', 0, [
    'state' => 'submitted', 'reference' => 'BD-SYNTHETIC-FILING', 'note' => 'Synthetic submission reference.',
    'report_hash' => $bdFiling['hash'], 'previous_id' => '0',
]);
echo "Passed Bangladesh policy approval, statutory calculation, final lock, bank bytes, settlement and filing evidence.\n";

$employeesPage = new App\Modules\Employees\Controllers\EmployeesController();
$switchCaseActor($orgAdmin);
foreach (['hi' => 'Hindi', 'bn' => 'Bengali'] as $language => $label) {
    session()->set('workspace_language', $language);
    $initWork($employeesPage);
    $employeeMarkup = $employeesPage->index($company)->getBody();
    check(str_contains($employeeMarkup, 'data-reference-language="' . $language . '">' . $label)
        && str_contains($employeeMarkup, 'value="' . $language . '" selected')
        && str_contains($employeeMarkup, '<html lang="en">')
        && str_contains($employeeMarkup, 'Add employee')
        && lang('Validation.required', ['field' => 'email']) === 'The email field is required.',
        'Reference tags keep the employee workspace and standard validation in English');
}
session()->remove('workspace_language');
$initWork($employeesPage);
echo "Passed reference language tags, English workspace labels and standard validation.\n";
