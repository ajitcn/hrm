<?php

namespace App\Modules\Leave\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Leave\Models\LeaveRuleModel;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class LeaveRules
{
    public const MODES = [
        'accrual' => ['disabled' => 'Disabled', 'monthly' => 'Monthly accrual', 'annual' => 'Annual grant on 1 January'],
        'carry' => ['disabled' => 'Disabled', 'capped' => 'Capped carry-forward', 'expire' => 'No carry-forward · expire unused days'],
        'comp_off' => ['disabled' => 'Disabled', 'holiday' => 'Holidays', 'weekly_off' => 'Weekly days off', 'both' => 'Holidays and weekly days off'],
        'routing' => ['standard' => 'Standard reviewer access', 'manager' => 'Reporting manager', 'named' => 'Named reviewer',
            'two_stage' => 'Reporting manager, then named reviewer'],
    ];

    public function __construct(private BaseConnection $db)
    {
    }

    public static function submissionMode(string $mode): string
    {
        return $mode === 'two_stage' && config('Approvals')->singleLevel ? 'standard' : $mode;
    }

    public function effective(array $scope, int $branch, int $type, string $kind, string $date): ?array
    {
        $model = new LeaveRuleModel($this->db);
        $rule = $model->effective($scope, $branch, $type, $kind, $date);
        return ($rule['settings']['mode'] ?? null) === 'inherit' ? $model->effective($scope, null, $type, $kind, $date) : $rule;
    }

    public function save(array $company, array $scope, int $actor, array $input, DateTimeImmutable $now): void
    {
        $kind = $input['kind'] ?? '';
        $mode = $input['mode'] ?? '';
        $date = $input['effective_date'] ?? '';
        $reason = $input['reason'] ?? '';
        if (! is_string($kind) || ! isset(self::MODES[$kind]) || ! is_string($mode)
            || (! isset(self::MODES[$kind][$mode]) && $mode !== 'inherit')
            || ! is_string($date) || ! AttendanceDates::validDate($date) || ! is_string($reason)) {
            throw new DomainException('Choose a valid rule, mode and effective date.');
        }
        if ($kind === 'routing' && self::submissionMode($mode) !== $mode) {
            throw new DomainException('Choose a single-level approval rule.');
        }
        self::requireReason($reason);
        $typeId = self::integer($input['type_id'] ?? null, 1, PHP_INT_MAX);
        $branchId = self::integer($input['branch'] ?? null, 0, PHP_INT_MAX);
        $expected = self::integer($input['revision'] ?? null, 0, PHP_INT_MAX);
        if ($mode === 'inherit' && $branchId === 0) {
            throw new DomainException('Only branch rules can inherit.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $company, $scope, $actor, $input, $now, $kind, $mode, $date, $reason, $typeId, $branchId, $expected): void {
            $orgs = new OrganizationReadModel($this->db);
            $orgs->lock($scope);
            (new LeaveReviewAccess($this->db, $company, $actor))->requireManagement();
            $branch = $branchId === 0 ? null : ($orgs->activeBranch($scope, $branchId) ?? throw new DomainException('Select an active branch.'));
            $today = $now->setTimezone(new DateTimeZone($branch['timezone'] ?? $company['timezone']))->format('Y-m-d');
            $type = (new LeaveTypeModel($this->db))->findScoped($scope, $typeId);
            if ($date < $today || $type === null || $type['archived_at'] !== null || ($kind !== 'routing' && ! $type['balance_required'])) {
                throw new DomainException('Choose today or a future date and an eligible active leave type. Balance rules require a tracked type.');
            }
            $settings = $this->settings($company, $branchId, $kind, $mode, $input);
            $model = new LeaveRuleModel($this->db);
            $before = $model->effective($scope, $branchId ?: null, $typeId, $kind, $date, true);
            if (($before['effective_date'] ?? null) === $date && $before['settings'] === $settings) {
                return;
            }
            if ($expected !== (int) ($before['id'] ?? 0)) {
                throw new DomainException('The rule changed. Reload the current revision before saving.');
            }
            $id = (int) $model->insert($scope + [
                'branch_id' => $branchId ?: null, 'type_id' => $typeId, 'kind' => $kind, 'effective_date' => $date,
                'settings' => json_encode($settings, JSON_THROW_ON_ERROR), 'created_at' => Administration::now(), 'actor_id' => $actor,
            ]);
            $admin->record($actor, 'leave_rule.' . $kind, $id, $scope + ['branch_id' => $branchId ?: null], $before['settings'] ?? null,
                ['type_id' => $typeId, 'effective_date' => $date, 'settings' => $settings, 'reason' => $reason]);
        });
    }

    private function settings(array $company, int $branch, string $kind, string $mode, array $input): array
    {
        $settings = ['mode' => $mode];
        if ($kind === 'routing' && $mode !== 'inherit') {
            if (in_array($mode, ['named', 'two_stage'], true)) {
                $settings['reviewer_id'] = $this->reviewer($company, $branch, $input['reviewer_id'] ?? null);
            }
            if (($input['escalation_hours'] ?? '') !== '' || ($input['escalation_user_id'] ?? '') !== '') {
                $settings['escalation_hours'] = self::integer($input['escalation_hours'] ?? null, 1, 720);
                $settings['escalation_user_id'] = $this->reviewer($company, $branch, $input['escalation_user_id'] ?? null);
                if (($settings['reviewer_id'] ?? null) === $settings['escalation_user_id']) {
                    throw new DomainException('Choose a different escalation reviewer.');
                }
            }
            return $settings;
        }
        if (in_array($mode, ['disabled', 'inherit'], true)) {
            return $settings;
        }
        if ($mode !== 'expire') {
            $settings['units'] = self::positiveHalfDays($input['days'] ?? null);
        }
        if (in_array($kind, ['accrual', 'carry'], true) && ($input['scheduled'] ?? null) === '1') {
            $settings['scheduled'] = true;
        }
        if ($kind === 'comp_off') {
            $settings['minutes'] = self::integer($input['minutes'] ?? null, 1, 1440);
            if (($input['expiry_days'] ?? '') !== '') {
                $settings['expiry_days'] = self::integer($input['expiry_days'], 1, 366);
            }
        }
        return $settings;
    }

    private function reviewer(array $company, int $branch, mixed $value): int
    {
        $reviewer = self::integer($value, 1, PHP_INT_MAX);
        $account = auth()->getProvider()->findById($reviewer);
        if ($account === null || ! $account->isActivated() || $account->isBanned()
            || ! (new LeaveReviewAccess($this->db, $company, $reviewer))->covers($branch)) {
            throw new DomainException('Choose a reviewer with leave review access for this scope.');
        }
        return $reviewer;
    }

    public static function requireReason(string $reason): void
    {
        if (trim($reason) === '' || mb_strlen($reason) > 500) {
            throw new DomainException('Enter a reason of up to 500 characters.');
        }
    }

    private static function positiveHalfDays(mixed $value): int
    {
        if (! is_string($value) || ! preg_match('/\A(\d{1,3})(?:\.(0|00|5|50))?\z/', $value, $parts)) {
            throw new DomainException('Enter days in half-day increments.');
        }
        $units = (int) $parts[1] * 2 + (int) str_starts_with($parts[2] ?? '', '5');
        return self::integer($units, 1, 732);
    }

    public static function integer(mixed $value, int $min, int $max): int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if ($number === false || (! is_string($value) && ! is_int($value))) {
            throw new DomainException('Choose a valid value in the stated range.');
        }
        return $number;
    }
}
