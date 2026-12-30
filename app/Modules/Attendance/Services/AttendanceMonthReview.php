<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Models\AttendanceMonthModel;
use App\Modules\Attendance\Models\AttendanceMonthReviewModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class AttendanceMonthReview
{
    public const READY = 'Ready for payroll';
    public const OPEN = 'Month open';
    public const ISSUES = 'Unresolved exceptions';
    public const REOPENED = 'Reopened';

    /** Use the full branch report, including pending leave, without manufacturing a human review. */
    public static function payrollState(
        array $report, ?array $latest, DateTimeImmutable $start, DateTimeImmutable $now
    ): string {
        return match (true) {
            $now < $start->modify('+1 month') => self::OPEN,
            $report['totals']['issues'] > 0 => self::ISSUES,
            ($latest['state'] ?? null) === 'reopened' => self::REOPENED,
            default => self::READY,
        };
    }

    public function __construct(private BaseConnection $db)
    {
    }

    public static function start(string $month, string $timezone): DateTimeImmutable
    {
        $date = $month . '-01';
        if (! AttendanceDates::validDate($date) || $month < '1000-01' || $month > '9999-11') {
            throw new DomainException('Choose a valid attendance month.');
        }
        return new DateTimeImmutable($date, new DateTimeZone($timezone));
    }

    public function canRecord(array $org, int $actor, int $branch): bool
    {
        $access = AdminAccess::organizationAccess($actor, $org);
        foreach (['leave', 'attendance', 'attendance_review'] as $permission) {
            $branches = AdminAccess::branchesFor($access, $permission);
            if ($branches !== null && ! in_array($branch, $branches, true)) {
                return false;
            }
        }
        return true;
    }

    public function report(array $scope, int $branch, DateTimeImmutable $start, int $actor, bool $includeRequests): array
    {
        $end = $start->modify('+1 month');
        $hash = hash_init('sha256');
        hash_update($hash, "attendance-month-v1|$branch|" . $start->format('Y-m-d|e') . "\n");
        $people = [];
        $issues = [];
        $ownEvidence = false;
        $totals = ['recordedDays' => 0, 'intervals' => 0, 'leave' => 0, 'issues' => 0];
        $facts = (new AttendanceMonthModel($this->db))->facts(
            $scope, $branch, $start->format('Y-m-d'), $end->format('Y-m-d'), $includeRequests,
        );

        foreach ($facts as $fact) {
            $employee = (int) $fact['employee_id'];
            $ownEvidence = $ownEvidence || (int) $fact['user_id'] === $actor;
            $people[$employee] ??= ['name' => $fact['employee_name'], 'days' => [], 'intervals' => 0, 'leave' => 0, 'issues' => 0];
            $kind = $fact['kind'];
            $issue = $this->issue($fact);
            if ($issue !== null) {
                $key = "$kind:{$fact['ref_id']}";
                if (! isset($issues[$key])) {
                    $issues[$key] = $fact + ['issue' => $issue];
                    $people[$employee]['issues']++;
                }
            } elseif (in_array($kind, ['session', 'correction'], true)) {
                $people[$employee]['intervals']++;
                $totals['intervals']++;
                $people[$employee]['days'][$fact['work_date']] = true;
            } elseif ($kind === 'leave') {
                $people[$employee]['leave']++;
                $totals['leave']++;
            }

            // Hash the facts needed for review. Names, reasons, work reports, and location evidence stay out of the receipt.
            $identity = array_map(static fn ($value): ?string => $value === null ? null : (string) $value, [
                $kind, $fact['ref_id'], $employee, $fact['work_date'], $fact['started'], $fact['ended'], $fact['detail'],
            ]);
            hash_update($hash, json_encode($identity, JSON_THROW_ON_ERROR) . "\n");
        }

        foreach ($people as &$person) {
            $person['recordedDays'] = count($person['days']);
            $totals['recordedDays'] += $person['recordedDays'];
            unset($person['days']);
        }
        unset($person);
        $totals['issues'] = count($issues);
        return [
            'people' => $people, 'issues' => array_values($issues), 'totals' => $totals, 'ownEvidence' => $ownEvidence,
            'hash' => hash_final($hash),
        ];
    }

    public function save(
        array $scope, int $branch, string $month, int $actor, string $action,
        int $expected, string $previewHash, string $reason, DateTimeImmutable $now,
    ): void {
        if (! in_array($action, ['reviewed', 'reopened'], true) || $reason === '' || mb_strlen($reason) > 250) {
            throw new DomainException('Choose a review action and enter a reason of up to 250 characters.');
        }

        $admin = new Administration($this->db);
        $organizations = new OrganizationReadModel($this->db);
        $reviews = new AttendanceMonthReviewModel($this->db);
        $admin->write(function () use ($scope, $branch, $month, $actor, $action, $expected, $previewHash, $reason, $now, $admin, $organizations, $reviews): void {
            // Serialize review revisions per company. Attendance edits remain separate and any later change invalidates the receipt.
            $organizations->lock($scope);
            $location = $organizations->activeBranch($scope, $branch);
            $company = $organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']);
            if ($location === null || $company === null || ! $this->canRecord($company, $actor, $branch)) {
                throw new DomainException('You do not have permission to update this attendance review.');
            }
            $start = self::start($month, $location['timezone']);
            $day = $start->format('Y-m-d');
            $latest = $reviews->latest($scope, $branch, $day);
            $revision = (int) ($latest['revision'] ?? 0);
            if ($latest !== null && $revision === $expected + 1 && $latest['state'] === $action
                && (int) $latest['actor_id'] === $actor && $latest['reason'] === $reason
                && ($action === 'reopened' || hash_equals($latest['source_hash'], $previewHash))) {
                return;
            }
            if ($revision !== $expected) {
                throw new DomainException('This review has changed. Reload the month before continuing.');
            }
            if ($action === 'reopened' && ($latest['state'] ?? '') !== 'reviewed') {
                throw new DomainException('Select a month with a recorded review to reopen.');
            }

            $report = $this->report($scope, $branch, $start, $actor, true);
            if ($action === 'reviewed') {
                $this->checkReview($report, $latest, $previewHash, $start, $now);
            }
            $new = [
                'month_start' => $day, 'revision' => $revision + 1, 'state' => $action, 'timezone' => $location['timezone'],
                'source_hash' => $report['hash'], 'totals' => json_encode($report['totals'], JSON_THROW_ON_ERROR),
                'actor_id' => $actor, 'reason' => $reason, 'recorded_at' => $now->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            ];
            $id = $reviews->insert($scope + ['branch_id' => $branch] + $new);
            $before = $latest === null ? null : ['revision' => $revision, 'state' => $latest['state']];
            $admin->record($actor, 'attendance_month.' . $action, (int) $id, $scope + ['branch_id' => $branch], $before, [
                'month_start' => $day, 'revision' => $new['revision'], 'state' => $action, 'reason' => $reason,
            ]);
        });
    }

    public function reviewBlock(array $report, DateTimeImmutable $start, DateTimeImmutable $now): ?string
    {
        return match (true) {
            $now < $start->modify('+1 month') => 'This branch’s month is still in progress.',
            $report['ownEvidence'] => 'Another reviewer must record the review for a month that includes your attendance or leave.',
            $report['totals']['issues'] > 0 => 'Resolve the pending requests and incomplete records before recording the review.',
            $report['people'] === [] => 'There are no attendance or approved leave records to review for this month.',
            default => null,
        };
    }

    private function checkReview(array $report, ?array $latest, string $previewHash, DateTimeImmutable $start, DateTimeImmutable $now): void
    {
        $block = $this->reviewBlock($report, $start, $now);
        if ($block !== null) {
            throw new DomainException($block);
        }
        if (! hash_equals($report['hash'], $previewHash)) {
            throw new DomainException('Attendance or leave changed since the preview. Reload and review the latest records.');
        }
        if (($latest['state'] ?? '') === 'reviewed' && hash_equals($latest['source_hash'], $report['hash'])) {
            throw new DomainException('This version of the month has already been reviewed.');
        }
    }

    private function issue(array $fact): ?string
    {
        return match ($fact['kind']) {
            'session' => $fact['ended'] === null ? 'missing_checkout'
                : ($fact['ended'] <= $fact['started'] ? 'invalid_interval' : null),
            'break' => $fact['ended'] === null ? 'open_break' : null,
            'emergency' => $fact['ended'] === null ? 'emergency_report_missing' : null,
            'correction' => $fact['detail'] === 'pending' ? 'pending_correction'
                : ($fact['ended'] <= $fact['started'] ? 'invalid_interval' : null),
            'leave_request' => $fact['detail'] === 'cancel_pending' ? 'pending_cancellation' : 'pending_leave',
            default => null,
        };
    }
}
