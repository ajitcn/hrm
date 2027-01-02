<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceBreakModel;
use App\Modules\Attendance\Models\AttendanceCorrectionModel;
use App\Modules\Attendance\Models\AttendanceSessionModel;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeOffboardingModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class AttendanceCorrections
{
    private EmployeeModel $employees;
    private AttendanceSessionModel $sessions;
    private AttendanceCorrectionModel $corrections;

    public function __construct(private BaseConnection $db)
    {
        $this->employees = new EmployeeModel($db);
        $this->sessions = new AttendanceSessionModel($db);
        $this->corrections = new AttendanceCorrectionModel($db);
    }

    public function request(
        array $employee, ?int $sessionId, string $date, string $in, string $out, string $reason, string $key,
        DateTimeImmutable $now, ?string $type = null, bool $matchSubmittedTimes = false,
    ): void {
        $this->validateRequest($reason, $key);
        if (($matchSubmittedTimes || $type !== null) && ! isset(AttendanceCorrectionType::LABELS[$type ?? ''])) {
            throw new DomainException('Choose a valid request type.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $employee, $sessionId, $date, $in, $out, $reason, $key, $now, $type, $matchSubmittedTimes): void {
            $this->employees->lockForChange($employee, (int) $employee['id']);
            $current = $this->employees->activeForAccount((int) $employee['user_id']);
            if ($current === null || (int) $current['id'] !== (int) $employee['id']) {
                throw new DomainException('Employee attendance access is unavailable.');
            }
            $replay = $this->corrections->replay($current, $key);
            if ($matchSubmittedTimes) {
                $date = substr($in, 0, 10);
                if (! AttendanceDates::validDate($date) || ! AttendanceDates::validDate(substr($out, 0, 10))) {
                    throw new DomainException('Enter valid start and end dates and times.');
                }
                if (substr($out, 0, 10) !== $date) {
                    throw new DomainException('Enter a Tap Out on the same local work date as Tap In.');
                }
                $session = $replay === null
                    ? $this->matchSession($current, $type, $date, $in, $out)
                    : ($replay['session_id'] === null ? null : $this->sessions->findForEmployee($current, (int) $replay['session_id']));
                $sessionId = $session === null ? null : (int) $session['id'];
            } else {
                $session = $sessionId === null ? null : $this->sessions->findForEmployee($current, $sessionId);
            }
            if ($type !== null && $date === '') {
                $date = $session['work_date'] ?? substr($in, 0, 10);
            }
            if ($sessionId !== null && ($session === null || $session['work_date'] !== $date)) {
                throw new DomainException('Enter the original work date for this correction.');
            }
            // A late checkout supplies only a clock time. The scoped session owns the local date.
            if ($type === AttendanceCorrectionType::MISSED_TAP_OUT && $session !== null
                && ! $matchSubmittedTimes && preg_match('/^([01][0-9]|2[0-3]):[0-5][0-9]$/D', $out)) {
                $out = $session['work_date'] . 'T' . $out;
            }
            $zone = $replay['timezone'] ?? $session['timezone'] ?? $current['timezone'];
            // For a replay, use the captured checkout even if the employee tapped out after submitting the request.
            $recordedEnd = $replay === null ? ($session['out_utc'] ?? null) : $replay['original_out_utc'];
            [$start, $end] = $this->requestedInterval($type, $session, $recordedEnd, $in, $out, $zone, $matchSubmittedTimes);
            $timezone = new DateTimeZone($zone);
            $localStart = (new DateTimeImmutable($start))->setTimezone($timezone);
            $localStartDate = $localStart->format('Y-m-d');
            $localEndDate = (new DateTimeImmutable($end))->setTimezone($timezone)->format('Y-m-d');
            if ($localEndDate !== $date) {
                throw new DomainException('Enter a Tap Out on the same local work date as Tap In.');
            }
            if ($type === AttendanceCorrectionType::MISSED_TAP_OUT && $start >= $end) {
                throw new DomainException(
                    'Enter the actual Tap Out on ' . display_date($date) . ' after Tap In at '
                    . $localStart->format('H:i T') . ' and before midnight.'
                );
            }
            if (! AttendanceDates::validDate($date) || $localStartDate !== $date || $start >= $end
                || strtotime($end) > $now->getTimestamp() || strtotime($end) - strtotime($start) > 86400) {
                throw new DomainException('Use a past interval of up to 24 hours starting on the selected work date.');
            }
            $profile = json_decode($current['onboarding_profile'] ?? '', true) ?: [];
            $placement = $session === null ? (new EmployeeHistoryModel($this->db))->attendancePlacementSince($current) : null;
            if ($session === null && $date < max($profile['start_date'] ?? '', $placement ?? '')) {
                throw new DomainException('The work date precedes your recorded employment or current branch assignment.');
            }
            if ($replay !== null) {
                if (! isset($replay['staff_submitted_by']) && ($replay['offboarding_submitted_by'] ?? null) === null
                    && $replay['work_date'] === $date && $replay['in_utc'] === $start && $replay['out_utc'] === $end
                    && $replay['reason'] === $reason && (int) $replay['session_id'] === (int) $sessionId
                    && ($replay['request_type'] ?? null) === $type) {
                    return;
                }
                throw new DomainException('Refresh the form before sending a different correction.');
            }
            $this->recordPending($admin, $current, (int) $current['user_id'], [
                'session_id' => $sessionId, 'work_date' => $date, 'timezone' => $zone,
                'branch_id' => $session['branch_id'] ?? $current['branch_id'],
                'original_out_utc' => $session['out_utc'] ?? null, 'in_utc' => $start, 'out_utc' => $end,
                'reason' => $reason, 'request_key' => $key, 'request_type' => $type,
            ]);
        });
    }

    public function proposeBatch(array $org, array $scope, ?array $branches, int $actor, mixed $selection, string $in, string $out, string $reason): void
    {
        if (! is_array($selection) || ! $selection || count($selection) > 20) {
            throw new DomainException('Select 1 to 20 sessions on one work date.');
        }
        $batch = [];
        $date = $branch = null;
        foreach ($selection as $value) {
            $item = is_string($value) ? json_decode($value, true, 3) : null;
            if (! is_array($item) || ! is_string($item['employee'] ?? null) || ! ctype_digit($item['employee'])
                || ! is_string($item['session'] ?? null) || ! ctype_digit($item['session'])
                || ! is_string($item['branch'] ?? null) || ! ctype_digit($item['branch'])
                || ! is_string($item['date'] ?? null) || ! AttendanceDates::validDate($item['date'])
                || ! is_string($item['key'] ?? null) || ! is_string($item['original_out'] ?? null)) {
                throw new DomainException('Refresh the grid and select valid attendance sessions.');
            }
            $date ??= $item['date'];
            $branch ??= (int) $item['branch'];
            if ($date !== $item['date'] || $branch !== (int) $item['branch'] || isset($batch[(int) $item['employee']])
                || ($branches !== null && ! in_array($branch, $branches, true))) {
                throw new DomainException('Choose one session per employee on the same date at one authorized branch.');
            }
            $batch[(int) $item['employee']] = $item;
        }
        ksort($batch);
        $now = new DateTimeImmutable();
        (new Administration($this->db))->write(function () use ($batch, $org, $scope, $actor, $branch, $date, $in, $out, $reason, $now): void {
            foreach ($batch as $employee => $item) {
                $this->proposeTimes($org, $scope, $actor, $employee, (int) $item['session'], $branch, $date,
                    $in, $out, $reason, $item['key'], $now, $item['original_out']);
            }
        });
    }

    public function proposeTimes(
        array $company, array $scope, int $actor, int $employeeId, int $sessionId, int $branch, string $date,
        string $in, string $out, string $reason, string $key, DateTimeImmutable $now, string $originalOut,
    ): string {
        $this->validateRequest($reason, $key);
        $admin = new Administration($this->db);
        return $admin->write(function () use (
            $admin, $company, $scope, $actor, $employeeId, $sessionId, $branch, $date, $in, $out, $reason, $key, $now, $originalOut
        ): string {
            $this->employees->lockForChange($scope, $employeeId);
            $employee = $this->employees->requireInOrganization($scope, $employeeId, true);
            $session = $this->sessions->findForEmployee($employee, $sessionId);
            $access = new AttendanceReviewAccess($this->db, $company, $actor);
            if (! $session || (int) $session['branch_id'] !== $branch || $session['work_date'] !== $date
                || ! $access->canPropose($employee, $branch)) {
                throw new DomainException('Choose an attendance record within your review scope.');
            }

            $zone = $session['timezone'];
            [$start, $end] = $this->requestedInterval(
                AttendanceCorrectionType::OTHER, $session, $session['out_utc'], $date . 'T' . $in, $date . 'T' . $out, $zone, true
            );
            if (strtotime($start) >= strtotime($end) || strtotime($end) > $now->getTimestamp()
                || substr($this->localMinute($end, $zone), 0, 10) !== $date) {
                throw new DomainException('Enter a Tap Out after Tap In on the same work date, no later than now.');
            }
            $previous = $this->corrections->replay($employee, $key);
            if ($previous !== null) {
                if ((int) ($previous['staff_submitted_by'] ?? 0) === $actor && (int) $previous['session_id'] === $sessionId
                    && $previous['in_utc'] === $start && $previous['out_utc'] === $end && $previous['reason'] === $reason) {
                    return $previous['status'];
                }
                throw new DomainException('Reload the record before submitting different times.');
            }
            if (($session['out_utc'] ?? '') !== $originalOut) {
                throw new DomainException('Tap Out changed. Refresh attendance before correcting this session.');
            }
            if ($session['in_utc'] === $start && $session['out_utc'] === $end) {
                throw new DomainException('Change Tap In or Tap Out before submitting a correction.');
            }
            $requestId = $this->recordPending($admin, $employee, $actor, [
                'staff_submitted_by' => $actor, 'session_id' => $sessionId, 'work_date' => $date, 'timezone' => $zone,
                'branch_id' => $branch, 'original_out_utc' => $session['out_utc'], 'in_utc' => $start, 'out_utc' => $end,
                'reason' => $reason, 'request_key' => $key, 'request_type' => $session['out_utc'] === null && $start === $session['in_utc']
                    ? AttendanceCorrectionType::MISSED_TAP_OUT : AttendanceCorrectionType::OTHER,
            ]);
            if (! $access->canApplyDirectly($employee, $branch)) {
                return 'pending';
            }
            // Keep the request and its audited decision in the same transaction and employee lock.
            $this->decide($company, $scope, [$branch], $actor, $requestId, 'approved', $reason);
            return 'approved';
        });
    }

    private function matchSession(array $employee, string $type, string $date, string $in, string $out): ?array
    {
        // Match a clear punch or overlap before falling back to a single recorded session on that date.
        $day = $this->sessions->forPeriod($employee, $date, $date);
        $exact = $overlapping = [];
        foreach ($day as $session) {
            $originalStart = $this->localMinute($session['in_utc'], $session['timezone']);
            $originalEnd = $this->localMinute($session['out_utc'], $session['timezone']);
            if ($originalStart === $in || $originalEnd === $out) {
                $exact[] = $session;
            }
            $startsBeforeEnd = $originalEnd === null ? (int) $session['open_slot'] === 1 : $in < $originalEnd;
            if ($out > $originalStart && $startsBeforeEnd) {
                $overlapping[] = $session;
            }
        }
        $matches = $exact === [] ? $overlapping : $exact;
        if (count($matches) > 1) {
            throw new DomainException('These times match more than one session. Enter the times for one work period.');
        }
        if ($matches !== []) {
            return $matches[0];
        }
        if ($type === AttendanceCorrectionType::MISSED_TAP_OUT) {
            $open = $this->sessions->openFor($employee);
            if (($open['work_date'] ?? null) === $date) {
                return $open;
            }
            if ($day === [] && $open !== null) {
                throw new DomainException('Your open Tap In is from ' . display_date($open['work_date']) . '. Use that date for both times.');
            }
        }
        if ($type === AttendanceCorrectionType::MISSING_DAY || $day === []) {
            return null;
        }
        if (count($day) === 1) {
            return $day[0];
        }
        throw new DomainException('Several sessions were recorded on ' . display_date($date) . '. Enter the actual times for one work period.');
    }

    private function requestedInterval(
        ?string $type, ?array $session, ?string $recordedEnd, string $in, string $out, string $zone, bool $useBothTimes,
    ): array {
        if (! $useBothTimes && $type === AttendanceCorrectionType::MISSING_DAY && $session !== null) {
            throw new DomainException('Select a work date without linking a recorded session for this request type.');
        }
        if (! $useBothTimes && in_array($type, [AttendanceCorrectionType::LATE_TAP_IN, AttendanceCorrectionType::MISSED_TAP_OUT], true) && $session === null) {
            throw new DomainException('Select the recorded attendance session for this request type.');
        }
        if (! $useBothTimes && $type === AttendanceCorrectionType::MISSED_TAP_OUT && $recordedEnd !== null) {
            throw new DomainException('This session already has a Tap Out. Choose Other time correction to change it.');
        }

        $keepCheckout = in_array($type, [AttendanceCorrectionType::MISSED_TAP_IN, AttendanceCorrectionType::LATE_TAP_IN], true);
        $recordedStart = $session['in_utc'] ?? null;
        // Preserve recorded seconds when the entered minute is unchanged.
        $keepsStart = $useBothTimes ? $in === $this->localMinute($recordedStart, $zone) : $type === AttendanceCorrectionType::MISSED_TAP_OUT;
        $keepsEnd = $useBothTimes ? $out === $this->localMinute($recordedEnd, $zone) : $keepCheckout && $recordedEnd !== null;
        $start = $keepsStart ? $recordedStart : AttendanceDates::utc($in, $zone);
        $end = $keepsEnd ? $recordedEnd : AttendanceDates::utc($out, $zone);
        if ($type === AttendanceCorrectionType::LATE_TAP_IN && $session !== null && $start >= $session['in_utc']) {
            throw new DomainException('Enter the actual start time before the recorded Tap In.');
        }
        return [$start, $end];
    }

    private function localMinute(?string $utc, string $zone): ?string
    {
        return $utc === null ? null : (new DateTimeImmutable($utc))->setTimezone(new DateTimeZone($zone))->format('Y-m-d\TH:i');
    }

    public function checkoutForOffboarding(
        array $company, array $scope, int $employeeId, int $actor, int $sessionId,
        string $actualEnd, string $reason, string $key, DateTimeImmutable $now, ?int $pendingId = null,
    ): void {
        $this->validateRequest($reason, $key);
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $company, $scope, $employeeId, $actor, $sessionId, $actualEnd, $reason, $key, $now, $pendingId): void {
            // Offboarding, punches and corrections share this employee lock.
            $this->employees->lockForChange($scope, $employeeId);
            $employee = $this->employees->requireInOrganization($scope, $employeeId);
            $session = $this->sessions->findForEmployee($employee, $sessionId);
            if ($session === null) {
                throw new DomainException('Select the open attendance session for this employee.');
            }
            (new AttendanceReviewAccess($this->db, $company, $actor))->requireReview(
                $employee, (int) $session['branch_id'], $this->employees->reportingManagerAccount($employee),
            );

            $end = AttendanceDates::utc($actualEnd, $session['timezone']);
            $checkoutKey = substr(hash('sha256', "offboarding-checkout:$actor:$key:$reason"), 0, 32);
            if ($session['out_key'] === $checkoutKey && $session['out_utc'] === $end) {
                return;
            }

            $notice = (new EmployeeOffboardingModel($this->db))->latest($employee);
            if (! $employee['active'] || ($notice['state'] ?? '') !== 'notice') {
                throw new DomainException('The employee must have an open offboarding notice.');
            }
            if ((int) $session['open_slot'] !== 1 || $session['out_utc'] !== null) {
                throw new DomainException('This attendance session is no longer open.');
            }
            $startTime = strtotime($session['in_utc']);
            $endTime = strtotime($end);
            if ($endTime <= $startTime || $endTime > $now->getTimestamp() || $endTime - $startTime > 86400) {
                throw new DomainException('Enter an actual end time after Tap In and no later than now, within 24 hours of Tap In.');
            }
            if (MissedCheckout::expired($session, new DateTimeImmutable($end))) {
                throw new DomainException('Enter the actual end time on the original work date.');
            }

            $pending = $this->corrections->pendingForSession($employee, $sessionId);
            if ($pending !== null && ($pending['offboarding_submitted_by'] ?? null) === null) {
                throw new DomainException('Review the pending attendance correction for this session before recording Tap Out.');
            }
            if ($pendingId !== (isset($pending['id']) ? (int) $pending['id'] : null)) {
                throw new DomainException('The pending checkout changed. Reload Offboarding before recording Tap Out.');
            }

            $this->validateInterval($employee, $sessionId, $session['in_utc'], $end, true);
            if (! $this->sessions->closeIfOpen($employee, $sessionId, $end, $checkoutKey, $session['work_report'] ?? '')) {
                throw new DomainException('This attendance session is no longer open.');
            }
            $auditScope = $scope + ['branch_id' => $session['branch_id']];
            $audit = ['employee_id' => $employeeId, 'work_date' => $session['work_date'], 'out_utc' => $end, 'reason' => $reason];
            $audit += $this->closeCheckoutBreak($employee, $sessionId, $end);
            if ($pendingId !== null) {
                // Preserve the earlier request as history. The authorized checkout is a separate recorded event.
                if (! $this->corrections->decide($employee, $pendingId, [
                    'status' => 'superseded', 'pending_slot' => null, 'decided_at' => Administration::now(),
                    'decision_reason' => 'An authorized user recorded Tap Out from Offboarding.',
                ])) {
                    throw new DomainException('The pending checkout changed. Reload Offboarding before recording Tap Out.');
                }
                $admin->record($actor, 'attendance_correction.superseded', $pendingId, $auditScope,
                    ['status' => 'pending'], ['status' => 'superseded', 'session_id' => $sessionId]);
            }
            $admin->record($actor, 'attendance.offboarding_checkout', $sessionId, $auditScope, ['out_utc' => null], $audit);
        });
    }

    public function decide(array $company, array $scope, ?array $branches, int $actor, int $id, string $decision, string $reason): void
    {
        if (! in_array($decision, ['approved', 'rejected'], true) || trim($reason) === '' || mb_strlen($reason) > 500) {
            throw new DomainException('Choose a decision and enter a reason of up to 500 characters.');
        }
        $target = $this->corrections->findRequest($scope, $id, $branches);
        if ($target === null) {
            throw new DomainException('Select a correction within your assigned scope.');
        }
        $employeeId = (int) $target['employee_id'];
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $company, $scope, $branches, $actor, $id, $employeeId, $decision, $reason): void {
            // Acquire the same write lock as Tap Out before reading the review snapshot.
            $this->employees->lockForChange($scope, $employeeId);
            $request = $this->corrections->findRequest($scope, $id, $branches);
            if ($request === null) {
                throw new DomainException('Select a correction within your assigned scope.');
            }
            $employee = $this->employees->requireInOrganization($scope, $employeeId);
            $access = new AttendanceReviewAccess($this->db, $company, $actor);
            if (! $access->canReviewCorrection($employee, $request, $this->employees->reportingManagerAccount($employee))) {
                throw new DomainException('You cannot review attendance for this employee.');
            }
            $offboardingSubmitter = $request['offboarding_submitted_by'] ?? null;
            if ($request['status'] !== 'pending') {
                if ($request['status'] === $decision && (int) $request['reviewer_id'] === $actor && $request['decision_reason'] === $reason) {
                    return;
                }
                throw new DomainException('This request has already been reviewed.');
            }
            $sessionId = $request['session_id'] === null ? null : (int) $request['session_id'];
            $offboardingCheckout = $offboardingSubmitter !== null;
            $closesOpenBreak = $sessionId !== null && $request['original_out_utc'] === null;
            if ($decision === 'approved') {
                if ($sessionId !== null) {
                    $session = $this->sessions->findForEmployee($employee, $sessionId);
                    if ($session === null || $session['out_utc'] !== $request['original_out_utc']) {
                        throw new DomainException('The original session changed. Reject this request and ask for a new one.');
                    }
                    if ($offboardingCheckout && ((int) $session['open_slot'] !== 1 || $session['in_utc'] !== $request['in_utc'])) {
                        throw new DomainException('The original session changed. Reject this request and review the attendance record.');
                    }
                }
                $this->validateInterval($employee, $sessionId, $request['in_utc'], $request['out_utc'], $offboardingCheckout, $closesOpenBreak);
            }

            if (! $this->corrections->decide($employee, $id, [
                'status' => $decision, 'pending_slot' => null, 'approved_slot' => $decision === 'approved' ? 1 : null,
                'reviewer_id' => $actor, 'decision_reason' => $reason, 'decided_at' => Administration::now(),
            ])) {
                throw new DomainException('This request has already been reviewed.');
            }
            $audit = [
                'status' => $decision, 'employee_id' => $employeeId, 'work_date' => $request['work_date'], 'session_id' => $sessionId,
                'request_type' => $request['request_type'] ?? null, 'proposed_out_utc' => $request['out_utc'],
                'reason' => $decision === 'approved' ? 'Correction approved. Review note saved on the request.' : 'Correction rejected. Review note saved on the request.',
            ];
            if ((int) $employee['user_id'] === $actor) {
                $audit['self_review'] = true;
            }
            if ((int) ($offboardingSubmitter ?? $request['staff_submitted_by'] ?? 0) === $actor) {
                $audit['hr_staff_decision'] = true;
            }
            if ($decision === 'approved' && $sessionId !== null) {
                if ($offboardingCheckout || $closesOpenBreak) {
                    $audit += $this->closeCheckoutBreak($employee, $sessionId, $request['out_utc']);
                }
                $this->sessions->releaseOpenSlot($employee, $sessionId);
            }
            $admin->record($actor, 'attendance_correction.' . $decision, $id, $scope + ['branch_id' => $request['branch_id']],
                ['status' => 'pending'], $audit);
        });
    }

    private function validateRequest(string $reason, string $key): void
    {
        if (! preg_match('/\A[a-f0-9]{32}\z/', $key) || trim($reason) === '' || mb_strlen($reason) > 500) {
            throw new DomainException('Enter a correction reason of up to 500 characters.');
        }
    }

    private function recordPending(Administration $admin, array $employee, int $actor, array $values): int
    {
        if ($this->corrections->pendingOn($employee, $values['work_date'])) {
            throw new DomainException('A correction for this work date is already awaiting review.');
        }
        $closesOpenBreak = $values['session_id'] !== null && $values['original_out_utc'] === null;
        $this->validateInterval($employee, $values['session_id'], $values['in_utc'], $values['out_utc'], false, $closesOpenBreak);

        $scope = [
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'],
            'employee_id' => $employee['id'], 'branch_id' => $values['branch_id'],
        ];
        $id = (int) $this->corrections->insert($scope + $values + [
            'status' => 'pending', 'pending_slot' => 1, 'created_at' => Administration::now(),
        ]);
        $admin->record($actor, 'attendance_correction.requested', $id, $scope, null, [
            'work_date' => $values['work_date'], 'session_id' => $values['session_id'], 'request_type' => $values['request_type'] ?? null,
            'proposed_out_utc' => $values['out_utc'], 'reason' => 'Correction submitted for review. Reason saved on the request.',
        ]);
        return (int) $id;
    }

    private function validateInterval(
        array $employee, ?int $sessionId, string $start, string $end, bool $offboardingCheckout, bool $closesOpenBreak = false,
    ): void {
        if ($sessionId !== null && $this->corrections->approvedForSession($employee, $sessionId)) {
            throw new DomainException('This session already has an approved correction. Contact HR for further review.');
        }
        if ($sessionId !== null && ! $offboardingCheckout) {
            foreach ((new AttendanceBreakModel($this->db))->forSessions($employee, [$sessionId]) as $break) {
                if ($closesOpenBreak && $break['end_utc'] === null) {
                    // An approved checkout closes a dangling break from the retired break workflow.
                    continue;
                }
                if ($break['end_utc'] === null || $break['start_utc'] < $start || $break['end_utc'] > $end) {
                    throw new DomainException('The correction must include all recorded breaks, and any open break must be ended first.');
                }
            }
        }
        $conflict = $this->sessions->overlappingSession($employee, $start, $end, $sessionId);
        if ($conflict !== null) {
            $localStart = (new DateTimeImmutable($conflict['effective_in']))->setTimezone(new DateTimeZone($conflict['timezone']));
            $label = $localStart->format('d-m-Y, H:i T');
            throw new DomainException("These times overlap the session that started on $label. Enter the times for one work period.");
        }
        if ($this->corrections->missedSessionOverlaps($employee, $start, $end)) {
            throw new DomainException('Attendance is already approved for part of this period. Check your attendance history before submitting another request.');
        }
    }

    private function closeCheckoutBreak(array $employee, int $sessionId, string $checkout): array
    {
        $breaks = new AttendanceBreakModel($this->db);
        $open = $breaks->openForSession($employee, $sessionId);
        if ($open === null) {
            return [];
        }

        // A break recorded after a backdated checkout contributes no time to the approved interval.
        $end = max($checkout, $open['start_utc']);
        $breakId = (int) $open['id'];
        if (! $breaks->close($employee, $sessionId, $breakId, bin2hex(random_bytes(16)), $end)) {
            throw new DomainException('The recorded break changed. Reload the attendance correction and try again.');
        }
        return ['closed_break_id' => $breakId, 'break_end_utc' => $end];
    }
}
