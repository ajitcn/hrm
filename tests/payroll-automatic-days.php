<?php

declare(strict_types=1);

use App\Modules\Payroll\Services\PayrollDayAutomation;
use App\Modules\Payroll\Services\PayrollAttendanceDays;

$daysCalculator = new PayrollAttendanceDays();
$expectInputFailure(fn () => $daysCalculator->requireLeaveDecisions(['fill' => 'paid'], [3 => true]),
    'A blanket fill cannot decide the pay treatment of approved leave under individual review');
$daysCalculator->requireLeaveDecisions(['days' => [3 => 'leave_full']], [3 => true]);

$dayRow = [
    'status' => 'Present', 'absenceUnits' => 0, 'review' => null, 'open' => false,
    'hoursIssue' => null, 'firstIn' => '09:00', 'minutes' => 480,
    'leavePortion' => null, 'presetWeeklyOff' => false, 'holiday' => false,
];
$classify = static fn (array $changes, string $pay = 'paid', bool $verified = true): array =>
    PayrollDayAutomation::classify($changes + $dayRow, $verified, $pay);
$fullLeave = ['firstIn' => null, 'leavePortion' => 'full'];
$partial = ['leavePortion' => 'first_half', 'absenceUnits' => 1];
check($classify($fullLeave)['code'] === 'paid' && $classify($fullLeave, 'unpaid')['code'] === 'leave_full'
    && isset($classify($fullLeave, 'review')['issue']) && $classify($partial, 'unpaid')['code'] === 'split'
    && $classify($partial)['code'] === 'absence_half' && $classify(['presetWeeklyOff' => true])['code'] === 'weekly_off'
    && $classify(['status' => 'Weekly off'])['code'] === 'paid'
    && isset($classify(['review' => 'Correction pending'])['issue']) && isset($classify([], 'paid', false)['issue']),
    'Automatic days distinguish leave pay, uncovered half days, weekly offs and unresolved evidence');

$autoMonth = new DateTimeImmutable('2003-02-01', new DateTimeZone($draftCompany['timezone']));
$autoNow = new DateTimeImmutable('2003-03-05T12:00:00Z');
for ($day = 1; $day <= 28; $day++) {
    $date = sprintf('2003-02-%02d', $day);
    $approvalInsert('hr_attendance_sessions', $scopeEmployee + [
        'branch_id' => $workBranch, 'timezone' => 'Asia/Kolkata', 'work_date' => $date,
        'in_utc' => $date . 'T03:30:00Z', 'out_utc' => $date . 'T12:30:00Z', 'in_key' => bin2hex(random_bytes(16)),
    ]);
}
$receipt = $monthReview->report($attendanceScope, $workBranch, $autoMonth, $reviewer, true);
$monthReview->save($attendanceScope, $workBranch, '2003-02', $reviewer, 'reviewed', 0, $receipt['hash'], 'Synthetic full month', $autoNow);
$autoFields = $quick->form($attendanceScope, $draftCompany, $autoMonth)['fields'];
$autoId = $quick->start($attendanceScope, $reviewer, '2003-02', $autoFields['request_key'], $autoFields['source_hash'], 'Synthetic automatic month', 'paid');
$autoSheet = $sheetModel->forDraft($attendanceScope, $autoId);
[, $autoSnapshot] = $reconciliation->draft($attendanceScope, $autoId);
$autoLines = $lineModel->current($attendanceScope, $autoSheet);
$autoQueue = $reconciliation->queue($attendanceScope, $reconActor, true, $autoSnapshot, $autoSheet, $autoLines);
check(isset($autoQueue['approve'][$reconCandidate]) && (int) $autoLines[$reconCandidate]['payable_units'] === 56
    && ! isset($autoQueue['exceptions'][$reconCandidate]), 'A complete 28-day employee is prepared without manual input');
$bulkApprove = static fn (int $actor, string $hash) => $reconciliation->batch(
    $attendanceScope, $autoId, $actor, 'approve_all', $hash, 'Synthetic batch approval',
);
$expectInputFailure(fn () => $bulkApprove($reviewer, $autoQueue['hash']), 'The preparer cannot approve automatically calculated days');
$expectInputFailure(fn () => $bulkApprove($reconActor, 'stale'), 'Stale batches fail closed');
$switchCaseActor($reconReviewer);
$initWork($reconController);
$request->setGlobal('get', []);
$html = $reconController->index($company, $autoId)->getBody();
check(str_contains($html, 'Approve all eligible') && str_contains($html, 'id="sheet-approve_all"')
    && str_contains($html, 'Exceptions to review') && str_contains($html, '28 days'),
    'The review page defaults to exceptions and exposes an inspectable batch');
$request->setMethod('POST');
$request->setGlobal('post', ['action' => 'approve_all', 'batch_hash' => $autoQueue['hash'], 'reason' => 'Reviewed synthetic batch']);
$request->setHeader('X-HRM-Form', '1');
$batchResponse = $formFilter->after($request, $reconController->change($company, $autoId));
check(json_decode($batchResponse->getBody(), true)['location'] === site_url("$draftPath/$autoId/attendance"),
    'Shared AJAX returns to the same worksheet after batch approval');
$request->removeHeader('X-HRM-Form');
$request->setGlobal('post', []);
$request->setMethod('GET');
$switchCaseActor($orgAdmin);
$expectInputFailure(fn () => $bulkApprove($reconActor, $autoQueue['hash']), 'A repeated approval cannot write a new revision');
check($lineModel->latest($attendanceScope, $autoSheet, $reconCandidate)['state'] === 'approved'
    && count($lineModel->history($attendanceScope, $autoSheet, $reconCandidate)) === 2,
    'Independent approval retains exactly one pending and one approved version');
echo "Passed automatic payroll attendance, exception queue and batch approval.\n";
