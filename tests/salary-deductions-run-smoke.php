<?php

declare(strict_types=1);

use App\Modules\Payroll\Controllers\EmployeePayrollController;
use App\Modules\Payroll\Controllers\PayrollStatutoryController;
use App\Modules\Payroll\Models\PayrollDraftRunModel;
use App\Modules\Payroll\Models\PayrollFinalRunModel;
use App\Modules\Payroll\Services\PayrollFinalRuns;
use App\Modules\Payroll\Services\PayrollRunSnapshot;

// Exercise the actual locked attendance, approved policies, shared form handlers and final run together.
$db->transBegin();
try {
    $switchCaseActor($orgAdmin);
    $settingsController = new PayrollStatutoryController();
    $salaryController = new EmployeePayrollController();
    $initWork($settingsController);
    $initWork($salaryController);
    $initWork($statutoryAmountController);
    $statutoryService->propose($attendanceScope, $reviewer, [
        'coverage' => 'configured', 'request_key' => bin2hex(random_bytes(16)),
    ] + $ptForm);
    $postSalaryForm = static function (array $input, callable $save) use ($request, $formFilter): void {
        $request->setMethod('POST')->setGlobal('post', $input);
        $request->setHeader('X-HRM-Form', '1');
        try {
            $result = $formFilter->after($request, $save());
            check($result->getStatusCode() === 200 && $result->hasHeader('X-HRM-CSRF')
                && isset(json_decode($result->getBody(), true)['location']), 'Salary deduction AJAX response');
        } finally {
            $request->removeHeader('X-HRM-Form');
            $request->setMethod('GET')->setGlobal('post', []);
        }
    };
    $salaryDefaults = [
        'effective_month' => $attendancePeriod, 'revision' => '0', 'reason' => 'Synthetic recurring amounts',
        'pt' => 'yes', 'pt_amount' => '200', 'pt_basis' => 'fixed', 'pf' => 'yes', 'esi' => 'yes',
        'deductions' => [
            'pf' => ['basis' => 'basic', 'value' => '10'],
            'esi' => ['basis' => 'gross', 'value' => '1.25'],
            'tds' => ['basis' => 'fixed', 'value' => '125'],
            'other' => ['basis' => 'fixed', 'value' => '50', 'name' => 'Synthetic canteen'],
            'pf_employer' => ['basis' => 'fixed', 'value' => '100'],
            'esi_employer' => ['basis' => 'gross', 'value' => '2.5'],
        ],
    ];
    $postSalaryForm($salaryDefaults, fn () => $settingsController->defaults($company));
    $salaryOverride = [
        'profile_id' => (string) $statSources['people'][$reconCandidate]['salary']['profile']['id'],
        'pt_amount' => '', 'deductions' => ['tds' => ['basis' => 'fixed', 'value' => '150.25']],
    ] + $salaryDefaults;
    $saveOverride = fn () => $salaryController->statutory($company, $subject);
    $postSalaryForm($salaryOverride, $saveOverride);
    $captureSalary = static function () use ($attendanceDrafts, $attendanceScope, $draftCompany, $reconMonth, $reviewer, $attendancePeriod, $db) {
        $preview = $attendanceDrafts->preview($attendanceScope, $draftCompany, $reconMonth);
        $draftId = $attendanceDrafts->capture($attendanceScope, $reviewer, $attendancePeriod,
            bin2hex(random_bytes(16)), $attendanceDrafts->hash($preview), 'Synthetic deduction check');
        return (new PayrollDraftRunModel($db))->record($attendanceScope, $draftId);
    };
    $salaryDraft = $captureSalary();
    $salaryPreview = $calcService->preview($attendanceScope, $draftCompany, $salaryDraft, $reviewer, $testNow);
    $salaryAmounts = static fn ($draft, $preview) => $statutoryTerms->amounts(
        $statutoryTerms->requirements($attendanceDrafts->read($draft), $preview, $subject),
        [], $preview['rows'][$reconCandidate]['totals']['beforeStatutory'],
    );
    $firstAmounts = $salaryAmounts($salaryDraft, $salaryPreview);
    check(array_column($firstAmounts, 'employee') === [88333, 34001, 20000, 15025]
        && $salaryPreview['totals']['beforeStatutory'] === 2700107,
        'Earned basic, bonus-inclusive gross, inherited PT, TDS override and one recurring deduction');
    $postSalaryForm(['revision' => '1', 'pt_amount' => '0', 'deductions' => [
        'pf' => ['basis' => 'fixed', 'value' => '900'],
    ] + $salaryOverride['deductions']] + $salaryOverride, $saveOverride);
    $expectInputFailure(fn () => $calcService->preview($attendanceScope, $draftCompany, $salaryDraft, $reviewer, $testNow),
        'An employee override makes the old draft stale');
    $zeroDraft = $captureSalary();
    $zeroPreview = $calcService->preview($attendanceScope, $draftCompany, $zeroDraft, $reviewer, $testNow);
    $overrides = $salaryAmounts($zeroDraft, $zeroPreview);
    check($overrides['pt']['employee'] === 0 && $overrides['pf']['employee'] === 90000,
        'Fixed employee EPF replaces the percentage default and explicit zero suppresses PT');
    $request->setGlobal('get', ['month' => $attendancePeriod]);
    $overridesPage = $salaryController->index($company, $subject)->getBody();
    check(str_contains($overridesPage, 'Organization default · 10.00% of earned basic')
        && str_contains($overridesPage, 'INR 900.00'), 'The employee editor distinguishes fixed pay deductions from defaults');
    $request->setGlobal('get', []);
    $postSalaryForm(['revision' => '2', 'deductions' => [
        'pf' => ['basis' => 'fixed', 'value' => ''],
    ] + $salaryOverride['deductions']] + $salaryOverride, $saveOverride);
    $freshDraft = $captureSalary();
    $freshId = (int) $freshDraft['id'];
    $salaryPreview = $calcService->preview($attendanceScope, $draftCompany, $freshDraft, $reviewer, $testNow);
    $freshCalc = $calcService->save($attendanceScope, $freshId, $reviewer, $calcService->fingerprint($salaryPreview),
        'Synthetic restored default', $testNow);
    $salaryEntry = $statutoryAmountController->employee($company, $freshId, $freshCalc, $subject)->getBody();
    foreach (['883.33', '340.01', '200.00', '150.25', '100.00', '680.02'] as $expected) {
        check(str_contains($salaryEntry, 'value="' . $expected . '"'), "Prefilled reconciliation amount $expected");
    }
    $postSalaryForm([
        'action' => 'submit', 'previous_id' => '0', 'request_key' => bin2hex(random_bytes(16)),
        'reference' => 'Synthetic salary reconciliation', 'submission_state' => 'review',
    ], fn () => $statutoryAmountController->change($company, $freshId, $freshCalc, $subject));
    $pending = $statutoryAmountModel->latest($attendanceScope, $freshCalc, $subject);
    check(($pending['state'] ?? '') === 'pending', 'Monthly deductions await statutory review');
    $statutoryReconciliation->decide($attendanceScope, $freshId, $freshCalc, $subject, $reconActor,
        ['action' => 'approved', 'entry_id' => (string) $pending['id'], 'reason' => 'Synthetic review'], $testNow);
    $runBuilder = new PayrollRunSnapshot($db);
    $salaryRun = $runBuilder->build($attendanceScope, $draftCompany, $freshId, $freshCalc, $reviewer, $testNow);
    $runs = new PayrollFinalRuns($db);
    $runId = $runs->submit($attendanceScope, $freshId, $freshCalc, $reviewer, bin2hex(random_bytes(16)),
        $runBuilder->fingerprint($salaryRun), 'Synthetic final submission', $testNow);
    $lockController = new App\Modules\Payroll\Controllers\PayrollFinalRunController();
    $initWork($lockController);
    $switchCaseActor($reconReviewer);
    $request->setGlobal('get', ['q' => 'no-match-for-this-filter']);
    $lockPage = $lockController->detail($company, $runId)->getBody();
    check(str_contains($lockPage, 'Select all employees (' . count($salaryRun['people']) . ')')
        && preg_match('/name="lock_selection" value="([a-f0-9]+)" required/', $lockPage, $selection)
        && $selection[1] === $runBuilder->fingerprint($salaryRun),
        'Select all binds the entire approved roster even when the filtered list is empty');
    $request->setGlobal('get', []);
    $submitLock = fn () => $lockController->change($company, $runId);
    $lockFields = ['action' => 'locked', 'reason' => 'Synthetic independent approval'];
    $postSalaryForm($lockFields, $submitLock);
    check((new PayrollFinalRunModel($db))->record($attendanceScope, $runId)['state'] === 'pending',
        'Unchecked Select all cannot lock a payroll run');
    $postSalaryForm($lockFields + ['lock_selection' => $selection[1]], $submitLock);
    check((new PayrollFinalRunModel($db))->record($attendanceScope, $runId)['state'] === 'locked',
        'The independent reviewer locks the selected run through shared AJAX');
    $lockedSalaryRun = $runBuilder->read((new PayrollFinalRunModel($db))->record($attendanceScope, $runId));
    check($lockedSalaryRun['people'][$subject]['money'] === [
        'gross' => 2720077, 'reimbursements' => 20055, 'deductions' => 40025,
        'statutory' => 157359, 'employer' => 78002, 'net' => 2542748,
    ], 'Locked payroll includes recurring and statutory deductions exactly once');
    $lockedPerson = (new App\Modules\Employees\Models\EmployeeModel($db))->requireInOrganization($attendanceScope, $subject);
    $lockedProfiles = (new App\Modules\Payroll\Models\EmployeePayrollProfileModel($db))->forEmployee($lockedPerson);
    $lockedProfile = array_column($lockedProfiles, null, 'id')[$salaryOverride['profile_id']];
    check((new App\Modules\Payroll\Services\SalaryCorrections($db))->restriction($lockedPerson, $lockedProfile) !== '',
        'Locked salary cannot be corrected in place');
    echo "Passed monthly salary deductions through final lock, net INR 25427.48.\n";
} finally {
    $db->transRollback();
    $switchCaseActor($reconReviewer);
    $request->setMethod('GET')->setGlobal('get', []);
}
