<?php

namespace App\Modules\Leave\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Attendance\Models\AttendanceLeaveDayModel;
use App\Modules\Attendance\Models\WorkFromHomeModel;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Leave\Models\FloatingHolidayModel;
use App\Modules\Leave\Models\FloatingHolidayPickModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Organizations\Services\PolicyDefaults;
use App\Modules\Work\Services\WorkInput;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class FloatingHolidays
{
    private Administration $admin;
    private OrganizationReadModel $organizations;
    private FloatingHolidayModel $options;
    private FloatingHolidayPickModel $picks;

    public function __construct(private BaseConnection $db)
    {
        $this->admin = new Administration($db);
        $this->organizations = new OrganizationReadModel($db);
        $this->options = new FloatingHolidayModel($db);
        $this->picks = new FloatingHolidayPickModel($db);
    }

    public function publish(array $scope, array $company, int $actor, array $form, ?array $branches = null): void
    {
        $name = WorkInput::text($form['name'] ?? null, 3, 120, 'Enter a holiday name of 3 to 120 characters.');
        $branch = ($form['branch'] ?? '') === '' ? 0 : WorkInput::id($form['branch'], 'Select an active branch.');
        AdminAccess::requireBranch($branches, $branch);
        $date = $form['work_date'] ?? '';
        if (! is_string($date) || ! AttendanceDates::validDate($date)) {
            throw new DomainException('Select a valid holiday date.');
        }
        $this->admin->write(function () use ($scope, $company, $actor, $branch, $date, $name): void {
            $this->organizations->lock($scope);
            $area = $branch === 0 ? $company : $this->organizations->activeBranch($scope, $branch);
            if ($area === null || $date <= $this->today($area['timezone'])) {
                throw new DomainException('Choose a future date and a location within this organization.');
            }
            $existing = $this->options->options($scope, (int) substr($date, 0, 4), $branch)
                ->where(['branch_key' => $branch, 'work_date' => $date])->get()->getRowArray();
            if ($existing !== null) {
                if ($existing['name'] === $name) {
                    return;
                }
                throw new DomainException('This location already has a floating holiday on that date.');
            }
            $id = $this->options->add($scope + [
                'branch_key' => $branch, 'work_date' => $date, 'name' => $name, 'active_slot' => 1, 'created_at' => Administration::now(),
            ]);
            $this->admin->record($actor, 'floating_holiday.published', $id, $scope + ['branch_id' => $branch ?: null], null, ['work_date' => $date]);
        });
    }

    public function choose(array $employee, int $actor, int $id): void
    {
        $this->writeForEmployee($employee, $actor, function (array $current, array $scope) use ($id, $actor): void {
            $option = $this->options->option($scope, $id);
            $branch = (int) $current['branch_id'];
            if ($option === null || ! in_array((int) $option['branch_key'], [0, $branch], true)
                || $option['work_date'] <= $this->today($current['timezone'])) {
                throw new DomainException('Select a future floating holiday available in your branch.');
            }
            $date = $option['work_date'];
            $year = (int) substr($date, 0, 4);
            $existing = $this->picks->year($current, $year);
            foreach ($existing as $pick) {
                if ($pick['work_date'] === $date) {
                    if ((int) $pick['option_id'] === $id && (int) $pick['branch_id'] === $branch) {
                        return;
                    }
                    throw new DomainException('You have already selected a holiday on this date.');
                }
            }
            $limit = $this->quota($current, $date);
            if (count($existing) >= $limit) {
                throw new DomainException('Your annual floating holiday allowance is exhausted or disabled.');
            }
            (new LeaveSchedule($this->db))->allocate($current, $date, $date, 'full', new DateTimeImmutable());
            if ((new AttendanceLeaveDayModel($this->db))->activeOn($current, $date, $branch) !== null
                || (new WorkFromHomeModel($this->db))->activeDay($current, $date) !== null) {
                throw new DomainException('This date already has approved leave or an active work-from-home request.');
            }
            $pick = $this->picks->add($scope + [
                'employee_id' => $current['id'], 'branch_id' => $branch, 'option_id' => $id, 'year' => $year,
                'work_date' => $date, 'active_slot' => 1, 'chosen_at' => Administration::now(), 'limit_snapshot' => $limit,
            ]);
            $this->admin->record($actor, 'floating_holiday.chosen', $pick, $scope + ['branch_id' => $branch], null, ['option_id' => $id, 'work_date' => $date]);
        });
    }

    public function archive(array $scope, int $actor, int $id, mixed $input, ?array $branches = null): void
    {
        $reason = WorkInput::text($input, 3, 120, 'Enter a reason of 3 to 120 characters.');
        $this->admin->write(function () use ($scope, $actor, $id, $reason, $branches): void {
            $this->organizations->lock($scope);
            if (isset($this->picks->optionTotals($scope, [$id])[$id]) || ! $this->options->archive($scope, $id, Administration::now(), $branches)) {
                throw new DomainException('Only currently published options without active selections can be archived.');
            }
            $this->admin->record($actor, 'floating_holiday.archived', $id, $scope, null, ['reason' => $reason]);
        });
    }

    public function withdraw(array $employee, int $actor, int $id): void
    {
        $this->writeForEmployee($employee, $actor, function (array $current, array $scope) use ($id, $actor): void {
            $row = $this->picks->pick($current, $id);
            if ($row === null || $row['work_date'] <= $this->today($current['timezone'])
                || ! $this->picks->withdraw($current, $id, Administration::now())) {
                throw new DomainException('Only a future active choice can be withdrawn.');
            }
            $this->admin->record($actor, 'floating_holiday.withdrawn', $id, $scope + ['branch_id' => $row['branch_id']],
                ['option_id' => $row['option_id'], 'work_date' => $row['work_date']], null);
        });
    }

    public function quota(array $employee, string $date): int
    {
        return (int) ((new PolicyDefaults($this->db))->onDate($employee, (int) $employee['branch_id'], 'leave', $date)['floating_holiday_limit'] ?? 0);
    }

    private function today(string $timezone): string
    {
        return (new DateTimeImmutable('today', new DateTimeZone($timezone)))->format('Y-m-d');
    }

    private function writeForEmployee(array $employee, int $actor, callable $operation): void
    {
        $scope = array_intersect_key($employee, array_flip(['tenant_id', 'company_id']));
        $this->admin->write(function () use ($scope, $employee, $actor, $operation): void {
            $this->organizations->lock($scope);
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, (int) $employee['id']);
            $current = $employees->activeForAccount($actor);
            if ($current === null || (int) $current['id'] !== (int) $employee['id']) {
                throw new DomainException('Employee access denied.');
            }
            $operation($current, $scope);
        });
    }
}
