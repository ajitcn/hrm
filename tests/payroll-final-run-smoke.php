<?php

declare(strict_types=1);

// Preserve the established attendance fixtures for the remaining checks of older payroll stages.
$db->transBegin();
try {
    $finalRuns = new App\Modules\Payroll\Services\PayrollFinalRuns($db);
    $snapshots = new App\Modules\Payroll\Services\PayrollRunSnapshot($db);
    $finalModel = new App\Modules\Payroll\Models\PayrollFinalRunModel($db);
    $finalController = new App\Modules\Payroll\Controllers\PayrollFinalRunController();
    $registerController = new App\Modules\Payroll\Controllers\PayrollRegisterController();
    $printedController = new App\Modules\Payroll\Controllers\GeneratedPayslipController();
    $finalPath = "organization/$company/payroll/final";
    $buildFinal = fn (): array => $snapshots->build($attendanceScope, $draftCompany, $statDraftId, $statCalcId, $reviewer, $testNow);
    $finalSnapshot = $buildFinal();
    check($finalSnapshot['totals']['net'] === 2680369 && $finalSnapshot['totals']['employer'] === 22133
        && $finalSnapshot['people'][$subject]['statutoryId'] === $newStatEntry,
        'Final preview uses approved statutory amounts and the precise statutory revision');

    $switchCaseActor($orgAdmin);
    $request->setMethod('GET');
    $initWork($finalController);
    $proposalHtml = $finalController->proposal($company, $statDraftId, $statCalcId)->getBody();
    check(str_contains($proposalHtml, 'id="submit-final-payroll" data-record-editor')
        && str_contains($proposalHtml, 'aria-current="step">Review &amp; lock')
        && str_contains($proposalHtml, 'class="payroll-checks"'),
        'Final payroll uses the centered submission editor');
    $finalForm = ['key' => bin2hex(random_bytes(16)), 'source_hash' => $snapshots->fingerprint($finalSnapshot), 'reason' => 'Synthetic payroll reviewed'];
    $request->setMethod('POST');
    $request->setGlobal('post', $finalForm);
    $request->setHeader('X-HRM-Form', '1');
    $finalAjax = $formFilter->after($request, $finalController->submit($company, $statDraftId, $statCalcId));
    $request->removeHeader('X-HRM-Form');
    $run = $finalModel->request($attendanceScope, $reviewer, $finalForm['key']);
    $firstId = (int) $run['id'];
    $summaryPage = new App\Modules\Payroll\Controllers\PayrollPreparationController();
    $initWork($summaryPage);
    $request->setMethod('GET')->setGlobal('get', ['month' => substr($finalSnapshot['month'], 0, 7), 'view' => 'summary']);
    $pendingPay = $summaryPage->index($company)->getBody();
    check(str_contains($pendingPay, 'Awaiting separate approval') && str_contains($pendingPay, 'INR 26803.69')
        && str_contains($pendingPay, 'Unpaid days') && ! str_contains($pendingPay, 'Continue to Pay &amp; slips'),
        'A pending payroll shows the verified proposed net amount without enabling settlement');
    $request->setGlobal('get', []);
    $request->setMethod('POST');
    check(json_decode($finalAjax->getBody(), true)['location'] === site_url("$finalPath/$firstId")
        && $finalRuns->submit($attendanceScope, $statDraftId, $statCalcId, $reviewer, $finalForm['key'], $finalForm['source_hash'], $finalForm['reason'], $testNow) === $firstId,
        'Final AJAX submission and replay identify the same pending run');
    $expectInputFailure(fn () => $finalRuns->submit(
        $attendanceScope, $statDraftId, $statCalcId, $reviewer, bin2hex(random_bytes(16)), $finalForm['source_hash'], $finalForm['reason'], $testNow,
    ), 'A company month cannot have two active final runs');
    $approveFinal = ['reason' => 'Synthetic independent final review', 'lock_selection' => $finalForm['source_hash']];
    $expectInputFailure(fn () => $finalRuns->change($attendanceScope, $firstId, $reviewer, 'locked', $approveFinal, $testNow),
        'A final run preparer cannot lock their own submission');
    $expectInputFailure(fn () => $finalRuns->change($otherScope, $firstId, $reconActor, 'locked', $approveFinal, $testNow),
        'Final payroll mutation requires the correct company scope');
    $statDecide($newStatEntry, 'voided');
    $expectInputFailure(fn () => $finalRuns->change($attendanceScope, $firstId, $reconActor, 'locked', $approveFinal, $testNow),
        'Approval fails when a captured statutory approval has become stale');
    $finalRuns->change($attendanceScope, $firstId, $reconActor, 'returned', ['reason' => 'Reconcile changed statutory review'], $testNow);
    $newApproval = $statSubmit(array_replace($statForm, ['previous_id' => (string) $newStatEntry, 'request_key' => bin2hex(random_bytes(16))]));
    $statDecide($newApproval, 'approved');
    $freshFinal = $buildFinal();
    $id = $finalRuns->submit($attendanceScope, $statDraftId, $statCalcId, $reviewer, bin2hex(random_bytes(16)), $snapshots->fingerprint($freshFinal),
        'Synthetic payroll resubmission', $testNow);
    $expectInputFailure(fn () => $finalRuns->change($attendanceScope, $id, $reconActor, 'locked',
        ['lock_selection' => ''] + $approveFinal, $testNow), 'Lock requires selection of the displayed run');
    $approveFinal['lock_selection'] = $snapshots->fingerprint($freshFinal);
    $finalRuns->change($attendanceScope, $id, $reconActor, 'locked', $approveFinal, $testNow);
    $finalRuns->change($attendanceScope, $id, $reconActor, 'locked', $approveFinal, $testNow);
    $request->setMethod('GET')->setGlobal('get', ['month' => substr($finalSnapshot['month'], 0, 7), 'view' => 'summary']);
    $lockedPay = $summaryPage->index($company)->getBody();
    check(str_contains($lockedPay, 'Continue to Pay &amp; slips') && str_contains($lockedPay, 'Locked')
        && str_contains($lockedPay, 'Net pay'), 'The locked payroll links to the existing payment and payslip page');
    $lockedInputPage = new App\Modules\Payroll\Controllers\PayrollInputController();
    $initWork($lockedInputPage);
    $lockedInputs = $lockedInputPage->index($company)->getBody();
    check(str_contains($lockedInputs, 'Payroll locked.') && ! str_contains($lockedInputs, 'id="new-payroll-input"')
        && ! str_contains($lockedInputs, 'no other eligible employee records'),
        'Locked payroll inputs keep their history without an unusable creation form');
    $request->setGlobal('get', []);
    $request->setMethod('POST');
    $lockedRun = $finalModel->record($attendanceScope, $id);
    $deliveryPeriod = $lockedRun['month_start'];
    $deliveryCounts = $finalModel->registerCounts($attendanceScope, $deliveryPeriod);
    check($deliveryCounts['unreconciled'] === 1 && $deliveryCounts['unpublished'] === 1
        && count($finalModel->register($attendanceScope, 'unpublished', $deliveryPeriod, 0)) === 1
        && $finalModel->register(['tenant_id' => $attendanceScope['tenant_id'], 'company_id' => 999999], 'unpublished', $deliveryPeriod, 0) === [],
        'Delivery queues count only locked runs in the selected company and month');
    $request->setMethod('GET')->setGlobal('get', ['state' => 'unreconciled', 'month' => substr($deliveryPeriod, 0, 7)]);
    $initWork($finalController);
    $deliveryHtml = html_entity_decode($finalController->index($company)->getBody(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    check(str_contains($deliveryHtml, 'INR 26803.69'), 'Payroll history shows verified run net pay');
    check(str_contains($deliveryHtml, '#delivery-settle') && str_contains($deliveryHtml, '#delivery-publish')
        && str_contains($deliveryHtml, 'Payment not recorded'), 'Locked runs link to both delivery tasks');
    $request->setMethod('POST')->setGlobal('get', []);
    $lockedSalary = (new App\Modules\Payroll\Models\PayrollPreparationModel($db))
        ->salaries($attendanceScope, null, $attendancePeriod . '-01')[$workEmployee['id']];
    try {
        (new App\Modules\Payroll\Services\PayrollApplicability($db))->save($attendanceScope, $reviewer, [
            'revision' => '0', 'profile_id' => (string) $lockedSalary['profile_id'], 'effective_month' => $attendancePeriod,
            'pf' => 'no', 'esi' => 'yes', 'pt' => 'no', 'reason' => 'Test locked month protection',
        ], $workEmployee);
        throw new LogicException('Locked coverage changed');
    } catch (DomainException $error) {
        check(str_contains($error->getMessage(), 'locked payroll'), 'Final payroll blocks statutory changes to a locked month');
    }
    check($lockedRun['state'] === 'locked' && $snapshots->read($lockedRun) === $freshFinal
        && (new App\Modules\Payroll\Models\PayrollFinalEmployeeModel($db))->contains($attendanceScope, $id, $subject),
        'Final approval freezes the verified run and indexes its exact employee roster');
    check($inputService->periodLocked($workEmployee, $freshFinal['month']) && $sheetModel->hasFiledPayslip($attendanceScope, $freshFinal['month']),
        'Final lock protects the payroll input and attendance mutation paths');
    $expectInputFailure(fn () => $statDecide($newApproval, 'voided'), 'Final lock protects the approved statutory reconciliation');
    $expectInputFailure(fn () => (new App\Modules\Employees\Services\EmployeeSalary($db))->record(
        $admin, $reviewer, $attendanceScope + ['employee_id' => $subject], 'INR', ['salary_month' => '2002-08', 'monthly_salary' => '100.00'],
    ), 'New salary versions cannot be backdated through the employee’s final payroll lock');

    $workAccount = $users->findById((int) $workEmployee['user_id']);
    $switchCaseActor($workAccount);
    $request->setMethod('GET');
    $initWork($printedController);
    check($printedController->mine($id)->getStatusCode() === 404, 'Employees cannot open unpublished generated payslips');
    $finalRuns->change($attendanceScope, $id, $reviewer, 'publish', ['reason' => 'Synthetic release authorization'], $testNow);
    check($finalModel->register($attendanceScope, 'unpublished', $deliveryPeriod, 0) === []
        && count($finalModel->register($attendanceScope, 'published', $deliveryPeriod, 0)) === 1
        && $finalModel->registerCounts($attendanceScope, $deliveryPeriod)['unreconciled'] === 1,
        'Publishing payslips does not mark payments as reconciled');
    $initWork($printedController);
    $publishedSlip = $printedController->mine($id)->getBody();
    check(str_contains($publishedSlip, 'INR 26803.69') && str_contains($publishedSlip, 'Employee statutory deduction'),
        'Released payslips render only the locked employee amounts');
    $switchCaseActor($taskManager);
    $initWork($printedController);
    check(in_array($printedController->mine($id)->getStatusCode(), [403, 404], true), 'An unrelated account cannot open the employee payslip');

    $switchCaseActor($orgAdmin);
    $initWork($registerController);
    if (class_exists(ZipArchive::class)) {
        $initWork($printedController);
        $archiveDownload = $printedController->archive($company, $id);
        check($archiveDownload instanceof CodeIgniter\HTTP\DownloadResponse, 'Authorized staff can download the published payslips');
        ob_start();
        $archiveDownload->sendBody();
        $archiveData = ob_get_clean();
        check(str_starts_with($archiveData, 'PK') && str_contains($archiveData, '.html'), 'Payslip archive contains printable documents');
        check($printedController->archive($other, $id)->getStatusCode() !== 200, 'Payslip archive is scoped to the company');
    }
    $csvDownload = $registerController->download($company, $id);
    if (class_exists(ZipArchive::class) && class_exists(XMLWriter::class)) {
        $request->setGlobal('get', ['format' => 'xlsx']);
        $initWork($registerController);
        $sheetDownload = $registerController->download($company, $id);
        ob_start();
        $sheetDownload->sendBody();
        check(str_starts_with(ob_get_clean(), 'PK'), 'Authorized staff can export the locked register to Excel');
        foreach (['department', 'branch', 'decisions'] as $reportType) {
            $request->setGlobal('get', ['report' => $reportType]);
            $initWork($registerController);
            $reviewExport = $registerController->download($company, $id);
            check($reviewExport instanceof CodeIgniter\HTTP\DownloadResponse, 'Locked report available to settlement staff');
        }
        $request->setGlobal('get', ['format' => 'xlsx']);
        check($registerController->download($other, $id)->getStatusCode() !== 200, 'Register XLSX rejects another company');
        $request->setGlobal('get', []);
    }
    ob_start();
    $csvDownload->sendBody();
    $registerCsv = ob_get_clean();
    check($csvDownload->getStatusCode() === 200 && str_contains($registerCsv, '26803.69')
        && ! str_contains($registerCsv, 'Account number'), 'The locked register exports exact amounts without bank credentials');
    $bankFiles = new App\Modules\Payroll\Services\PayrollBankFiles($db);
    $bankLayouts = new App\Modules\Payroll\Models\PayrollBankLayoutModel($db);
    $layoutKey = bin2hex(random_bytes(16));
    $layout = json_encode([
        'delimiter' => 'pipe', 'line_ending' => 'CRLF', 'encoding' => 'UTF-8', 'quoting' => 'none', 'header' => false,
        'filename' => 'payroll-{run}.txt', 'date_format' => 'Ymd', 'columns' => [
            ['field' => 'account_number'], ['field' => 'ifsc'], ['field' => 'amount'], ['field' => 'transaction_reference'],
        ],
    ], JSON_THROW_ON_ERROR);
    $bankFiles->propose($attendanceScope, $reviewer, 'Synthetic payment layout', 'Synthetic specification', $layout, $layoutKey);
    $layoutId = (int) $bankLayouts->byRequest($attendanceScope, $reviewer, $layoutKey)['id'];
    $expectInputFailure(fn () => $bankFiles->decide($attendanceScope, $reviewer, $layoutId, 'approved', 'Self approval'),
        'Bank layout approval requires a separate reviewer');
    $bankFiles->decide($attendanceScope, $reconActor, $layoutId, 'approved', 'Synthetic layout verified');
    $sensitive = new App\Modules\Employees\Services\EmployeeSensitiveRecords($db);
    $privateModel = new App\Modules\Employees\Models\EmployeeSensitiveRecordModel($db);
    $bankRevision = (int) ($privateModel->findForOwner($workEmployee, false, 'bank')['revision'] ?? 0);
    $sensitive->save($workEmployee, false, 'bank', $reviewer, $bankRevision, [
        'reason' => 'correction', 'bank_name' => 'Synthetic bank', 'account_number' => '0001234567', 'routing_code' => 'TEST0000001',
    ]);
    $bankKey = bin2hex(random_bytes(16));
    $bankFiles->generate($attendanceScope, $reviewer, $id, $layoutId, '2002-10-08', '', $bankKey);
    $bankFiles->generate($attendanceScope, $reviewer, $id, $layoutId, '2002-10-08', '', $bankKey);
    $bankFile = $bankFiles->download($attendanceScope, $reviewer, $id);
    check($bankFile['filename'] === "payroll-$id.txt"
        && $bankFile['body'] === "0001234567|TEST0000001|26803.69|PAY-$id-$subject\r\n",
        'Bank file preserves leading zeros, format, reference and the locked total');
    $bankController = new App\Modules\Payroll\Controllers\PayrollBankDeliveryController();
    $initWork($bankController);
    check(str_contains($bankController->layout($company, $layoutId)->getBody(), esc(site_url("organization/$company/payroll/bank-layouts"), 'attr')),
        'A bank layout links back to the bank layout directory');
    check(str_contains($bankController->file($company, $id)->getBody(), 'Download bank file'),
        'The locked run surfaces the authorized bank file download');
    $bankFormatter = new App\Modules\Payroll\Services\PayrollBankLayout();
    $fixedLayout = $bankFormatter->validate(json_encode([
        'delimiter' => 'fixed', 'line_ending' => 'CRLF', 'encoding' => 'ASCII', 'quoting' => 'none', 'header' => false,
        'filename' => 'salary-{run}-{version}.txt', 'date_format' => 'Ymd',
        'columns' => [['field' => 'account_number', 'width' => 12], ['field' => 'amount_minor', 'width' => 10, 'align' => 'right', 'pad' => '0']],
        'trailer' => [['field' => 'total_minor', 'width' => 10, 'align' => 'right', 'pad' => '0']],
    ], JSON_THROW_ON_ERROR));
    check($bankFormatter->mappedRow($fixedLayout, $fixedLayout['columns'], ['account_number' => '0001234567', 'amount_minor' => '2680369'])
        === "0001234567  0002680369\r\n"
        && $bankFormatter->mappedRow($fixedLayout, $fixedLayout['trailer'], ['total_minor' => '2680369']) === "0002680369\r\n",
        'Fixed-width bank layouts support byte padding and control totals');
    $expectInputFailure(fn () => $bankFiles->download($attendanceScope, $reconActor, $id),
        'Payroll review alone does not grant access to employee accounts in bank files');
    $paymentFile = new App\Modules\Payroll\Models\PayrollBankFileModel($db);
    $fileId = (int) $paymentFile->forRun($attendanceScope, $id, true)['id'];
    $expectInputFailure(fn () => $bankFiles->voidFile($attendanceScope, $reviewer, $id, $fileId, 'Synthetic unused file'),
        'The file generator cannot authorize a replacement by voiding their own file');
    $bankFiles->voidFile($attendanceScope, $reconActor, $id, $fileId, 'Synthetic bank rejection');
    $bankFiles->generate($attendanceScope, $reviewer, $id, $layoutId, '2002-10-08', '', $bankKey);
    check($paymentFile->forRun($attendanceScope, $id, true) === null, 'Replaying an old request cannot reissue a voided bank file');
    $bankFiles->generate($attendanceScope, $reviewer, $id, $layoutId, '2002-10-08', '', bin2hex(random_bytes(16)));
    check(count($paymentFile->history($attendanceScope, $id)) === 2, 'An approved void permits an independently tracked replacement file');
    $payment = ['paid_on' => '2002-10-08', 'reference' => 'SYNTHETIC-BATCH-1', 'amount' => '26803.69', 'reason' => 'Synthetic bank reconciliation verified'];
    $expectInputFailure(fn () => $finalRuns->change($attendanceScope, $id, $reviewer, 'settle', array_replace($payment, ['amount' => '1']), $testNow),
        'Recording settlement requires the exact net total');
    $finalRuns->change($attendanceScope, $id, $reviewer, 'settle', $payment, $testNow);
    $finalRuns->change($attendanceScope, $id, $reviewer, 'settle', $payment, $testNow);
    $settled = $finalModel->record($attendanceScope, $id);
    $settleAudits = $db->table('hr_admin_audit')->where($attendanceScope + ['action' => 'payroll_run.settle', 'subject_id' => $id])->countAllResults();
    check($settled['payment_reference'] === $payment['reference'] && $settleAudits === 1 && $settled['snapshot'] === $lockedRun['snapshot'],
        'An exact payment confirmation replays once and leaves the locked figures intact');
    $filings = new App\Modules\Payroll\Services\PayrollFilingReports($db);
    $report = $filings->prepare($attendanceScope, $draftCompany, 'tds', '2002-11', 0);
    $priorQuarter = $filings->prepare($attendanceScope, $draftCompany, 'tds', '2002-09', 0);
    check($report['period'] === '2002-10' && $report['employee'] === 10013 && $report['runs'] === [$id] && $priorQuarter['rows'] === 0,
        'TDS reporting follows the confirmed salary payment quarter');
    $actions = ['previous_id' => '0', 'report_hash' => $report['hash'], 'state' => 'submitted',
        'reference' => 'SYNTHETIC-RECEIPT', 'note' => 'Synthetic authority test'];
    $filings->record($attendanceScope, $reviewer, 'tds', '2002-11', 0, $actions);
    $filings->record($attendanceScope, $reviewer, 'tds', '2002-11', 0, $actions);
    $filingHistory = new App\Modules\Payroll\Models\PayrollFilingEventModel($db);
    $pending = $filingHistory->history($attendanceScope, $report['key']);
    check(count($pending) === 1, 'Repeated filing acknowledgements create one audit event');
    check($filings->filedWorkpaper($attendanceScope, (int) $pending[0]['id'])['body'] === $report['body']
        && $filings->filedWorkpaper($otherScope, (int) $pending[0]['id']) === null,
        'The exact encrypted workpaper is retained under the original company scope');
    $filings->record($attendanceScope, $reviewer, 'tds', '2002-11', 0, array_replace($actions, [
        'previous_id' => (string) $pending[0]['id'], 'state' => 'accepted',
    ]));
    check($filingHistory->history($attendanceScope, $report['key'])[0]['state'] === 'accepted',
        'Authority acceptance remains tied to the submitted report hash');
    $filingController = new App\Modules\Payroll\Controllers\PayrollFilingController();
    $request->setGlobal('get', ['scheme' => 'tds', 'period' => '2002-11']);
    $initWork($filingController);
    check(str_contains($filingController->index($company)->getBody(), 'Download submitted workpaper'),
        'The filing workspace exposes the encrypted evidence through a scoped download link');
    $request->setGlobal('get', []);
    $ecrService = new App\Modules\Payroll\Services\PayrollEcrFile();
    $ecrReport = ['period' => '2026-09', 'ecrRoster' => [
        $subject => ['uan' => '111122223333', 'name' => 'Synthetic Member', 'employee' => 11000, 'employer' => 12000],
    ]];
    $supplementHeader = rtrim(strtok($ecrService->template($ecrReport), "\n"), "\r");
    $ecrResult = $ecrService->generate($ecrReport, "$supplementHeader\n$subject,2000,1500,1500,1500,80,2,0\n");
    check($ecrResult === "111122223333#~#Synthetic Member#~#2000#~#1500#~#1500#~#1500#~#110#~#80#~#40#~#2#~#0\r\n",
        'Regular ECR uses the verified column order and reconciles the EPS split to locked employer contributions');
    $expectInputFailure(fn () => $ecrService->generate($ecrReport, "$supplementHeader\n$subject,2000,1500,1500,1500,121,2,0\n"),
        'An ECR pension split cannot exceed the locked employer contribution');

    $adjustment = array_replace($inputForm, [
        'month' => '2002-10', 'category' => 'arrears', 'amount' => '50.19', 'reference' => 'SYNTHETIC-FINAL-ADJ',
        'adjusted_run_id' => (string) $id, 'request_key' => bin2hex(random_bytes(16)),
    ]);
    $expectInputFailure(fn () => $inputService->create($attendanceScope, $reviewer, array_replace($adjustment, ['month' => $attendancePeriod])),
        'A linked adjustment cannot change its locked source month');
    $adjustmentId = $inputService->create($attendanceScope, $reviewer, $adjustment);
    check((int) $inputHistory->version($attendanceScope, $adjustmentId, 1)['adjusted_run_id'] === $id,
        'A later payroll adjustment preserves the original locked run as its source');
    $fixedLines = array_filter($finalSnapshot['people'][$subject]['lines'], static fn (array $line): bool => $line['kind'] === 'fixed');
    $bases = array_column($fixedLines, 'base', 'label');
    $corrected = ['approved_reference' => 'TEST-BACKPAY', 'input_reason' => 'Synthetic approved arrears', 'month' => '2002-10',
        'request_key' => bin2hex(random_bytes(16))];
    foreach (App\Modules\Payroll\Services\EmployeePayrollProfiles::COMPONENTS as $code => $label) {
        $corrected[$code] = App\Modules\Payroll\Services\EmployeePayrollProfilePresenter::decimal((int) $bases[$label] + ($code === 'basic' ? 1000 : 0));
    }
    $arrears = new App\Modules\Payroll\Services\PayrollArrears($db);
    $computed = $arrears->compute($finalSnapshot, $finalSnapshot['people'][$subject], $corrected);
    $arrearsInput = $arrears->create($attendanceScope, $id, $subject, $reviewer, $corrected);
    check($arrears->create($attendanceScope, $id, $subject, $reviewer, $corrected) === $arrearsInput
        && (int) $inputModel->record($attendanceScope, $arrearsInput)['amount_minor'] === $computed['difference']
        && $finalModel->record($attendanceScope, $id)['snapshot'] === $lockedRun['snapshot'],
        'Calculated arrears reuse locked payable days, produce a single linked draft and preserve the original payroll snapshot');
    $initWork($finalController);
    $switchCaseActor($orgAdmin);
    check(str_contains($finalController->detail($company, $id)->getBody(), 'Payroll cost by home branch'),
        'Locked payroll provides a branch cost summary from its saved employee rows');
    require __DIR__ . '/payroll-monthly-comparison-smoke.php';
} finally {
    $db->transRollback();
    $switchCaseActor($reconReviewer);
    $request->setMethod('GET');
    $request->setGlobal('get', []);
}
echo "Passed final payroll approval, stale approval checks, lock, private payslips, register, settlement and adjustments.\n";
