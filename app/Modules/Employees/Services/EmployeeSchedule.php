<?php

namespace App\Modules\Employees\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Employees\Models\EmployeeScheduleModel;
use App\Modules\Employees\Models\EmployeeOnboardingModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Planner\Models\ShiftRosterModel;

use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class EmployeeSchedule
{
    private EmployeeScheduleModel $schedules;

    public function __construct(private BaseConnection $db, private bool $onboarding = false)
    {
        $this->schedules = new EmployeeScheduleModel($db, onboarding: $onboarding);
    }

    private function scope(array $employee): array
    {
        return [
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'],
            ($this->onboarding ? 'onboarding_id' : 'employee_id') => $employee['id'],
        ];
    }

    public function history(array $employee): array
    {
        return $this->schedules->historyForEmployee($this->scope($employee));
    }

    public function onDate(array $employee, string $date): ?array
    {
        $row = $this->schedules->latestForEmployee($this->scope($employee), $date);
        $assignments = $row === null ? null : json_decode($row['assignments'], true, flags: JSON_THROW_ON_ERROR);
        if (! $this->onboarding && isset($employee['branch_id'])) {
            $override = (new ShiftRosterModel($this->db))->current($employee, $date)['shift_snapshot'] ?? null;
            if ($override !== null) {
                $assignments ??= (new EmployeeModel($this->db))->dashboardAssignments($employee);
                $assignments['shift'] = json_decode($override, true, flags: JSON_THROW_ON_ERROR);
            }
        }
        return $assignments;
    }

    public function add(Administration $admin, int $actor, array $employee, string $zone, string $date, array $assignments, string $reason): void
    {
        if (isset($assignments['shift'])) {
            AttendanceDates::requireSameDayShift($assignments['shift']['details'] ?? '');
        }
        $localDate = new DateTimeImmutable('today', new DateTimeZone($zone));
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $localDate->getTimezone());
        if ($parsed === false || $parsed->format('Y-m-d') !== $date || $parsed < $localDate) {
            throw new DomainException('Choose a valid effective date on or after today in the employee’s branch.');
        }
        if ($reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Enter a change reason up to 200 characters.');
        }
        $scope = $this->scope($employee);
        $admin->write(function () use ($admin, $actor, $scope, $employee, $zone, $date, $assignments, $reason): void {
            if ($this->onboarding) {
                $draft = (new EmployeeOnboardingModel($this->db))->lockPending($scope, (int) $employee['id']);
                if ((int) $draft['branch_id'] !== (int) $employee['branch_id']) {
                    throw new DomainException('The employee’s branch changed. Refresh and try again.');
                }
            } else {
                $employees = new EmployeeModel($this->db);
                $employees->lockForChange($employee, (int) $employee['id']);
                $current = $employees->requireInOrganization($employee, (int) $employee['id'], true);
                if ((int) $current['branch_id'] !== (int) $employee['branch_id']) {
                    throw new DomainException('The employee’s branch changed. Refresh and try again.');
                }
            }
            $latest = $this->schedules->latestForEmployee($scope);
            if ($latest !== null && $latest['effective_date'] >= $date) {
                throw new DomainException('Choose a date later than the most recent recorded assignment.');
            }
            $this->schedules->append($scope + [
                'effective_date' => $date, 'timezone' => $zone,
                'assignments' => json_encode($assignments, JSON_THROW_ON_ERROR),
            ]);
            $event = $this->onboarding ? 'onboarding_schedule.created' : 'employee_schedule.created';
            if (!$this->onboarding && $date === (new DateTimeImmutable('today', new DateTimeZone($zone)))->format('Y-m-d')) {
                (new \App\Modules\Leave\Services\LeaveCredits($this->db))->assigned($admin, $current, $date);
            }
            $admin->record($actor, $event, (int) $employee['id'],
                $scope + ['branch_id' => $employee['branch_id']], $latest, ['effective_date' => $date, 'assignments' => $assignments, 'reason' => $reason]);
        });
    }
}
