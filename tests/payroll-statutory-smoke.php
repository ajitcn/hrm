<?php

declare(strict_types=1);

$statutoryService = new App\Modules\Payroll\Services\PayrollStatutoryPolicies($db);
$statutoryModel = new App\Modules\Payroll\Models\PayrollStatutoryPolicyModel($db);
$statutoryController = new App\Modules\Payroll\Controllers\PayrollStatutoryController();
$statutoryPath = "organization/$company/payroll/statutory";
$statutoryForm = [
    'scheme' => 'pf', 'effective_month' => $attendancePeriod, 'coverage' => 'configured',
    'terms' => 'Synthetic terms for workflow verification', 'source_reference' => 'Synthetic source PF A',
    'employee_rate' => '1.2345', 'employer_rate' => '2.3456', 'wage_limit' => '780.90',
    'formula' => json_encode([
        'rounding' => 'paise', 'basis' => 'verified_wage',
        'examples' => [['month' => '2002-09', 'inputs' => ['wage' => '500.00'], 'employee' => '6.17', 'employer' => '11.73']],
    ], JSON_THROW_ON_ERROR),
    'request_key' => bin2hex(random_bytes(16)),
];
$switchCaseActor($orgAdmin);
$request->setMethod('GET');
$request->setGlobal('get', ['scheme' => 'pf']);
$initWork($statutoryController);
$settingsMarkup = $statutoryController->index($company)->getBody();
$indiaEditor = new App\Modules\Payroll\Services\PayrollStatutoryPresenter($statutoryPath, new DateTimeZone('Asia/Kolkata'));
$otherEditor = new App\Modules\Payroll\Services\PayrollStatutoryPresenter($statutoryPath, new DateTimeZone('Asia/Dhaka'), ['tds' => 'Employment income withholding']);
$templates = $indiaEditor->form([], null)['presets'];
check(str_contains($settingsMarkup, 'name="submission_state"') && str_contains($settingsMarkup, 'name="approval_reason"')
    && str_contains($settingsMarkup, 'data-india-presets=') && isset($templates['pf'], $templates['esi'], $templates['tds'])
    && ! isset($templates['pt']) && ! isset($templates['esi'][0]['wage_limit']) && $otherEditor->form([], null)['presets'] === [],
    'India templates are isolated from Bangladesh and do not assume a state or cap ESI wages');
check($indiaEditor->form([], ['scheme' => 'pf', 'coverage' => 'configured', 'effective_month' => '2026-12-01',
    'employee_rate_units' => 25000, 'source_reference' => 'Existing reference', 'terms' => 'Existing terms'])['presets'] === [],
    'A copied policy keeps its own terms');
check(str_contains($settingsMarkup, 'id="statutory-propose" data-record-editor')
    && str_contains($settingsMarkup, 'data-statutory-policy') && str_contains($settingsMarkup, '<details class="filter-panel">'),
    'Statutory policies use the standard settings layout, closed filters and centered editor');

$expectInputFailure(fn () => $statutoryService->propose($attendanceScope, $payrollAuthor, $statutoryForm),
    'Payroll input access alone cannot propose statutory terms');
$expectInputFailure(fn () => $statutoryService->propose($attendanceScope, $reviewer, array_replace($statutoryForm, ['employee_rate' => '100.0001'])),
    'Rates above one hundred percent are rejected');
$expectInputFailure(fn () => $statutoryService->propose($attendanceScope, $reviewer, array_replace($statutoryForm, ['wage_limit' => '1.001'])),
    'Wage limits use exact minor units');
$expectInputFailure(fn () => $statutoryService->propose($attendanceScope, $reviewer, array_replace($statutoryForm, [
    'formula' => str_replace('6.17', '6.18', $statutoryForm['formula']),
])), 'A policy formula must reproduce its checked examples');
$engine = new App\Modules\Payroll\Services\PayrollStatutoryFormula();
$taxRule = ['supported_through' => '100000.00', 'cess_percent' => '4', 'bands' => [
    ['to' => '1000.00', 'percent' => '0'], ['to' => null, 'percent' => '10'],
]];
$tdsInputs = ['taxable_income' => '2000.00', 'prior_withholding' => '4.00', 'payment_date' => '2002-09-30', 'remaining_payments' => 2];
$tdsRules = json_decode($engine->validate('tds', json_encode([
    'rounding' => 'paise', 'tax_year' => 2002, 'regimes' => ['synthetic' => $taxRule],
    'examples' => [['month' => '2002-09', 'inputs' => $tdsInputs + ['regime' => 'synthetic'], 'employee' => '50.00', 'employer' => '0']],
], JSON_THROW_ON_ERROR), ['coverage' => 'configured']), true, flags: JSON_THROW_ON_ERROR)['formula'];
$expectInputFailure(fn () => $engine->calculate('tds', $tdsRules, $tdsInputs, 0, '2002-09-01'),
    'Multiple TDS regimes require an employee regime selection');
check($engine->calculate('tds', $tdsRules, $tdsInputs + ['regime' => 'synthetic'], 0, '2002-09-01')['annualTax'] === 10400,
    'TDS uses the selected bands and cess before deducting prior withholding');
$esiRules = json_decode($engine->validate('esi', json_encode([
    'rounding' => 'rupee_up', 'basis' => 'verified_wage', 'employee_exempt_at_or_below' => '10.00',
    'examples' => [
        ['month' => '2002-09', 'inputs' => ['wage' => '500.00', 'daily_wage' => '10.00'], 'employee' => '0', 'employer' => '12'],
        ['month' => '2002-09', 'inputs' => ['wage' => '500.00', 'daily_wage' => '10.01'], 'employee' => '7', 'employer' => '12'],
    ],
], JSON_THROW_ON_ERROR), ['coverage' => 'configured', 'employee_rate_units' => 12345, 'employer_rate_units' => 23456, 'wage_limit_minor' => null]),
    true, flags: JSON_THROW_ON_ERROR)['formula'];
check($engine->calculate('esi', $esiRules, ['wage' => '500.00', 'daily_wage' => '10.00'], 0, '2002-09-01')['employer'] === 1200,
    'An ESI employee exemption leaves the employer contribution in place');
$ptRules = json_decode($engine->validate('pt', json_encode([
    'rounding' => 'paise', 'basis' => 'gross',
    'bands' => [['to' => '300.00', 'charge' => '0'], ['to' => null, 'charge' => '3.00', 'months' => ['12' => '4.00']]],
    'examples' => [['month' => '2002-12', 'inputs' => ['gross' => '333.33'], 'employee' => '4.00', 'employer' => '0']],
], JSON_THROW_ON_ERROR), ['coverage' => 'configured']), true, flags: JSON_THROW_ON_ERROR)['formula'];
check($engine->calculate('pt', $ptRules, [], 33333, '2002-11-01')['employee'] === 300,
    'Professional tax month overrides apply only in the configured month');
$otherScope = ['company_id' => $other, 'tenant_id' => $tenant];
$foreignBranch = (int) (new App\Modules\Organizations\Models\OrganizationReadModel($db))->branches($otherScope)[0]['id'];
$ptForm = [
    'scheme' => 'pt', 'effective_month' => $attendancePeriod, 'coverage' => 'not_applicable',
    'branch_id' => (string) $workEmployee['branch_id'], 'jurisdiction' => 'Synthetic test jurisdiction',
    'source_reference' => 'Synthetic source PT', 'terms' => 'Synthetic branch treatment only',
    'request_key' => bin2hex(random_bytes(16)),
];
$expectInputFailure(fn () => $statutoryService->propose($attendanceScope, $reviewer, array_replace($ptForm, ['branch_id' => (string) $foreignBranch])),
    'Professional tax rules cannot be attached to another company’s branch');

$request->setMethod('POST');
$request->setGlobal('post', $statutoryForm);
$request->setHeader('X-HRM-Form', '1');
$statutoryAjax = $formFilter->after($request, $statutoryController->propose($company));
$request->removeHeader('X-HRM-Form');
$pfRow = $statutoryModel->request($attendanceScope, $reviewer, $statutoryForm['request_key']);
$pfVersion = (int) $pfRow['id'];
check(json_decode($statutoryAjax->getBody(), true)['location'] === site_url("$statutoryPath/$pfVersion")
    && (int) $pfRow['employee_rate_units'] === 12345 && (int) $pfRow['employer_rate_units'] === 23456
    && (int) $pfRow['wage_limit_minor'] === 78090
    && $statutoryService->propose($attendanceScope, $reviewer, $statutoryForm) === $pfVersion,
    'Proposal AJAX submission preserves decimal inputs and replays the same proposal');
$expectInputFailure(fn () => $statutoryService->propose($attendanceScope, $reviewer, array_replace($statutoryForm, ['terms' => 'Changed terms'])),
    'Reusing a submission key with different terms is refused');
check(in_array('approved', $statutoryService->actions($pfRow, $reviewer, ['payroll_statutory_manage', 'payroll_statutory_review']), true)
    && ! in_array('approved', $statutoryService->actions($pfRow, $reviewer, ['payroll_statutory_manage']), true),
    'Organization admin can approve own policy only with review permission');
$expectInputFailure(fn () => $statutoryService->decide($otherScope, $reconActor, $pfVersion, 'approved', 'Foreign review'),
    'Approval is scoped to the authorized tenant and company');
check($statutoryModel->effective($attendanceScope, '2002-09-01', []) === [], 'Pending terms never become effective');

$pendingDuplicate = $statutoryService->propose($attendanceScope, $reviewer, array_replace($statutoryForm, [
    'source_reference' => 'Synthetic competing version', 'request_key' => bin2hex(random_bytes(16)),
]));
$switchCaseActor($reconReviewer);
$request->setMethod('GET');
$initWork($statutoryController);
check(str_contains($statutoryController->detail($company, $pfVersion)->getBody(), 'id="policy-approved" data-record-editor'),
    'A separate reviewer sees the approval editor and recorded terms');
$request->setMethod('POST');
$decisionReason = 'Synthetic payroll specialist review';
$request->setGlobal('post', ['decision' => 'approved', 'reason' => $decisionReason]);
$request->setHeader('X-HRM-Form', '1');
$decisionAjax = $formFilter->after($request, $statutoryController->decide($company, $pfVersion));
$request->removeHeader('X-HRM-Form');
$statutoryService->decide($attendanceScope, $reconActor, $pfVersion, 'approved', $decisionReason);
check(json_decode($decisionAjax->getBody(), true)['location'] === site_url("$statutoryPath/$pfVersion")
    && $statutoryModel->effective($attendanceScope, '2002-09-01', [])['pf:company']['id'] === $pfVersion
    && $statutoryModel->effective($attendanceScope, '2002-08-01', []) === [],
    'The approval takes effect in the chosen month and retries safely');
$expectInputFailure(fn () => $statutoryService->decide($attendanceScope, $reconActor, $pendingDuplicate, 'approved', $decisionReason),
    'Competing proposals cannot replace a version the reviewer has yet to review');
$statutoryService->decide($attendanceScope, $reconActor, $pendingDuplicate, 'returned', 'Use the approved basis');
$ptForm += ['submission_state' => 'approved', 'approval_reason' => $decisionReason];
$ptVersion = $statutoryService->propose($attendanceScope, $reviewer, $ptForm);
check($statutoryModel->record($attendanceScope, $ptVersion)['state'] === 'approved', 'HR may approve on policy submission');
$statutoryService->decide($attendanceScope, $reviewer, $ptVersion, 'approved', $decisionReason);
$selfDecision = $db->table('hr_admin_audit')->where($attendanceScope + [
    'subject_id' => $ptVersion, 'action' => 'payroll_statutory.approved',
])->get()->getRowArray();
check(json_decode($selfDecision['after_json'], true)['self_approved'], 'Statutory self-approval is audited');
require __DIR__ . '/professional-tax-smoke.php';
$esiVersion = $statutoryService->propose($attendanceScope, $reviewer, array_replace($statutoryForm, [
    'scheme' => 'esi', 'formula' => '', 'source_reference' => 'Synthetic source ESI pending', 'request_key' => bin2hex(random_bytes(16)),
]));
check(! isset($statutoryModel->effective($attendanceScope, '2002-09-01', [$foreignBranch])['pt:' . $workEmployee['branch_id']])
    && $statutoryModel->effective($attendanceScope, '2002-09-01', [(int) $workEmployee['branch_id']])['pt:' . $workEmployee['branch_id']]['id'] === $ptVersion,
    'Professional tax coverage is effective only in its authorized branch');
$policyAudit = $db->table('hr_admin_audit')->where($attendanceScope + ['subject_id' => $pfVersion, 'action' => 'payroll_statutory.approved'])->get()->getResultArray();
check(count($policyAudit) === 1 && ! str_contains($policyAudit[0]['after_json'], 'Synthetic'),
    'Approval retries leave one audit event and restricted policy text stays in the policy record');

$switchCaseActor($taskManager);
$initWork($statutoryController);
check($statutoryController->detail($company, $pfVersion)->getStatusCode() === 403, 'Branch team access cannot open statutory policy records');
$switchCaseActor($reconReviewer);
$request->setMethod('GET');
$request->setGlobal('get', []);
echo "Passed statutory policy scope, exact values, shared AJAX and separate version approval.\n";
