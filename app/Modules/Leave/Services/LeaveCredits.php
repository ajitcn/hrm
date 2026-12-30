<?php

namespace App\Modules\Leave\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Attendance\Services\AttendanceRecords;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeSchedule;
use App\Modules\Employees\Services\WeeklyOffPattern;
use App\Modules\Leave\Models\LeaveHolidayModel;
use App\Modules\Leave\Models\LeaveCreditReservationModel;
use App\Modules\Leave\Models\LeaveLedgerModel;
use App\Modules\Leave\Models\LeaveRequestModel;
use App\Modules\Leave\Models\LeaveTypeModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class LeaveCredits
{
    private LeaveLedgerModel $ledger;
    private LeaveRules $rules;
    private array $policyDates = [];

    public function __construct(private BaseConnection $db)
    {
        $this->ledger = new LeaveLedgerModel($db);
        $this->rules = new LeaveRules($db);
    }

    public function post(array $company, array $scope, int $actor, int $employeeId, int $typeId, string $action, string $period, string $reason, DateTimeImmutable $now): string
    {
        $this->policyDates = [];
        LeaveRules::requireReason($reason);
        $admin = new Administration($this->db);
        return $admin->write(function () use ($admin, $company, $scope, $actor, $employeeId, $typeId, $action, $period, $reason, $now): string {
            $orgs = new OrganizationReadModel($this->db);
            $orgs->lock($scope);
            $branches = (new LeaveReviewAccess($this->db, $company, $actor))->balanceBranches();
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, $employeeId);
            $employee = $employees->requireInOrganization($scope, $employeeId, true, $branches);
            $branch = $orgs->activeBranch($scope, (int) $employee['branch_id']);
            $type = (new LeaveTypeModel($this->db))->findScoped($scope, $typeId);
            if ($branch === null || $type === null || $type['archived_at'] !== null || ! $type['balance_required'] || (int) $employee['user_id'] === $actor) {
                throw new DomainException('Choose another active employee and an active balance-tracked leave type.');
            }
            $today = $now->setTimezone(new DateTimeZone($branch['timezone']))->format('Y-m-d');
            $context = $employee + [
                'type_id' => $typeId, 'actor_id' => $actor, 'reason' => trim($reason), 'today' => $today, 'timezone' => $branch['timezone'],
            ];
            return match ($action) {
                'accrual' => $this->accrue($admin, $context, $period),
                'carry' => $this->carry($admin, $context, $period),
                'comp_off' => $this->compOff($admin, $context, $period),
                default => throw new DomainException('Choose a valid leave posting.'),
            };
        });
    }

    public function runScheduled(array $scope, int $employeeId, DateTimeImmutable $now): array
    {
        $this->policyDates = [];
        $admin = new Administration($this->db);
        return $admin->write(function () use ($admin, $scope, $employeeId, $now): array {
            $result = ['accruals' => 0, 'year_closures' => 0, 'blocked_year_closures' => 0];
            $organizations = new OrganizationReadModel($this->db);
            $organizations->lock($scope);
            if ($organizations->activeCompany((int) $scope['company_id'], (int) $scope['tenant_id']) === null) {
                return $result;
            }
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, $employeeId);
            $employee = $employees->requireInOrganization($scope, $employeeId);
            $branch = $organizations->activeBranch($scope, (int) $employee['branch_id']);
            $placement = $this->placementSince($employee);
            if (! $employee['active'] || $branch === null || $placement === null) {
                return $result;
            }
            $local = $now->setTimezone(new DateTimeZone($branch['timezone']));
            $context = $employee + ['actor_id' => 0, 'reason' => 'Scheduled leave accrual', 'today' => $local->format('Y-m-d')];
            $firstPeriod = $local->setDate((int) $local->format('Y') - 1, 12, 1)->setTime(0, 0);
            foreach ((new LeaveTypeModel($this->db))->listForOrganization($scope, true) as $type) {
                if (! $type['balance_required']) {
                    continue;
                }
                $target = $context + ['type_id' => (int) $type['id']];
                if ($placement <= $target['today']) {
                    $result['accruals'] += (int) $this->grantAssignedYear($admin, $target);
                }
                for ($month = $firstPeriod; $month <= $local; $month = $month->modify('+1 month')) {
                    $period = $month->format('Y-m');
                    $date = $period . '-01';
                    if ($date < $placement) {
                        continue;
                    }
                    $key = $this->key('accrual', (int) $type['id'], $period);
                    if ($this->writeAccrual($admin, $target, $date, $key, true)) {
                        $result['accruals']++;
                    }
                }
                // Post any final monthly accrual before closing its balance year.
                $close = $this->scheduledYearClose($admin, $target);
                $result['year_closures'] += (int) ($close === 'closed');
                $result['blocked_year_closures'] += (int) ($close === 'blocked');
            }
            return $result;
        });
    }

    private function rule(array $context, string $kind, string $date): ?array
    {
        // One locked employee per operation. Reuse dated policy lookups across leave types.
        if (!array_key_exists($date, $this->policyDates)) {
            $this->policyDates[$date] = (new AssignedLeavePolicy($this->db))->resolve($context, $date);
        }
        $type = (int) $context['type_id'];
        return AssignedLeavePolicy::creditRule($this->policyDates[$date], $type, $kind)
            ?? $this->rules->effective($context, (int) $context['branch_id'], $type, $kind, $date);
    }

    /** Called within the employee assignment transaction, with the employee row locked. */
    public function assigned(Administration $admin, array $employee, string $today): void
    {
        $this->policyDates = [];
        $policy = (new AssignedLeavePolicy($this->db))->resolve($employee, $today);
        if ($policy === null || !$employee['active'] || ($this->placementSince($employee) ?? '9999-12-31') > $today) {
            return;
        }
        $this->policyDates[$today] = $policy;
        $types = (new LeaveTypeModel($this->db))->tracked($employee, current: true);
        foreach ($policy['settings']['types'] as $type => $rules) {
            if (isset($types[$type]) && ($rules['accrual']['mode'] ?? '') === 'annual') {
                $this->grantAssignedYear($admin, $employee + [
                    'today' => $today, 'actor_id' => 0, 'type_id' => (int) $type, 'reason' => 'Assigned leave policy',
                ]);
            }
        }
    }

    // A midyear assignment can supply the first annual grant, never replace a posted balance.
    private function grantAssignedYear(Administration $admin, array $context): bool
    {
        $rule = $this->rule($context, 'accrual', $context['today']);
        if (!isset($rule['policy_id']) || $rule['settings']['mode'] !== 'annual') {
            return false;
        }
        $type = $context['type_id'];
        $year = (int) substr($context['today'], 0, 4);
        if ($this->ledger->hasKind($context, $type, $year, ['opening', 'annual_grant', 'accrual', 'carry_out'])) {
            return false;
        }
        $period = "$year-01";
        $this->entry($admin, $context, 'annual_grant', $this->key('accrual', $type, $period), $year,
            $rule['settings']['units'], ['policy_id' => $rule['policy_id'], 'policy_version' => $rule['id'], 'period' => $period]);
        return true;
    }

    private function accrue(Administration $admin, array $context, string $period): string
    {
        $date = $period . '-01';
        if (! AttendanceDates::validDate($date) || (int) substr($date, 0, 4) < 2000) {
            throw new DomainException('Choose a valid accrual month.');
        }
        $type = $context['type_id'];
        $key = $this->key('accrual', $type, $period);
        if ($this->ledger->byKey($context, $key) !== null) {
            return 'This accrual was already posted.';
        }
        $this->requirePlacement($context, $date);
        if (! $this->writeAccrual($admin, $context, $date, $key, false)) {
            throw new DomainException('No accrual is due for this period. Check the rule, period dates and balance-year status.');
        }
        return 'Leave accrual posted.';
    }

    private function writeAccrual(Administration $admin, array $context, string $date, string $key, bool $scheduled): bool
    {
        $type = $context['type_id'];
        $year = (int) substr($date, 0, 4);
        $period = substr($date, 0, 7);
        $rule = $this->rule($context, 'accrual', $date);
        $mode = $rule['settings']['mode'] ?? 'disabled';
        if ($mode === 'disabled' || ($scheduled && (empty($rule['settings']['scheduled']) || $this->ledger->byKey($context, $key) !== null))) {
            return false;
        }
        $closed = $this->ledger->hasKind($context, $type, $year, ['carry_out']);
        $monthly = $mode === 'monthly' && substr($context['today'], 0, 7) > $period
            && ! $this->ledger->hasKind($context, $type, $year, ['annual_grant']);
        $annual = $mode === 'annual' && $date === "$year-01-01" && $date <= $context['today']
            && ! $this->ledger->hasKind($context, $type, $year, ['accrual', 'opening']);
        if ($closed || (! $monthly && ! $annual)) {
            return false;
        }
        $kind = $annual ? 'annual_grant' : 'accrual';
        $this->entry($admin, $context, $kind, $key, $year, $rule['settings']['units'], $this->source($rule) + ['period' => $period]);
        return true;
    }

    private function source(array $rule): array
    {
        return isset($rule['policy_id']) ? ['policy_id' => $rule['policy_id'], 'policy_version' => $rule['id']] : ['rule_id' => $rule['id']];
    }

    private function carry(Administration $admin, array $context, string $period): string
    {
        $year = LeaveRules::integer($period, 2000, 9998);
        $type = $context['type_id'];
        $key = $this->key('carry', $type, $period);
        if ($this->ledger->byKey($context, $key) !== null) {
            return 'This balance year was already closed.';
        }
        $next = $year + 1;
        $rule = $this->rule($context, 'carry', $context['today']);
        $mode = $rule['settings']['mode'] ?? 'disabled';
        if (! in_array($mode, ['capped', 'expire'], true) || (int) substr($context['today'], 0, 4) !== $next) {
            throw new DomainException('Year close requires an enabled rule and the immediately preceding balance year.');
        }
        $available = $this->ledger->balance($context, $type, $year);
        $blocked = $this->yearCloseBlocker($context, $year, $available);
        if ($blocked !== null) {
            throw new DomainException($blocked);
        }
        $credit = $this->writeYearClose($admin, $context, $rule, $year, $available);
        return $credit > 0 ? 'Balance year closed and eligible leave carried forward.' : 'Balance year closed.';
    }

    private function scheduledYearClose(Administration $admin, array $context): string
    {
        $next = (int) substr($context['today'], 0, 4);
        $year = $next - 1;
        $type = $context['type_id'];
        $rule = $this->rule($context, 'carry', $context['today']);
        // Turning automation on midyear must not close the previous year retroactively.
        if (empty($rule['settings']['scheduled']) || ! in_array($rule['settings']['mode'], ['capped', 'expire'], true)
            || $rule['effective_date'] > "$next-01-01" || $year < 2000
            || ! $this->ledger->hasEntries($context, $type, $year)
            || $this->ledger->hasKind($context, $type, $year, ['carry_out'])) {
            return 'skip';
        }
        $available = $this->ledger->balance($context, $type, $year);
        if ($this->yearCloseBlocker($context, $year, $available) !== null) {
            return 'blocked';
        }
        $context['reason'] = 'Scheduled leave year close';
        $this->writeYearClose($admin, $context, $rule, $year, $available);
        return 'closed';
    }

    private function yearCloseBlocker(array $context, int $year, int $available): ?string
    {
        $type = $context['type_id'];
        if ((new LeaveRequestModel($this->db))->unsettledYear($context, $type, $year)) {
            return 'Resolve pending leave requests and cancellations before closing this balance year.';
        }
        if ((new RollingLeaveCredits($this->db))->remaining($context, $type, $year) !== []
            || (new LeaveCreditReservationModel($this->db))->hasOpenTransfers($context, $type, $year, $context['today'])) {
            return 'Rolling comp-off is still open. Resolve pending transfers and post due expiries before closing this year.';
        }
        return $available < 0 ? 'Resolve the negative source balance before carrying leave forward.' : null;
    }

    private function writeYearClose(Administration $admin, array $context, array $rule, int $year, int $available): int
    {
        $type = $context['type_id'];
        $period = (string) $year;
        $next = $year + 1;
        $credit = $rule['settings']['mode'] === 'expire' ? 0 : min($available, $rule['settings']['units']);
        $meta = $this->source($rule) + ['source_year' => $year, 'destination_year' => $next];
        $this->entry($admin, $context, 'carry_out', $this->key('carry', $type, $period), $year, -$credit, $meta);
        if ($available > $credit) {
            $this->entry($admin, $context, 'expiry', $this->key('expiry', $type, $period), $year, $credit - $available, $meta);
        }
        if ($credit > 0) {
            $this->entry($admin, $context, 'carry_in', $this->key('opening', $type, $period), $next, $credit, $meta);
        }
        return $credit;
    }

    private function compOff(Administration $admin, array $context, string $date): string
    {
        if (! AttendanceDates::validDate($date) || $date >= $context['today']) {
            throw new DomainException('Choose a completed work date.');
        }
        $key = $this->key('comp_off', 0, $date);
        $existing = $this->ledger->byKey($context, $key);
        $type = $context['type_id'];
        if ($existing !== null) {
            if ((int) $existing['type_id'] !== $type) {
                throw new DomainException('This work date already earned comp-off under another leave type.');
            }
            return 'Comp-off for this work date was already posted.';
        }
        $this->requirePlacement($context, $date);
        $branch = (int) $context['branch_id'];
        $year = (int) substr($date, 0, 4);
        $rule = $this->rule($context, 'comp_off', $date);
        $mode = $rule['settings']['mode'] ?? 'disabled';
        $holiday = (new LeaveHolidayModel($this->db))->forBranch($context, $branch, $date, $date) !== [];
        $schedule = (new EmployeeSchedule($this->db))->onDate($context, $date);
        $weeklyOff = WeeklyOffPattern::isOff($schedule['weekly_off']['details'] ?? null, new DateTimeImmutable($date));
        $eligibleDay = ($holiday && in_array($mode, ['holiday', 'both'], true)) || ($weeklyOff && in_array($mode, ['weekly_off', 'both'], true));
        if (! $eligibleDay || $this->ledger->hasKind($context, $type, $year, ['carry_out'])) {
            throw new DomainException('This date is outside the comp-off rule or its balance year is closed.');
        }
        $minutes = (new AttendanceRecords($this->db))->completedMinutesOn($context, $date, $branch);
        if ($minutes === null || $minutes < $rule['settings']['minutes']) {
            throw new DomainException('The recorded net work time does not meet the rule or attendance still needs review.');
        }
        $expiry = [];
        if (isset($rule['settings']['expiry_days'])) {
            $timezone = $context['timezone'];
            $expiry = [
                'earned_on' => $date,
                'expires_on' => (new DateTimeImmutable($date, new DateTimeZone($timezone)))->modify('+' . $rule['settings']['expiry_days'] . ' days')->format('Y-m-d'),
                'expiry_timezone' => $timezone,
            ];
        }
        $this->entry($admin, $context, 'comp_off', $key, $year, $rule['settings']['units'],
            ['rule_id' => $rule['id'], 'work_date' => $date, 'net_minutes' => $minutes] + $expiry, $expiry);
        return 'Comp-off credited.';
    }

    private function requirePlacement(array $employee, string $date): void
    {
        $placement = $this->placementSince($employee);
        if ($placement === null || $date < $placement) {
            throw new DomainException('The date is outside the employee’s recorded employment or current branch placement.');
        }
    }

    private function placementSince(array $employee): ?string
    {
        $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
        $start = (string) ($profile['start_date'] ?? '');
        $placement = (new EmployeeHistoryModel($this->db))->attendancePlacementSince($employee);
        return AttendanceDates::validDate($start) ? max($start, $placement ?? '') : $placement;
    }

    private function key(string $kind, int $type, string $period): string
    {
        return substr(hash('sha256', "leave-credit:$kind:$type:$period"), 0, 32);
    }

    private function entry(Administration $admin, array $context, string $kind, string $key, int $year, int $units, array $details, array $credit = []): void
    {
        $scope = ['tenant_id' => $context['tenant_id'], 'company_id' => $context['company_id'], 'employee_id' => $context['id']];
        $entry = ['type_id' => $context['type_id'], 'balance_year' => $year, 'units' => $units, 'kind' => $kind,
            'request_key' => $key, 'reason' => $context['reason'], 'actor_id' => $context['actor_id'], 'created_at' => Administration::now()];
        $id = (int) $this->ledger->insert($scope + $entry + $credit);
        $admin->record($context['actor_id'], 'leave_credit.' . $kind, $id, $scope + ['branch_id' => $context['branch_id']], null,
            $details + ['employee_id' => $context['id'], 'type_id' => $context['type_id'], 'year' => $year, 'units' => $units]);
    }
}
