<?php

namespace App\Modules\Employees\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Models\AttendanceCorrectionModel;
use App\Modules\Attendance\Models\AttendanceSessionModel;
use App\Modules\Attendance\Services\AttendanceCorrections;
use App\Modules\Attendance\Services\AttendanceReviewAccess;
use App\Modules\Employees\Models\EmployeeAssetModel;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeOffboardingModel;
use App\Modules\Employees\Services\EmployeeOffboarding;
use App\Modules\Employees\Services\EmployeeOffboardingHistory;
use App\Modules\Employees\Services\EmployeeAssetPresenter;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Payroll\Models\ExitSettlementModel;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmployeeOffboardingController extends EmployeeRecordController
{
    public function index(int $companyId, int $employeeId)
    {
        try {
            $data = $this->record($companyId, $employeeId);
        } catch (DomainException) {
            return $this->denied();
        }
        $employee = $data['employee'];
        $case = (new EmployeeOffboardingModel())->latest($employee);
        $notice = ($case['state'] ?? '') === 'notice';
        $exited = (new EmployeeHistoryModel())->hasExited($data['employee']);
        $canViewSettlement = in_array('payroll_inputs', $data['permissions'], true);
        $canSettle = $canViewSettlement;
        $settlementUrl = $canSettle && ($case['state'] ?? '') === 'exited'
            ? site_url("organization/$companyId/payroll/exit-settlement/$employeeId") : null;
        if ($settlementUrl !== null && (new ExitSettlementModel())->history($data['employee'], (int) $case['id']) !== []) {
            $canSettle = false;
        }
        $canStart = $data['employee']['active'] && ! $exited && ! $notice
            && (($case['state'] ?? '') !== 'exited' || $case['settlement'] === 'closed');
        $canManage = (int) $data['employee']['user_id'] !== (int) auth()->id();
        $employeePath = "organization/$companyId/employees/$employeeId";
        $url = "$employeePath/offboarding";
        $employmentUrl = "$employeePath/employment";
        $branches = array_column((new OrganizationReadModel())->branches($data['scope']), null, 'id');
        $branch = $branches[$employee['branch_id']] ?? [];
        $zone = new DateTimeZone($branch['timezone'] ?? $data['org']['timezone']);
        $today = new DateTimeImmutable('today', $zone);
        $access = AdminAccess::organizationAccess((int) auth()->id(), $data['org']);
        $attendanceBranches = AdminAccess::intersectBranches($data['employeeBranches'], AdminAccess::branchesFor($access, 'attendance'));
        $offboardingHistory = (new EmployeeOffboardingHistory())->collection($employee, $canViewSettlement, $attendanceBranches, $zone);
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), EmployeeAssetPresenter::STATUSES);
        $assets = (new EmployeeAssetPresenter())->prepare(
            (new EmployeeAssetModel())->forEmployee($data['employee']), $filters, $url, $canManage,
        );
        $assets['canAssign'] = $canManage && (bool) $data['employee']['active'] && ! $exited;
        $assets['assignmentKey'] = $assets['canAssign'] ? bin2hex(random_bytes(16)) : '';
        $assets['assignmentPath'] = "$url/assets";
        $assets['outstandingUrl'] = site_url($url) . '?status=Outstanding#offboarding-assets';
        $status = $notice ? 'Notice period' : ($exited ? 'Exited' : (($case['state'] ?? '') === 'withdrawn' ? 'Resignation withdrawn' : 'No open case'));
        $statusTone = $notice ? 'warning' : ($exited ? 'danger' : 'neutral');
        $settlement = match ($case['settlement'] ?? '') {
            'closed' => 'Closed', 'in_review' => 'In review', default => 'Pending',
        };
        $actions = [
            'revision' => (string) ($case['revision'] ?? ''),
            'case' => (string) ($case['id'] ?? ''),
        ];
        $clearance = [];
        $completedClearance = 0;
        foreach (EmployeeOffboarding::CLEARANCE as $flag => $label) {
            $checked = ((int) ($case['clearance'] ?? 0) & $flag) !== 0;
            $blocked = $flag === EmployeeOffboarding::ASSET_CLEARANCE && $assets['outstanding'] > 0;
            $completedClearance += (int) $checked;
            $clearance[] = [
                'flag' => $flag, 'label' => $label, 'checked' => $checked, 'blocked' => $blocked,
                'status' => $blocked ? 'Returns outstanding' : ($checked ? 'Complete' : 'Open'),
                'tone' => $blocked ? 'warning' : ($checked ? 'success' : 'neutral'),
            ];
        }
        $clearanceCount = count($clearance);
        $showClearance = $notice || ($case['state'] ?? '') === 'exited';
        $links = [];
        if ($settlementUrl !== null && $canManage) {
            $links[] = ['label' => 'Full and final settlement', 'href' => $settlementUrl, 'icon' => 'deduction', 'quiet' => true];
        }

        $exitBlockers = [];
        $canExit = false;
        $attendanceCheckout = null;
        if ($notice && $canManage) {
            // The lifecycle service rechecks these conditions under the employee write lock.
            if ($case['last_working_day'] > $today->format('Y-m-d')) {
                $exitBlockers[] = ['message' => 'Wait until the last working day to record exit.'];
            }
            if ($assets['outstanding'] > 0) {
                $exitBlockers[] = [
                    'message' => 'Record all outstanding asset returns.',
                    'action' => ['label' => 'View outstanding assets', 'href' => $assets['outstandingUrl'], 'appearance' => 'text'],
                ];
            }
            if ((int) $case['clearance'] !== EmployeeOffboarding::COMPLETE_CLEARANCE) {
                $exitBlockers[] = ['message' => 'Complete the clearance checklist.'];
            }
            $attendanceBlocker = $this->attendanceExitBlocker($data['org'], $employee, $url);
            if ($attendanceBlocker !== null) {
                $exitBlockers[] = $attendanceBlocker;
                $attendanceCheckout = $attendanceBlocker['checkout'] ?? null;
            }
            $canExit = $exitBlockers === [];
        }
        $canUpdateSettlement = $canManage && $canSettle && ($case['state'] ?? '') === 'exited' && $case['settlement'] !== 'closed';
        $noticeFacts = $case === null ? [] : [
            ['label' => 'Resignation received', 'date' => $case['resigned_on'], 'value' => (new DateTimeImmutable($case['resigned_on']))->format('d-m-Y')],
            ['label' => 'Last working day', 'date' => $case['last_working_day'], 'value' => (new DateTimeImmutable($case['last_working_day']))->format('d-m-Y')],
            ['label' => 'Settlement', 'value' => $case['state'] === 'withdrawn' ? 'Not applicable' : $settlement],
        ];
        if ($canManage && $canStart) {
            $data['primaryRecordAction'] = [
                'label' => 'Record resignation', 'href' => '#offboarding-form', 'icon' => 'plus', 'editor' => true,
            ];
        }
        $noticeActions = [];
        if ($notice && $canManage) {
            $noticeActions[] = ['label' => 'Edit notice and clearance', 'href' => '#offboarding-form', 'editor' => true, 'icon' => 'edit'];
            if ($canExit) {
                $noticeActions[] = ['label' => 'Record exit', 'href' => '#finish-exit', 'editor' => true, 'icon' => 'exit'];
            }
            $noticeActions[] = ['label' => 'Withdraw resignation', 'href' => '#withdraw-notice', 'editor' => true, 'icon' => 'archive'];
        } elseif ($canUpdateSettlement) {
            $noticeActions[] = ['label' => 'Update settlement status', 'href' => '#settlement-form', 'editor' => true, 'icon' => 'edit'];
        }
        $summary = $this->sectionSummary($data, 'offboarding', [
            'Clearance' => $showClearance ? "$completedClearance / $clearanceCount" : '—',
            ['label' => 'Assets outstanding', 'count' => $assets['outstanding'], 'url' => $assets['outstandingUrl']],
        ], display: [
            'branch' => $branch['name'] ?? 'Unassigned', 'status' => $status, 'statusTone' => $statusTone, 'links' => $links,
        ]);

        return $this->employeePage($data + $summary + compact(
            'case', 'notice', 'canStart', 'canManage', 'url', 'employmentUrl', 'actions', 'clearance', 'assets', 'showClearance',
            'completedClearance', 'clearanceCount', 'canExit', 'exitBlockers', 'canUpdateSettlement', 'noticeFacts', 'noticeActions', 'attendanceCheckout', 'offboardingHistory',
        ), 'offboarding');
    }

    private function attendanceExitBlocker(array $organization, array $employee, string $offboardingPath): ?array
    {
        $db = db_connect();
        $session = (new AttendanceSessionModel($db))->openFor($employee);
        if ($session === null) {
            return null;
        }

        $guidance = 'Ask the employee to Tap Out when they finish. If they missed Tap Out, have them submit a correction with the actual end time.';
        $review = new AttendanceReviewAccess($db, $organization, (int) auth()->id());
        if (! $review->canReview($employee, (int) $session['branch_id'], (new EmployeeModel($db))->reportingManagerAccount($employee))) {
            return ['message' => 'An attendance session is still open. ' . $guidance . ' An authorized reviewer can approve the correction.'];
        }

        $zone = new DateTimeZone($session['timezone']);
        $arrival = (new DateTimeImmutable($session['in_utc'], new DateTimeZone('UTC')))->setTimezone($zone);
        $tapIn = $arrival->format('d-m-Y, g:i a T');
        $pending = (new AttendanceCorrectionModel($db))->pendingForSession($employee, (int) $session['id']);
        if ($pending !== null && ($pending['offboarding_submitted_by'] ?? null) === null) {
            return [
                'message' => "Tap In on $tapIn is still open. Review the pending attendance correction for this session.",
                'action' => [
                    'label' => 'Review attendance correction',
                    'href' => site_url("organization/{$organization['id']}/attendance/corrections") . '?request=' . $pending['id'],
                    'appearance' => 'text',
                ],
            ];
        }

        $now = new DateTimeImmutable();
        $latest = $arrival->setTimestamp(min($now->getTimestamp(), $arrival->getTimestamp() + 86400));
        return [
            'message' => "Tap In on $tapIn is still open. " . ($pending === null
                ? 'Use Tap Out to record the actual end time and close the session.'
                : 'Use Tap Out to confirm the previously submitted end time and close the session.'),
            'action' => [
                'label' => 'Tap Out', 'href' => '#offboarding-attendance-end', 'icon' => 'exit',
                'editor' => true, 'quiet' => true, 'compact' => true, 'tone' => 'danger',
            ],
            'checkout' => [
                'path' => "$offboardingPath/attendance-end",
                'hidden' => [
                    'session_id' => (string) $session['id'], 'request_key' => bin2hex(random_bytes(16)),
                    'pending_id' => (string) ($pending['id'] ?? ''),
                ],
                'tapIn' => $tapIn, 'timezone' => $zone->getName(),
                'min' => $arrival->setTimestamp($arrival->getTimestamp() + 60)->format('Y-m-d\TH:i'),
                'max' => $latest->format('Y-m-d\TH:i'),
                'actualEnd' => $pending === null ? '' : (new DateTimeImmutable($pending['out_utc'], new DateTimeZone('UTC')))->setTimezone($zone)->format('Y-m-d\TH:i'),
                'reason' => $pending['reason'] ?? '',
            ],
        ];
    }

    public function recordAttendanceEnd(int $companyId, int $employeeId)
    {
        try {
            $data = $this->record($companyId, $employeeId);
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->employeeChange(
            "organization/$companyId/employees/$employeeId/offboarding",
            fn () => (new AttendanceCorrections(db_connect()))->checkoutForOffboarding(
                $data['org'], $data['scope'], $employeeId, (int) auth()->id(), $this->number('session_id') ?? 0,
                $this->input('actual_end'), $this->input('reason'), $this->input('request_key'), new DateTimeImmutable(), $this->number('pending_id'),
            ),
            'Tap Out recorded and the attendance session closed.',
        );
    }

    public function save(int $companyId, int $employeeId)
    {
        try {
            $data = $this->record($companyId, $employeeId);
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->employeeChange("organization/$companyId/employees/$employeeId/offboarding", function () use ($data, $employeeId): void {
            $fields = [];
            foreach (['action', 'reason', 'resigned_on', 'last_working_day', 'settlement', 'reference'] as $field) {
                $fields[$field] = $this->input($field);
            }
            $fields['case'] = $this->number('case') ?? 0;
            $fields['revision'] = $this->number('revision') ?? 0;
            $fields['clearance'] = array_filter((array) $this->request->getPost('clearance'), 'is_string');
            (new EmployeeOffboarding(db_connect()))->change(
                $data['scope'], $employeeId, (int) auth()->id(), $fields, in_array('payroll_inputs', $data['permissions'], true), $data['employeeBranches'],
            );
        }, 'Offboarding record updated.');
    }
}
