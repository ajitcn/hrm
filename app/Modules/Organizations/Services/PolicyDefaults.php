<?php

namespace App\Modules\Organizations\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Attendance\Services\WorkingHoursPolicy;
use App\Modules\Employees\Services\EmployeeOnboardingProfile;
use App\Modules\Employees\Services\WeeklyOffPattern;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Models\PolicyDefaultsModel;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class PolicyDefaults
{
    private PolicyDefaultsModel $revisions;
    private OrganizationReadModel $organizations;

    public function __construct(private BaseConnection $db)
    {
        $this->revisions = new PolicyDefaultsModel($db);
        $this->organizations = new OrganizationReadModel($db);
    }

    public function organizationToday(array $org, ?array $branch): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone($branch['timezone'] ?? $org['timezone'])))->format('Y-m-d');
    }

    public function onDate(array $scope, ?int $branch, string $kind, string $date): array
    {
        $company = $this->revision($scope, null, $kind, $date)['settings'];
        $override = $branch === null ? [] : $this->revision($scope, $branch, $kind, $date)['settings'];

        return $override + $company;
    }

    public function revision(array $scope, ?int $branch, string $kind, string $date): array
    {
        $revision = $this->revisions->onDate($scope, $branch, $kind, $date);
        return [
            'id' => (int) ($revision['id'] ?? 0),
            'effective_date' => $revision['effective_date'] ?? null,
            'settings' => $revision === null ? [] : json_decode($revision['settings'], true, flags: JSON_THROW_ON_ERROR),
        ];
    }

    public function effectiveDates(array $scope, ?int $branch, string $kind): array
    {
        return array_column($this->revisions->revisions($scope, $branch, $kind), 'effective_date');
    }

    public function assignments(array $scope, array $branch, string $start): array
    {
        $date = AttendanceDates::validDate($start) ? $start : $this->organizationToday($branch, null);
        $work = $this->onDate($scope, (int) $branch['id'], 'work', $date);
        $catalog = $this->catalog($scope);
        $assignments = [];
        foreach (EmployeeOnboardingProfile::ASSIGNMENTS as $kind => $label) {
            $field = $kind . '_id';
            $value = $work[$field] ?? null;
            // Revisions retain historical IDs. A removed master cannot be applied to a new employee.
            $assignments[$field] = isset($catalog[$kind][$value]) ? $value : null;
        }
        return $assignments;
    }

    public function catalog(array $scope): array
    {
        $catalog = [];
        foreach ($this->organizations->catalog($scope) as $master) {
            if (isset(EmployeeOnboardingProfile::ASSIGNMENTS[$master['kind']])
                && ($master['kind'] !== 'weekly_off' || ! WeeklyOffPattern::isPreset($master['details']))
                && ($master['kind'] !== 'shift' || AttendanceDates::sameDayShift($master['details'] ?? ''))) {
                $catalog[$master['kind']][(int) $master['id']] = $master['name'];
            }
        }
        return $catalog;
    }

    public function save(array $org, array $scope, int $actor, ?int $branchId, string $kind, array $input): void
    {
        $date = is_string($input['effective_date'] ?? null) ? $input['effective_date'] : '';
        $reason = is_string($input['reason'] ?? null) ? trim($input['reason']) : '';
        $expected = $this->number($input['revision'] ?? null, 0, PHP_INT_MAX);
        if (! AttendanceDates::validDate($date) || $reason === '' || mb_strlen($reason) > 500) {
            throw new DomainException('Choose a valid effective date and enter a reason of up to 500 characters.');
        }

        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $org, $scope, $actor, $branchId, $kind, $input, $date, $reason, $expected): void {
            $this->organizations->lock($scope);
            $branch = $branchId === null ? null : $this->organizations->activeBranch($scope, $branchId)
                ?? throw new DomainException('Select an active branch in this organization.');
            if ($date < $this->organizationToday($org, $branch)) {
                throw new DomainException('Choose today or a future effective date.');
            }
            $before = $this->revision($scope, $branchId, $kind, $date);
            $settings = match ($kind) {
                'work' => $this->workSettings($scope, $branchId, $input, $before['settings']),
                'leave' => $this->leaveSettings($scope, $branchId, $input, $before['settings']),
                default => throw new DomainException('Select a settings category.'),
            };
            if ($before['effective_date'] === $date && $before['settings'] === $settings) {
                return;
            }
            if ($expected !== $before['id']) {
                throw new DomainException('These settings changed while you were editing. Reload the settings and try again.');
            }
            $id = (int) $this->revisions->insert($scope + [
                'branch_id' => $branchId, 'kind' => $kind, 'effective_date' => $date,
                'settings' => json_encode($settings, JSON_THROW_ON_ERROR), 'created_by' => $actor, 'created_at' => Administration::now(),
            ]);
            $admin->record($actor, 'policy_defaults.' . $kind, $id, $scope + ['branch_id' => $branchId],
                $before['id'] === 0 ? null : $before,
                ['effective_date' => $date, 'settings' => $settings, 'reason' => $reason]);
        });
    }

    private function workSettings(array $scope, ?int $branch, array $input, array $previous): array
    {
        $catalog = $this->catalog($scope);
        $settings = [];
        foreach (EmployeeOnboardingProfile::ASSIGNMENTS as $kind => $label) {
            $field = $kind . '_id';
            $value = $input[$field] ?? null;
            if ($value === 'inherit' && $branch !== null) {
                continue;
            }
            $id = $value === '' ? null : $this->number($value, 1, PHP_INT_MAX);
            if ($id !== null && ! isset($catalog[$kind][$id])) {
                throw new DomainException("Select a valid $label from this organization.");
            }
            $settings[$field] = $id;
        }
        if (($input['late_grace_minutes'] ?? null) !== '' || $branch === null) {
            $settings['late_grace_minutes'] = $this->number($input['late_grace_minutes'] ?? null, 0, 120);
        }
        $settings += WorkingHoursPolicy::settings($input, $branch !== null, $previous);
        if (! array_key_exists('wfh_monthly_half_days', $input)) {
            return $settings + array_intersect_key($previous, ['wfh_monthly_half_days' => true]);
        }
        if ($input['wfh_monthly_half_days'] !== '' || $branch === null) {
            $settings['wfh_monthly_half_days'] = $this->number($input['wfh_monthly_half_days'], 0, 62);
        }
        return $settings;
    }

    private function leaveSettings(array $scope, ?int $branch, array $input, array $previous): array
    {
        $settings = [];
        $mode = $input['leave_mode'] ?? null;
        if (! in_array($mode, ['all', 'none', 'selected'], true) && ! ($mode === 'inherit' && $branch !== null)) {
            throw new DomainException('Choose which leave types employees can request.');
        }
        if ($mode !== 'inherit') {
            $settings['leave_mode'] = $mode;
        }
        if ($mode === 'selected') {
            $settings['leave_type_ids'] = $this->selectedLeaveTypes($scope, $input['leave_type_ids'] ?? []);
        }
        if (($input['max_leave_days'] ?? null) !== '' || $branch === null) {
            $settings['max_leave_days'] = $this->number($input['max_leave_days'] ?? null, 0, 366);
        }
        if (array_key_exists('floating_holiday_limit', $input)) {
            if ($input['floating_holiday_limit'] !== '' || $branch === null) {
                $settings['floating_holiday_limit'] = $this->number($input['floating_holiday_limit'], 0, 366);
            }
        } else {
            $settings += array_intersect_key($previous, ['floating_holiday_limit' => true]);
        }
        if (! array_key_exists('probation_leave_mode', $input)) {
            return $settings + array_intersect_key($previous, ['probation_leave' => true]);
        }

        $probation = $input['probation_leave_mode'];
        if ($probation === 'inherit' && $branch !== null) {
            return $settings;
        }
        if (! in_array($probation, ['regular', 'selected'], true)) {
            throw new DomainException('Choose how leave eligibility applies during probation.');
        }
        $settings['probation_leave'] = ['mode' => $probation];
        if ($probation === 'selected') {
            $settings['probation_leave']['type_ids'] = $this->selectedLeaveTypes($scope, $input['probation_leave_type_ids'] ?? []);
        }
        return $settings;
    }

    private function selectedLeaveTypes(array $scope, mixed $selection): array
    {
        if (! is_array($selection) || $selection === []) {
            throw new DomainException('Select at least one leave type.');
        }
        $valid = array_column((new LeaveTypeModel($this->db))->listForOrganization($scope, true), 'id');
        $ids = array_map(fn ($value): int => $this->number($value, 1, PHP_INT_MAX), $selection);
        if (array_diff($ids, $valid) !== []) {
            throw new DomainException('Select active leave types from this organization.');
        }
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    private function number(mixed $value, int $min, int $max): int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if ($number === false || (! is_string($value) && ! is_int($value))) {
            throw new DomainException('Enter a valid setting value within the allowed range.');
        }
        return $number;
    }
}
