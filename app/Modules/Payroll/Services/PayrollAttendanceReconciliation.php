<?php

namespace App\Modules\Payroll\Services;

use App\Libraries\RecordQuery;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Services\AttendanceMonthReview;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Payroll\Models\PayrollAttendanceEventModel;
use App\Modules\Payroll\Models\PayrollAttendanceLineModel;
use App\Modules\Payroll\Models\PayrollAttendanceSheetModel;
use App\Modules\Payroll\Models\PayrollDraftRunModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DomainException;

final class PayrollAttendanceReconciliation
{
    public const PERMISSIONS = ['employees', 'payroll_inputs', 'attendance', 'leave'];
    public const REVIEW = 'payroll_attendance_review';

    private PayrollAttendanceSheetModel $sheets;
    private PayrollAttendanceLineModel $lines;
    private PayrollAttendanceEventModel $events;

    public function __construct(private BaseConnection $db)
    {
        $this->sheets = new PayrollAttendanceSheetModel($db);
        $this->lines = new PayrollAttendanceLineModel($db);
        $this->events = new PayrollAttendanceEventModel($db);
    }

    public function draft(array $scope, int $draftId): array
    {
        $record = (new PayrollDraftRunModel($this->db))->record($scope, $draftId);
        if ($record === null) {
            throw new DomainException('Payroll draft unavailable.');
        }
        return [$record, (new PayrollDraftRuns($this->db))->read($record)];
    }

    public function workflow(array $scope, int $draftId, int $actor, string $action, int $expected, string $reason, DateTimeImmutable $now, ?string $leavePay = null): void
    {
        if (! in_array($action, ['open', 'lock', 'restart', 'reopen'], true) || $reason === '' || mb_strlen($reason) > 250) {
            throw new DomainException('Select a worksheet action and enter a reason of up to 250 characters.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $draftId, $actor, $action, $expected, $reason, $now, $admin, $leavePay): void {
            $organizations = new OrganizationReadModel($this->db);
            $organizations->lock($scope);
            // Payroll attendance and payslip changes use the same employee row locks.
            (new EmployeeModel($this->db))->lockOrganizationForPayroll($scope);
            [$company, $permissions] = $this->requireScope($scope, $actor);
            [, $snapshot] = $this->draft($scope, $draftId);
            $month = $snapshot['month'];
            if (in_array($action, ['lock', 'reopen'], true) && ! in_array(self::REVIEW, $permissions, true)) {
                throw new DomainException('Payroll attendance review permission is required.');
            }
            $sheet = $this->sheets->forDraft($scope, $draftId);
            $last = $sheet === null ? null : $this->events->latest($scope, (int) $sheet['id']);
            $version = (int) ($sheet['version'] ?? 0);
            if ($last !== null && $version === $expected + 1 && $last['action'] === $this->eventName($action)
                && (int) $last['actor_id'] === $actor && $last['reason'] === $reason) {
                return;
            }
            if ($version !== $expected || ! $this->validAction($action, $sheet)) {
                throw new DomainException('The worksheet changed. Reload it before continuing.');
            }
            if ($this->sheets->hasFiledPayslip($scope, $month)) {
                throw new DomainException('This payroll month has a final lock or a payslip under review or published.');
            }
            if ($snapshot['people'] === []) {
                throw new DomainException('The payroll draft has no employee records to reconcile.');
            }

            $evidence = (new PayrollAttendanceEvidence($this->db))->assess($scope, $company, $snapshot, $actor, $now);
            if ($action !== 'reopen' && $evidence['block'] !== null) {
                throw new DomainException($evidence['block']);
            }
            if ($action !== 'lock' && $leavePay !== null) {
                if (! isset(PayrollDayAutomation::LEAVE[$leavePay])) {
                    throw new DomainException('Choose how approved leave should be treated.');
                }
                $evidence['leavePay'] = $leavePay;
            }
            if ($action === 'open') {
                $values = [
                    'draft_id' => $draftId, 'month_start' => $month, 'cycle' => 1, 'version' => 1, 'active_slot' => null,
                    'evidence_json' => $this->encode($evidence),
                ];
                $sheet = ['id' => (int) $this->sheets->insert($scope + $values)] + $values;
                $this->recordEvent($admin, $scope, $sheet, 'opened', $actor, $reason, null);
                if ($leavePay !== null) {
                    $this->prepare($scope, $actor, $snapshot, $sheet, $evidence, $now, $admin);
                }
                return;
            }

            $payload = $action === 'lock' ? $this->lockPayload($scope, $sheet, $snapshot, $evidence, $now) : null;
            $values = [
                'cycle' => (int) $sheet['cycle'] + ($action === 'lock' ? 0 : 1), 'version' => $version + 1,
                'active_slot' => $action === 'lock' ? 1 : null, 'evidence_json' => $this->encode($evidence),
            ];
            if (! $this->sheets->revise($scope, $sheet, $values)) {
                throw new DomainException('The worksheet changed. Reload it before continuing.');
            }
            $this->recordEvent($admin, $scope, $values + $sheet, $this->eventName($action), $actor, $reason, $payload);
            if ($action !== 'lock' && $leavePay !== null) {
                $this->prepare($scope, $actor, $snapshot, $values + $sheet, $evidence, $now, $admin);
            }
        });
    }

    public function changeLine(array $scope, int $draftId, string $candidate, int $actor, array $input): void
    {
        $action = $input['action'] ?? null;
        $reason = is_string($input['reason'] ?? null) ? trim($input['reason']) : '';
        $cycle = RecordQuery::positiveId($input['cycle'] ?? null);
        $revision = filter_var($input['revision'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if (! in_array($action, ['submit', 'approve', 'return'], true) || $reason === '' || mb_strlen($reason) > 250
            || $cycle === null || $revision === false) {
            throw new DomainException('Choose a line action and enter a reason of up to 250 characters.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $draftId, $candidate, $actor, $input, $action, $reason, $cycle, $revision, $admin): void {
            (new OrganizationReadModel($this->db))->lock($scope);
            [$company, $permissions] = $this->requireScope($scope, $actor);
            [, $snapshot] = $this->draft($scope, $draftId);
            $person = $snapshot['people'][$candidate] ?? null;
            $sheet = $this->sheets->forDraft($scope, $draftId);
            if ($person === null || $sheet === null || (int) $sheet['cycle'] !== $cycle || $sheet['active_slot'] !== null) {
                throw new DomainException('The worksheet or its review cycle changed. Reload the selected record.');
            }
            $subject = $this->subjectAccount($scope, $person, true);
            if ($subject === $actor || $this->sheets->hasFiledPayslip($scope, $sheet['month_start'])) {
                throw new DomainException('A different payroll administrator must handle your attendance, and filed months cannot be edited.');
            }
            $last = $this->lines->latest($scope, $sheet, $candidate);
            $values = $this->lineValues($scope, $company, $sheet, $person, $last, $actor, $action, $input);
            $state = ['submit' => 'pending', 'approve' => 'approved', 'return' => 'returned'][$action];
            $current = (int) ($last['revision'] ?? 0);
            $canReview = in_array(self::REVIEW, $permissions, true);
            if ($action !== 'submit' && (! $canReview || $last === null || (int) $last['prepared_by'] === $actor)) {
                throw new DomainException('A different authorized reviewer must decide this line.');
            }
            if ($current === $revision + 1 && $last !== null && $last['state'] === $state && (int) $last['actor_id'] === $actor
                && $last['reason'] === $reason && $this->sameLine($last, $values)) {
                return;
            }
            if ($current !== $revision || ! in_array($action, $this->lineActions($last, $actor, $canReview, $subject), true)) {
                throw new DomainException('This line changed or its action is unavailable.');
            }
            $this->recordLine($admin, $scope, $sheet, $candidate, $revision, $values, $state, $actor, $reason);
        });
    }

    private function recordLine(
        Administration $admin, array $scope, array $sheet, string $candidate, int $revision,
        array $values, string $state, int $actor, string $reason,
    ): void {
        $cycle = (int) $sheet['cycle'];
        $id = $this->lines->insert($scope + $values + [
            'sheet_id' => $sheet['id'], 'cycle' => $cycle, 'candidate_key' => $candidate, 'revision' => $revision + 1,
            'state' => $state, 'actor_id' => $actor, 'reason' => $reason, 'recorded_at' => Administration::now(),
        ]);
        $admin->record($actor, 'payroll_attendance.line_' . $state, (int) $id, $scope, null, [
            'sheet_id' => (int) $sheet['id'], 'cycle' => $cycle, 'revision' => $revision + 1, 'state' => $state,
        ]);
    }

    private function prepare(
        array $scope, int $actor, array $snapshot, array $sheet, array $evidence, DateTimeImmutable $now, Administration $admin,
    ): void {
        $results = (new PayrollDayAutomation($this->db))->calculate($scope, $snapshot, $evidence, $now);
        $self = (new EmployeeModel($this->db))->idForAccount($scope, $actor);
        $reason = 'Calculated from attendance and days off. Approved leave: ' . PayrollDayAutomation::LEAVE[$evidence['leavePay']];
        $values = [];
        foreach ($results as $key => $result) {
            if (isset($result['values']) && (int) $snapshot['people'][$key]['id'] !== $self) {
                $values[$key] = $result['values'];
            }
        }
        $this->saveAutomatic($scope, $actor, $sheet, $evidence, $values, $reason, $admin);
    }

    private function saveAutomatic(
        array $scope, int $actor, array $sheet, array $evidence, array $records, string $reason, Administration $admin,
    ): void {
        foreach ($records as $key => $values) {
            $this->recordLine($admin, $scope, $sheet, $key, 0, $values + ['prepared_by' => $actor], 'pending', $actor, $reason);
            $evidence['automatic'][$key] = true;
        }
        if (isset($evidence['automatic']) && $this->encode($evidence) !== $sheet['evidence_json']
            && ! $this->sheets->revise($scope, $sheet, ['evidence_json' => $this->encode($evidence)])) {
            throw new DomainException('Worksheet changed. Reload payable days.');
        }
    }

    public function queue(array $scope, int $actor, bool $review, array $snapshot, array $sheet, array $lines): array
    {
        $baseline = json_decode($sheet['evidence_json'], true, flags: JSON_THROW_ON_ERROR);
        $results = (new PayrollDayAutomation($this->db))->calculate($scope, $snapshot, $baseline, new DateTimeImmutable());
        $self = (new EmployeeModel($this->db))->idForAccount($scope, $actor);
        $approve = $prepare = $exceptions = [];
        $waiting = $units = 0;
        foreach ($results as $key => $result) {
            $line = $lines[$key] ?? null;
            if (($line['state'] ?? '') === 'approved') {
                continue;
            }
            $own = ! $snapshot['people'][$key]['draft'] && (int) $snapshot['people'][$key]['id'] === $self;
            if ($line === null && isset($result['values']) && ! $own) {
                $prepare[$key] = $result['values'];
            } elseif ($line !== null && isset($baseline['automatic'][$key], $result['values']) && (int) $line['revision'] === 1
                && $line['state'] === 'pending' && $this->sameLine($line, $result['values'])) {
                if ($review && ! $own && (int) $line['prepared_by'] !== $actor) {
                    $approve[$key] = (int) $line['id'];
                    $units += (int) $line['payable_units'];
                } else {
                    $waiting++;
                }
            } else {
                $exceptions[$key] = match (true) {
                    $own => 'Another administrator must handle this record',
                    ($line['state'] ?? '') === 'returned' => 'Returned for correction',
                    ($line['state'] ?? '') === 'pending' => 'Individual decision required',
                    default => implode(' · ', array_unique($result['issues'])),
                };
            }
        }
        $hash = hash('sha256', $this->encode([$sheet['id'], $sheet['cycle'], $baseline['hash'], $prepare, $approve]));
        return compact('prepare', 'approve', 'exceptions', 'waiting', 'hash') + [
            'days' => PayrollAttendanceDays::label($units),
            'leave' => PayrollDayAutomation::LEAVE[$baseline['leavePay'] ?? 'review'],
        ];
    }

    public function batch(array $scope, int $draftId, int $actor, string $action, string $hash, string $reason): void
    {
        if (! in_array($action, ['prepare_all', 'approve_all'], true) || trim($reason) === '' || mb_strlen($reason) > 250) {
            throw new DomainException('Choose an action and enter a reason.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $draftId, $actor, $action, $hash, $reason, $admin): void {
            (new OrganizationReadModel($this->db))->lock($scope);
            (new EmployeeModel($this->db))->lockOrganizationForPayroll($scope);
            [$company, $permissions] = $this->requireScope($scope, $actor);
            $review = in_array(self::REVIEW, $permissions, true);
            [, $snapshot] = $this->draft($scope, $draftId);
            $sheet = $this->sheets->forDraft($scope, $draftId);
            if (! $sheet || $sheet['active_slot'] !== null || ($action === 'approve_all' && ! $review)
                || $this->sheets->hasFiledPayslip($scope, $snapshot['month'])) {
                throw new DomainException('This payroll action is unavailable.');
            }
            $now = new DateTimeImmutable();
            $baseline = json_decode($sheet['evidence_json'], true, flags: JSON_THROW_ON_ERROR);
            $fresh = (new PayrollAttendanceEvidence($this->db))->assess($scope, $company, $snapshot, $actor, $now);
            if ($fresh['block'] !== null || ! hash_equals($baseline['hash'], $fresh['hash'])) {
                throw new DomainException('Attendance evidence changed. Refresh the worksheet before continuing.');
            }
            $lines = $this->lines->current($scope, $sheet);
            $queue = $this->queue($scope, $actor, $review, $snapshot, $sheet, $lines);
            if (! hash_equals($queue['hash'], $hash) || ! $queue[$action === 'prepare_all' ? 'prepare' : 'approve']) {
                throw new DomainException('These records have changed or were already processed. Reload payable days.');
            }
            if ($action === 'prepare_all') {
                $this->saveAutomatic($scope, $actor, $sheet, $baseline, $queue['prepare'], $reason, $admin);
                return;
            }
            foreach ($queue['approve'] as $key => $id) {
                $values = array_intersect_key($lines[$key], array_flip([
                    'day_codes', 'eligible_units', 'leave_units', 'absence_units', 'payable_units', 'prepared_by',
                ]));
                $this->recordLine($admin, $scope, $sheet, $key, 1, $values, 'approved', $actor, $reason);
            }
        });
    }

    public function subjectAccount(array $scope, array $person, bool $lock = false): ?int
    {
        if ($person['draft']) {
            return null;
        }
        $model = new EmployeeModel($this->db);
        if ($lock) {
            $model->lockForChange($scope, (int) $person['id']);
        }
        return (int) $model->requireInOrganization($scope, (int) $person['id'])['user_id'];
    }

    /** Continue the current task without mixing preparation and independent review. */
    public function nextCandidate(array $scope, int $draftId, int $actor, string $action): ?string
    {
        [, $permissions] = $this->requireScope($scope, $actor);
        $sheet = $this->sheets->forDraft($scope, $draftId);
        if ($sheet === null || $sheet['active_slot'] !== null) {
            return null;
        }

        [, $snapshot] = $this->draft($scope, $draftId);
        $lines = $this->lines->current($scope, $sheet);
        $canReview = in_array(self::REVIEW, $permissions, true);
        $queue = $this->queue($scope, $actor, $canReview, $snapshot, $sheet, $lines);
        return $this->findCandidate($scope, array_intersect_key($snapshot['people'], $queue['exceptions']), $lines, $actor, $action, $canReview);
    }

    public function findCandidate(array $scope, array $people, array $lines, int $actor, string $action, bool $canReview): ?string
    {
        foreach ($people as $key => $person) {
            $last = $lines[$key] ?? null;
            $state = $last['state'] ?? null;
            $needsWork = $action === 'submit' ? ($state === null || $state === 'returned') : $state === 'pending';
            if (! $needsWork || ($state === 'pending' && (! $canReview || (int) $last['prepared_by'] === $actor))) {
                continue;
            }
            $allowed = $this->lineActions($last, $actor, $canReview, $this->subjectAccount($scope, $person));
            if (in_array($action, $allowed, true)) {
                return $key;
            }
        }
        return null;
    }

    public function lineActions(?array $last, int $actor, bool $canReview, ?int $subject): array
    {
        if ($subject === $actor || ($last['state'] ?? '') === 'approved') {
            return [];
        }
        if (($last['state'] ?? '') !== 'pending' || (int) $last['prepared_by'] === $actor) {
            return ['submit'];
        }
        return $canReview ? ['approve', 'return'] : [];
    }

    private function lockPayload(array $scope, array $sheet, array $snapshot, array $evidence, DateTimeImmutable $now): string
    {
        $baseline = json_decode($sheet['evidence_json'], true, flags: JSON_THROW_ON_ERROR);
        if (! hash_equals($baseline['hash'], $evidence['hash'])) {
            throw new DomainException('Attendance evidence changed. Restart the review before locking this period.');
        }
        if ($this->sheets->lockedForMonth($scope, $sheet['month_start']) !== null) {
            throw new DomainException('A worksheet is already locked for this payroll month. Reopen that worksheet first.');
        }
        $current = $this->lines->current($scope, $sheet);
        $month = AttendanceMonthReview::start(substr($sheet['month_start'], 0, 7), $evidence['timezone']);
        $calendar = (new PayrollWeeklyOff($this->db))->calendar($scope, $month, $now, sheet: $sheet);
        $automatic = empty($baseline['automatic']) ? []
            : (new PayrollDayAutomation($this->db))->calculate($scope, $snapshot, $baseline, $now);
        $frozen = [];
        foreach ($snapshot['people'] as $key => $person) {
            if (($current[$key]['state'] ?? '') !== 'approved') {
                throw new DomainException('Every candidate needs a separate review before the period can be locked.');
            }
            if (isset($baseline['automatic'][$key]) && (int) $current[$key]['revision'] === 2
                && (! isset($automatic[$key]['values']) || ! $this->sameLine($current[$key], $automatic[$key]['values']))) {
                throw new DomainException('Automatic payable days changed. Restart the review before locking.');
            }
            if (! $person['draft'] && $current[$key]['day_codes'] !== null) {
                // Require a new review if effective schedules changed after the reviewed line was saved.
                $days = json_decode($current[$key]['day_codes'], true, flags: JSON_THROW_ON_ERROR);
                $offDays = $calendar['off'][$person['id']] ?? [];
                $hours = $calendar['hours'][$person['id']] ?? [];
                foreach ($days as $day => $code) {
                    if ($code !== 'outside' && isset($calendar['issues'][$person['id']][$day])) {
                        throw new DomainException('Resolve the contracted hours or weekly-off pattern before locking payroll.');
                    }
                    if (isset($hours[$day]) && $code !== 'outside' && PayrollAttendanceDays::hoursCode($hours[$day], $code) !== $code) {
                        throw new DomainException('Working hours changed. Restart attendance reconciliation and review the affected lines.');
                    }
                    if (($code === 'weekly_off' && ! isset($offDays[$day]))
                        || (isset($offDays[$day]) && ! in_array($code, ['weekly_off', 'outside'], true))) {
                        throw new DomainException('Weekly-off assignments changed. Restart attendance reconciliation and review the affected employee lines.');
                    }
                }
            }
            $frozen[$key] = array_intersect_key($current[$key], array_flip([
                'id', 'revision', 'prepared_by', 'actor_id', 'day_codes', 'eligible_units', 'leave_units', 'absence_units', 'payable_units',
            ]));
            if (! $person['draft'] && $current[$key]['day_codes'] !== null && $hours !== []) {
                $frozen[$key]['hourRules'] = array_diff_key($hours, array_filter($days, static fn ($dayCode) => $dayCode === 'outside'));
            }
        }
        return $this->encode([
            'format' => 1, 'draft_id' => (int) $sheet['draft_id'], 'month' => $sheet['month_start'],
            'timezone' => $evidence['timezone'], 'branches' => $evidence['branches'], 'lines' => $frozen,
        ]);
    }

    private function lineValues(array $scope, array $company, array $sheet, array $person, ?array $last, int $actor, string $action, array $input): array
    {
        if ($action === 'submit') {
            $month = AttendanceMonthReview::start(substr($sheet['month_start'], 0, 7), $company['timezone']);
            $calculator = new PayrollAttendanceDays();
            if (! $person['draft'] && ($input['mode'] ?? null) === 'include') {
                $employee = (int) $person['id'];
                $calendar = (new PayrollWeeklyOff($this->db))->calendar($scope, $month, new DateTimeImmutable(), $employee, $sheet);
                // Neither a blanket fill nor an hours rule decides the pay treatment of mixed leave.
                $calculator->requireLeaveDecisions($input, $calendar['leaveReview'][$employee] ?? []);
                $input = $calculator->applyWeeklyOff($input, $calendar['off'][$employee] ?? []);
                foreach ($calendar['issues'][$employee] ?? [] as $day => $issue) {
                    if (($input['days'][$day] ?? '') !== 'outside') {
                        throw new DomainException("Day $day requires review. $issue before submitting payroll.");
                    }
                }
                $input = $calculator->applyHours($input, $calendar['hours'][$employee] ?? []);
            }
            return $calculator->allocation($month, $person['draft'], $input) + ['prepared_by' => $actor];
        }
        return array_intersect_key($last ?? [], array_flip([
            'day_codes', 'eligible_units', 'leave_units', 'absence_units', 'payable_units', 'prepared_by',
        ]));
    }

    private function sameLine(array $last, array $fields): bool
    {
        foreach ($fields as $key => $value) {
            if ((string) $value !== (string) $last[$key]) {
                return false;
            }
        }
        return true;
    }

    private function requireScope(array $scope, int $actor): array
    {
        $company = (new OrganizationReadModel($this->db))->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
        $permissions = $company === null ? [] : AdminAccess::organizationAccess($actor, $company)['company'];
        if (array_diff(self::PERMISSIONS, $permissions) !== []) {
            throw new DomainException('Company-wide employee, payroll, attendance and leave access is required.');
        }
        return [$company, $permissions];
    }

    private function validAction(string $action, ?array $sheet): bool
    {
        return match ($action) {
            'open' => $sheet === null,
            'reopen' => $sheet !== null && $sheet['active_slot'] !== null,
            default => $sheet !== null && $sheet['active_slot'] === null,
        };
    }

    private function eventName(string $action): string
    {
        return ['open' => 'opened', 'lock' => 'locked', 'restart' => 'restarted', 'reopen' => 'reopened'][$action];
    }

    private function recordEvent(Administration $admin, array $scope, array $sheet, string $action, int $actor, string $reason, ?string $payload): void
    {
        $this->events->insert($scope + [
            'sheet_id' => $sheet['id'], 'version' => $sheet['version'], 'cycle' => $sheet['cycle'], 'actor_id' => $actor,
            'action' => $action, 'reason' => $reason, 'payload' => $payload, 'recorded_at' => Administration::now(),
        ]);
        $admin->record($actor, 'payroll_attendance.' . $action, (int) $sheet['id'], $scope, null, [
            'draft_id' => (int) $sheet['draft_id'], 'month_start' => $sheet['month_start'],
            'version' => (int) $sheet['version'], 'cycle' => (int) $sheet['cycle'],
        ]);
    }

    private function encode(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR);
    }
}
