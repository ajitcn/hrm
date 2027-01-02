<?php

declare(strict_types=1);

// The payroll attendance fixture provides an actual approved lock with 26.5 payable days in September.
$salaryProfiles = new App\Modules\Payroll\Services\EmployeePayrollProfiles($db);
$salaryProfiles->save($workEmployee, $reviewer, 'INR', [
    'salary_month' => $attendancePeriod, 'monthly_salary' => '30000.03', 'basic' => '10000.01', 'housing' => '10000.01',
    'other' => '10000.01', 'reason' => 'Synthetic payroll calculation salary', 'pf' => 'yes', 'esi' => 'yes', 'pt' => 'no',
]);
$approvedBonus = $inputService->create($attendanceScope, $payrollAuthor, array_replace($inputForm, [
    'month' => $attendancePeriod, 'reference' => 'CALC-FIXTURE-BONUS', 'request_key' => bin2hex(random_bytes(16)),
    'amount' => '700.75', 'category' => 'bonus',
]));
$approvedReimbursement = $inputService->create($attendanceScope, $payrollAuthor, array_replace($inputForm, [
    'month' => $attendancePeriod, 'reference' => 'CALC-FIXTURE-REFUND', 'request_key' => bin2hex(random_bytes(16)),
    'amount' => '200.55', 'category' => 'reimbursement',
]));
foreach ([$approvedBonus, $approvedReimbursement] as $inputId) {
    $inputService->change($attendanceScope, $payrollAuthor, $inputId, ['action' => 'submit', 'revision' => '1']);
    $inputService->change($attendanceScope, $reviewer, $inputId, ['action' => 'approve', 'revision' => '2', 'action_reason' => 'Verified synthetic input']);
}
require __DIR__ . '/payroll-deductions-smoke.php';
require __DIR__ . '/payroll-statutory-smoke.php';
$calcSources = $attendanceDrafts->preview($attendanceScope, $draftCompany, $reconMonth);
$calcDraftId = $attendanceDrafts->capture(
    $attendanceScope, $reviewer, $attendancePeriod, bin2hex(random_bytes(16)), $attendanceDrafts->hash($calcSources), 'Updated salary and variable inputs',
);
$calcDraft = (new App\Modules\Payroll\Models\PayrollDraftRunModel($db))->record($attendanceScope, $calcDraftId);
$calcService = new App\Modules\Payroll\Services\PayrollDraftCalculations($db);
$calcModel = new App\Modules\Payroll\Models\PayrollDraftCalculationModel($db);
$calculator = new App\Modules\Payroll\Services\PayrollGrossCalculator();
$calcPreview = $calcService->preview($attendanceScope, $draftCompany, $calcDraft, $reconActor, $testNow);
$calcRow = $calcPreview['rows'][$reconCandidate];
check($calcPreview['attendanceDraftId'] === $reconDraftId && $calcPreview['draftId'] === $calcDraftId
    && $calcRow['payableUnits'] === 53 && $calcPreview['denominator'] === 60
    && $calcRow['totals'] === [
        'fixed' => 2650002, 'variable' => 70075, 'gross' => 2720077, 'reimbursements' => 20055,
        'deductions' => 35025, 'beforeStatutory' => 2705107,
    ]
    && array_column(array_filter($calcRow['lines'], static fn (array $line): bool => $line['kind'] === 'deduction'), 'advanceId') === [$advanceId]
    && array_column(array_slice($calcRow['lines'], 0, 3), 'amount') === [883334, 883334, 883334]
    && $calcPreview['counts']['calculated'] === 1 && $calcPreview['counts']['blocked'] === 0
    && $calcPreview['counts']['excluded'] === count($reconSources['people']) - 1,
    'Calculation carries a compatible lock forward and deducts approved amounts separately from gross earnings');

$person = $calcSources['people'][$reconCandidate];
$dayProof = $payload['lines'][$reconCandidate];
$halfRounding = $calculator->calculate([
    $reconCandidate => ['salary' => [
        'id' => 1, 'month' => '2002-09-01', 'amount' => 3, 'currency' => 'INR',
        'profile' => ['id' => 1, 'components' => ['basic' => 1, 'housing' => 1, 'other' => 1]],
    ], 'oneTime' => []] + $person,
], [
    $reconCandidate => (new App\Modules\Payroll\Services\PayrollAttendanceDays())->allocation(
        $reconMonth, false, ['mode' => 'include', 'fill' => 'outside', 'days' => array_fill(1, 15, 'paid')],
    ),
], $reconMonth, 'INR');
check($halfRounding['totals']['gross'] === 3, 'An exact half-minor-unit per component is rounded up before summing');
$withMonthly = $person;
$withMonthly['salary']['profile']['deductions']['other'] = ['basis' => 'gross', 'value' => 100, 'name' => 'Canteen'];
$allocated = (new App\Modules\Payroll\Services\PayrollAttendanceDays())->allocation(
    $reconMonth, false, ['mode' => 'include', 'fill' => 'outside', 'days' => array_fill(1, 15, 'paid')],
);
$monthly = $calculator->calculate([$reconCandidate => $withMonthly], [$reconCandidate => $allocated], $reconMonth, 'INR');
$monthlyRow = $monthly['rows'][$reconCandidate];
$monthlyLines = array_values(array_filter($monthlyRow['lines'], static fn ($line) => ($line['sourceType'] ?? '') === 'salary_deduction'));
check(count($monthlyLines) === 1 && $monthlyLines[0]['amount'] === intdiv($monthlyRow['totals']['gross'] + 50, 100)
    && $monthlyRow['state'] === 'calculated', 'Other deduction uses earned gross once, excluding reimbursements');
$withMonthly['salary']['profile']['deductions']['other'] = ['basis' => 'fixed', 'value' => 99999999, 'name' => 'Canteen'];
check($calculator->calculate([$reconCandidate => $withMonthly], [$reconCandidate => $allocated], $reconMonth, 'INR')['counts']['blocked'] === 1,
    'Recurring deduction cannot overdraw the employee balance');
$missingSalary = $calculator->calculate([$reconCandidate => ['salary' => null] + $person], [$reconCandidate => $dayProof], $reconMonth, 'INR');
check($missingSalary['rows'][$reconCandidate]['state'] === 'blocked', 'A payable employee requires an effective salary structure');
$pending = $person;
$pending['oneTime'][0]['state'] = 'pending';
$unresolved = $calculator->calculate([$reconCandidate => $pending], [$reconCandidate => $dayProof], $reconMonth, 'INR');
check($unresolved['rows'][$reconCandidate]['state'] === 'blocked', 'An unresolved one-time line is flagged and never counted as earned');
$exclusion = $calculator->calculate([$reconCandidate => $person], [
    $reconCandidate => ['day_codes' => null, 'eligible_units' => 0, 'leave_units' => 0, 'absence_units' => 0, 'payable_units' => 0],
], $reconMonth, 'INR');
check($exclusion['rows'][$reconCandidate]['state'] === 'blocked', 'An approved input on an excluded employee requires a decision');
$negative = $person;
$negative['oneTime'][] = [
    'id' => 900, 'revision' => 3, 'category' => 'deduction', 'state' => 'approved',
    'reference' => 'EXCESSIVE-DEDUCTION', 'currency' => 'INR', 'amount' => 3000000,
];
$negativePreview = $calculator->calculate([$reconCandidate => $negative], [$reconCandidate => $dayProof], $reconMonth, 'INR');
check($negativePreview['rows'][$reconCandidate]['state'] === 'blocked'
    && $negativePreview['rows'][$reconCandidate]['totals']['beforeStatutory'] < 0
    && App\Modules\Payroll\Services\EmployeePayrollProfilePresenter::decimal(-5) === '-0.05',
    'A negative draft balance requires review and signed amounts display correctly');

$calcController = new App\Modules\Payroll\Controllers\PayrollDraftCalculationController();
$request->setGlobal('get', []);
$initWork($calcController);
$previewMarkup = $calcController->index($company, $calcDraftId)->getBody();
check(str_contains($previewMarkup, 'INR 27200.77') && str_contains($previewMarkup, 'INR 200.55')
    && str_contains($previewMarkup, 'INR 350.25') && str_contains($previewMarkup, 'INR 27051.07')
    && str_contains($previewMarkup, 'id="save-earnings-draft" data-record-editor'),
    'The calculated preview shows exact amounts and the centered shared-AJAX editor');
$previewNavigation = html_entity_decode($previewMarkup, ENT_QUOTES | ENT_HTML5, 'UTF-8');
check(str_contains($previewNavigation, 'aria-label="Payroll run steps"')
    && str_contains($previewNavigation, 'aria-current="step">Calculation')
    && str_contains($previewNavigation, "/payroll/drafts/$reconDraftId/attendance?version=" . $calcPreview['attendanceVersion']),
    'Calculation identifies its step and links to the attendance version used by the preview');
check($calcPreview['statutory']['pf:company']['id'] === $pfVersion
    && $calcPreview['statutory']['pt:' . $workEmployee['branch_id']]['id'] === $ptVersion
    && ! isset($calcPreview['statutory']['esi:company'])
    && str_contains($previewMarkup, 'Synthetic source PF A') && str_contains($previewMarkup, 'Awaiting approval')
    && str_contains($previewMarkup, 'Missing approved policy'),
    'The draft captures only approved statutory versions and shows pending or missing policies');
$fingerprint = $calcService->fingerprint($calcPreview);
$request->setMethod('POST');
$request->setGlobal('post', ['source_hash' => $fingerprint, 'reason' => 'Synthetic earnings reconciliation']);
$request->setHeader('X-HRM-Form', '1');
$calculationAjax = $formFilter->after($request, $calcController->save($company, $calcDraftId));
$savedLocation = json_decode($calculationAjax->getBody(), true)['location'];
$request->setGlobal('post', ['source_hash' => $fingerprint, 'reason' => 'Synthetic earnings reconciliation', 'next' => 'review']);
$forwardAjax = $formFilter->after($request, $calcController->save($company, $calcDraftId));
$request->removeHeader('X-HRM-Form');
$savedCalculation = $calcModel->forSources($attendanceScope, $calcDraftId, $calcPreview['attendanceId'], $calcPreview['formula']);
$calcId = (int) $savedCalculation['id'];
check(json_decode($forwardAjax->getBody(), true)['location'] === site_url("organization/$company/payroll/drafts/$calcDraftId/calculation/$calcId/statutory"),
    'Save and review opens statutory amounts for the same calculation');
check($savedLocation === site_url("organization/$company/payroll/drafts/$calcDraftId/calculation/$calcId")
    && $calcService->save($attendanceScope, $calcDraftId, $reconActor, $fingerprint, 'Retry of the same input versions', $testNow) === $calcId
    && count($calcModel->history($attendanceScope, $calcDraftId, 0)) === 1,
    'Saving with the same draft, attendance lock and formula is idempotent');

$guideService = new App\Modules\Payroll\Services\PayrollWorkflow($db);
$payPeriod = substr($calcPreview['month'], 0, 7);
$progress = $guideService->progress($draftCompany, ['employees', 'payroll_inputs', 'attendance', 'leave'], $payPeriod);
check((int) $progress['calculation'] === $calcId, 'The guide finds the calculation for the current draft and attendance lock');
$summaryService = new App\Modules\Payroll\Services\PayrollPaySummary($db);
$payReport = $summaryService->report($attendanceScope, $calcPreview['month'], $progress, null, '');
check($payReport['branches'] && $payReport['totals']['Before statutory'] === $payReport['counts']['Before statutory']
    && ! isset($payReport['totals']['Net pay']), 'Saved branch report retains pre-statutory labels');
check(isset($payReport['counts']['Before statutory']) && ! isset($payReport['counts']['Net pay'])
    && in_array('27051.07', array_column(array_column($payReport['collection']['rows'], 'cells'), 6), true),
    'A saved calculation reports the original pre-statutory balance without projecting net pay');
check($summaryService->report($attendanceScope, $calcPreview['month'], $progress, null, 'no-match-synthetic-payroll')['collection']['rows'] === [],
    'Payroll summary totals and rows honor the employee search');
unset($progress, $payReport, $guideService, $summaryService);

$scheduledPlans = new App\Modules\Employees\Models\EmployeeDeductionPlanModel($db);
$planService = new App\Modules\Employees\Services\EmployeeDeductionPlan($db);
$planAdmin = new App\Modules\Organizations\Services\Administration($db);
$planScope = ['employee_id' => $subject] + $attendanceScope;
$schedule = $planScope + [
    'first_month' => '2002-08-01', 'months' => 3, 'currency' => 'INR', 'created_at' => '2002-07-01T00:00:00Z',
];
$scheduledId = (int) $scheduledPlans->insert($schedule + [
    'label' => 'Synthetic schedule', 'amount_minor' => 12987, 'percentage_basis_points' => 1000, 'salary_basis_minor' => 129870,
]);
$linkedScheduleId = (int) $scheduledPlans->insert($schedule + ['label' => 'Synthetic legacy installment', 'amount_minor' => 10025]);
$legacyLink = new App\Modules\Payroll\Models\PayrollDeductionPlanInputModel($db);
$legacyLink->insert($planScope + [
    'input_id' => $deductionId, 'plan_id' => $linkedScheduleId, 'month_start' => '2002-09-01',
    'authorization_reference' => 'Synthetic preexisting input',
]);
$draftOnly = $attendanceDrafts->preview($attendanceScope, $draftCompany, $reconMonth);
check(! isset($draftOnly['people'][$reconCandidate]['planDeductions']), 'Draft plans do not generate payroll deductions');
foreach ([$scheduledId, $linkedScheduleId, $legacyPlanId] as $planId) {
    $planService->changeStatus($planAdmin, $reviewer, $planScope, $draftCompany, $planId, 'approved');
}
$scheduledSources = $attendanceDrafts->preview($attendanceScope, $draftCompany, $reconMonth);
$installments = $scheduledSources['people'][$reconCandidate]['planDeductions'];
$planningBefore = $draftOnly['people'][$reconCandidate]['draftDeductions']['INR']['count'];
$planningAfter = $scheduledSources['people'][$reconCandidate]['draftDeductions']['INR']['count'] ?? 0;
check(count($installments) === 1 && $installments[0]['id'] === $scheduledId && $installments[0]['amount'] === 12987
    && $scheduledSources['people'][$reconCandidate]['oneTime'] === $person['oneTime']
    && $planningAfter === $planningBefore - 3,
    'Approved plans supply one saved installment per month without duplicating either an approved or voided legacy input');
$queryPlans = new App\Modules\Payroll\Models\PayrollPreparationModel($db);
$monthTz = new DateTimeZone($draftCompany['timezone']);
$forMonth = static function (string $month, ?int $branch = null) use ($queryPlans, $attendanceScope, $monthTz): array {
    $start = new DateTimeImmutable($month, $monthTz);
    $cutoff = $start->modify('+1 month')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    return array_map('intval', array_column($queryPlans->approvedDeductionPlans($attendanceScope, $branch, $month, $cutoff), 'id'));
};
check(! in_array($scheduledId, $forMonth('2002-07-01'), true)
    && in_array($scheduledId, $forMonth('2002-08-01', (int) $workEmployee['branch_id']), true)
    && ! in_array($scheduledId, $forMonth('2002-08-01', 0), true)
    && in_array($scheduledId, $forMonth('2002-10-01'), true)
    && ! in_array($scheduledId, $forMonth('2002-11-01'), true)
    && $queryPlans->approvedDeductionPlans(array_replace($attendanceScope, ['company_id' => 0]), null, '2002-09-01', '2002-10-01T00:00:00Z') === [],
    'Schedule boundaries are inclusive and the source query enforces company and branch scope');
try {
    $calcService->preview($attendanceScope, $draftCompany, $calcDraft, $reconActor, $testNow);
    check(false, 'Plan approval must invalidate a previously captured draft');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'Approved deduction plans changed'), 'Plan changes require a fresh payroll draft');
}
$scheduledDraftId = $attendanceDrafts->capture(
    $attendanceScope, $reviewer, $attendancePeriod, bin2hex(random_bytes(16)),
    $attendanceDrafts->hash($scheduledSources), 'Capture the approved synthetic plan',
);
$scheduledDraft = (new App\Modules\Payroll\Models\PayrollDraftRunModel($db))->record($attendanceScope, $scheduledDraftId);
$scheduledPreview = $calcService->preview($attendanceScope, $draftCompany, $scheduledDraft, $reconActor, $testNow);
$scheduledRow = $scheduledPreview['rows'][$reconCandidate];
$scheduledLines = array_values(array_filter($scheduledRow['lines'],
    static fn (array $line): bool => ($line['sourceType'] ?? null) === 'deduction_plan'));
check($scheduledPreview['formula'] === App\Modules\Payroll\Services\PayrollGrossCalculator::SCHEDULED_DEDUCTION_VERSION
    && $scheduledRow['totals']['gross'] === $calcRow['totals']['gross']
    && $scheduledRow['totals']['deductions'] === $calcRow['totals']['deductions'] + 12987
    && $scheduledRow['totals']['beforeStatutory'] === $calcRow['totals']['beforeStatutory'] - 12987
    && count($scheduledLines) === 1 && $scheduledLines[0]['sourceId'] === $scheduledId && $scheduledLines[0]['amount'] === 12987,
    'The calculation applies the exact saved amount without a new monthly input or approval');
$planOnly = ['oneTime' => [], 'planDeductions' => $installments] + $person;
$excludedPlan = $calculator->calculate([$reconCandidate => $planOnly], [
    $reconCandidate => ['day_codes' => null, 'eligible_units' => 0, 'leave_units' => 0, 'absence_units' => 0, 'payable_units' => 0],
], $reconMonth, 'INR')['rows'][$reconCandidate];
$planOnly['planDeductions'][0]['amount'] = 3000000;
$excessivePlan = $calculator->calculate([$reconCandidate => $planOnly], [$reconCandidate => $dayProof], $reconMonth, 'INR')['rows'][$reconCandidate];
check($excludedPlan['state'] === 'excluded' && $excludedPlan['lines'] === []
    && $excessivePlan['state'] === 'blocked' && $excessivePlan['totals']['beforeStatutory'] < 0,
    'Scheduled deductions respect attendance exclusion and the negative payroll balance guard');
$scheduledHash = $calcService->fingerprint($scheduledPreview);
$scheduledCalcId = $calcService->save(
    $attendanceScope, $scheduledDraftId, $reconActor, $scheduledHash, 'Save the synthetic scheduled deduction', $testNow,
);
$planService->changeStatus($planAdmin, $reviewer, $planScope, $draftCompany, $scheduledId, 'closed');
$previousCalculation = $calcModel->record($attendanceScope, $calcDraftId, $calcId);
check($calcService->save($attendanceScope, $scheduledDraftId, $reconActor, $scheduledHash, 'Retry after closing the plan', $testNow) === $scheduledCalcId
    && $calcService->read($previousCalculation)['totals'] === $calcPreview['totals'],
    'Closing a plan preserves historical installments and does not alter an earlier saved calculation');

// Restore the downstream reconciliation fixture and test the local cancellation-month boundary.
$scheduledPlans->updateLifecycle($planScope, $scheduledId, ['cancelled_at' => '2002-08-31T20:00:00Z', 'closed_at' => null]);
$draftCompanyZone = new DateTimeZone($draftCompany['timezone']);
$cancelledMonth = (new DateTimeImmutable('2002-08-31T20:00:00Z'))->setTimezone($draftCompanyZone)->format('Y-m-01');
check(! in_array($scheduledId, $forMonth($cancelledMonth), true)
    && ! in_array($scheduledId, $forMonth('2002-09-01'), true),
    'Cancellation stops scheduled deductions in the company payroll month and later');

$pfReplacement = $statutoryService->propose($attendanceScope, $reviewer, array_replace($statutoryForm, [
    'source_reference' => 'Synthetic source PF revision', 'request_key' => bin2hex(random_bytes(16)),
]));
$statutoryService->decide($attendanceScope, $reconActor, $pfReplacement, 'approved', 'Synthetic revised source checked');
check($statutoryModel->effective($attendanceScope, '2002-09-01', [])['pf:company']['id'] === $pfReplacement
    && (int) $statutoryModel->record($attendanceScope, $pfReplacement)['replaces_id'] === $pfVersion,
    'A separately approved replacement retains the old policy ID');
try {
    $calcService->preview($attendanceScope, $draftCompany, $calcDraft, $reconActor, $testNow);
    check(false, 'A draft with superseded statutory terms cannot be recalculated');
} catch (DomainException $error) {
    check(str_contains($error->getMessage(), 'Approved statutory policy versions changed'), 'Statutory source change requires a fresh payroll draft');
}
$request->setMethod('GET');
$originalMarkup = $calcController->detail($company, $calcDraftId, $calcId)->getBody();
check(str_contains($originalMarkup, 'Synthetic source PF A') && ! str_contains($originalMarkup, 'Synthetic source PF revision')
    && ! str_contains($originalMarkup, 'Awaiting approval'),
    'The saved calculation retains its approved version and does not pick up live pending proposals');

require __DIR__ . '/payroll-statutory-reconciliation-smoke.php';

$inputService->change($attendanceScope, $reviewer, $approvedBonus, ['action' => 'void', 'revision' => '3', 'action_reason' => 'Synthetic changed calculation source']);
$expectInputFailure(fn () => $calcService->preview($attendanceScope, $draftCompany, $calcDraft, $reconActor, $testNow),
    'Changes to approved payroll inputs invalidate an earlier draft preview');
$expectInputFailure(fn () => $statDecide($newStatEntry, 'voided'), 'The reconciliation cannot change approved effects after a source becomes stale');
$recordedCalculation = $calcModel->record($attendanceScope, $calcDraftId, $calcId);
$savedCalc = $calcService->read($recordedCalculation);
check($savedCalc['totals']['gross'] === 2720077 && $savedCalc['totals']['reimbursements'] === 20055
    && $savedCalc['totals']['deductions'] === 35025 && $savedCalc['totals']['beforeStatutory'] === 2705107,
    'The saved calculation keeps its amounts after later source changes');
$legacyDraftCalculation = $savedCalc;
$legacyDraftCalculation['formula'] = 'calendar-days-half-up-1';
unset($legacyDraftCalculation['totals']['deductions'], $legacyDraftCalculation['totals']['beforeStatutory'], $legacyDraftCalculation['statutory']);
foreach ($legacyDraftCalculation['rows'] as &$legacyRow) {
    unset($legacyRow['totals']['deductions'], $legacyRow['totals']['beforeStatutory']);
    $legacyRow['lines'] = array_values(array_filter($legacyRow['lines'], static fn (array $line): bool => $line['kind'] !== 'deduction'));
}
unset($legacyRow);
$legacyId = (int) $calcModel->insert(
    $attendanceScope + array_intersect_key($recordedCalculation, array_flip(['draft_id', 'attendance_event_id', 'prepared_by', 'reason', 'recorded_at'])) + [
        'formula_version' => $legacyDraftCalculation['formula'],
        'source_hash' => $calcService->fingerprint($legacyDraftCalculation),
        'snapshot' => json_encode($legacyDraftCalculation, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
    ],
);
$request->setMethod('GET');
$legacyPage = $calcController->detail($company, $calcDraftId, $legacyId)->getBody();
check(str_contains($legacyPage, 'INR 27200.77') && ! str_contains($legacyPage, 'Balance before statutory deductions'),
    'A version-one calculation keeps its original amounts and columns');
$inputService->change($attendanceScope, $reviewer, $recoveryId, [
    'action' => 'void', 'revision' => '3', 'action_reason' => 'Replace synthetic recovery schedule',
]);
$inputService->change($attendanceScope, $reviewer, $otherInstallment, $approveRecovery);
check($recoveryModel->approvedRecoveryTotals($workEmployee) === [$advanceId => 30000],
    'Voiding an approval releases its reservation for a later installment');
$db->table('hr_attendance_sessions')->where($scopeEmployee + ['id' => $reconTap])->update(['out_utc' => '2002-09-05T12:40:00Z']);
$expectInputFailure(fn () => $calcService->preview($attendanceScope, $draftCompany, $calcDraft, $reconActor, $testNow),
    'Calculation refuses attendance evidence changed after lock');
$db->table('hr_attendance_sessions')->where($scopeEmployee + ['id' => $reconTap])->update(['out_utc' => '2002-09-05T12:35:00Z']);
$switchCaseActor($taskManager);
$initWork($calcController);
check($calcController->index($company, $calcDraftId)->getStatusCode() === 403, 'Branch team access cannot reveal draft payroll calculation');
$switchCaseActor($reconReviewer);
$request->setGlobal('get', []);
echo "Passed draft payroll calculation, exact component rounding, reimbursement separation, saved sources and scope.\n";
