<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceBreakModel;
use App\Modules\Attendance\Models\AttendanceCorrectionModel;
use App\Modules\Attendance\Models\AttendanceSessionModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeWorkBranchModel;
use App\Modules\Duties\Models\FieldDutyModel;
use App\Modules\Attendance\Models\EmergencyCheckoutModel;
use App\Modules\Organizations\Models\AccessAuditModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Work\Services\WorkReportTasks;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class Attendance
{
    private AttendanceSessionModel $sessions;

    public function __construct(private BaseConnection $db)
    {
        $this->sessions = new AttendanceSessionModel($db);
    }

    public function employee(int $userId): ?array
    {
        return (new EmployeeModel($this->db))->activeForAccount($userId);
    }

    public function open(array $employee): ?array
    {
        return $this->sessions->openFor($employee);
    }

    public function recent(array $employee): array
    {
        return $this->sessions->recentFor($employee);
    }

    public function dashboard(array $employee, DateTimeImmutable $now): array
    {
        return (new AttendanceDashboard($this->db))->summary($employee, $now);
    }

    public function tapIn(array $employee, string $key, DateTimeImmutable $time, ?int $workBranch = null, array $location = []): void
    {
        $this->withActiveEmployee($employee, fn (array $current) => $this->startSession($current, $key, $time, $workBranch, $location));
    }

    private function withActiveEmployee(array $employee, callable $change): mixed
    {
        $employees = new EmployeeModel($this->db);
        return (new Administration($this->db))->write(function () use ($employees, $employee, $change): mixed {
            // All tap and break writes share this lock with deactivation and exit.
            $employees->lockForChange($employee, (int) $employee['id']);
            $current = $employees->activeForAccount((int) $employee['user_id']);
            if ($current === null || (int) $current['id'] !== (int) $employee['id']) {
                throw new DomainException('Employee attendance access has not been assigned.');
            }
            return $change($current);
        });
    }

    private function startSession(array $employee, string $key, DateTimeImmutable $time, ?int $workBranch, array $location): void
    {
        if ($this->sessions->hasTapIn($employee, $key)) {
            return;
        }
        $open = $this->open($employee);
        $corrections = new AttendanceCorrectionModel($this->db);
        $pending = null;
        if ($open !== null) {
            $pending = MissedCheckout::pendingBeforeTapIn($corrections, $employee, $open, $time);
            if ($pending === null) {
                if (MissedCheckout::expired($open, $time)) {
                    throw new MissedCheckout((int) $open['id']);
                }
                throw new DomainException('You already have an open attendance session.');
            }
        }
        $utc = $this->utc($time);
        $latestCheckout = max($this->sessions->latestCheckout($employee) ?? '',
            $corrections->latestCheckout($employee) ?? '');
        if ($utc < $latestCheckout) {
            throw new DomainException('This Tap In arrived before the previous session ended. Try again.');
        }

        $date = $time->setTimezone(new DateTimeZone($employee['timezone']))->format('Y-m-d');
        $home = (int) $employee['branch_id'];
        $workBranch ??= $home;
        $duties = new FieldDutyModel($this->db);
        $duty = $duties->forAttendance($employee, $date, $workBranch);
        if ($workBranch !== $home && $duty === null && ! isset((new EmployeeWorkBranchModel($this->db))->usable($employee, $date)[$workBranch])) {
            throw new DomainException('Select an assigned work branch for today.');
        }

        // Primary attendance scope, schedule, and business date stay with the home branch.
        // The reported work branch records the employee's selection and does not grant administrative access.
        $values = [
            'tenant_id' => $employee['tenant_id'],
            'company_id' => $employee['company_id'],
            'branch_id' => $employee['branch_id'],
            'work_branch_id' => $workBranch,
            'employee_id' => $employee['id'],
            'timezone' => $employee['timezone'],
            'work_date' => $date,
            'in_utc' => $utc,
            'in_key' => $key,
            'open_slot' => 1,
        ] + (new AttendanceGeofence($this->db))->evidence($employee, $workBranch, $location, 'in', AttendanceLocationPeriod::utc($time));

        if ($pending !== null) {
            // Free the active slot under the employee lock without assigning a checkout to the previous date.
            $sessionId = (int) $open['id'];
            $this->sessions->releaseOpenSlot($employee, $sessionId);
            (new Administration($this->db))->record((int) $employee['user_id'], 'attendance.tap_in_resumed', $sessionId, $open,
                ['status' => 'open'], [
                    'status' => 'correction_pending', 'work_date' => $open['work_date'], 'employee_id' => $employee['id'],
                    'correction_id' => $pending['id'], 'next_work_date' => $date,
                    'reason' => 'Started a new work date while the previous checkout awaited review.',
                ]);
        }

        try {
            if (! $this->sessions->insert($values)) {
                throw new DatabaseException('Attendance session insert failed.');
            }
        } catch (DatabaseException $exception) {
            if ($this->sessions->hasTapIn($employee, $key)) {
                return;
            }
            if ($this->open($employee) !== null) {
                throw new DomainException('You already have an open attendance session.');
            }
            throw $exception;
        }
        if ($duty !== null) {
            $duties->linkAttendance($employee, (int) $this->sessions->getInsertID(), (int) $duty['id']);
        }
    }

    public function tapOut(
        array $employee, int $sessionId, string $key, string $report, DateTimeImmutable $time, array $location = [], mixed $taskUpdates = [],
    ): void
    {
        $updateIds = WorkReportTasks::selectedIds($taskUpdates);
        $accepted = $this->withActiveEmployee($employee, fn (array $current): bool =>
            $this->closeSession($current, $sessionId, $key, $report, $time, $location, $updateIds));
        if (! $accepted) {
            // Report the rejection after committing its audit entry. No punch was written.
            throw new MissedCheckout($sessionId);
        }
    }

    private function closeSession(
        array $employee, int $sessionId, string $key, string $report, DateTimeImmutable $time, array $location, array $updateIds,
    ): bool
    {
        $utc = $this->utc($time);
        $session = $this->sessions->findForEmployee($employee, $sessionId);
        if ($session === null) {
            throw new DomainException('No matching attendance session is available.');
        }
        $workReport = new WorkReportTasks($this->db);
        if ($session['out_key'] === $key && $session['work_report'] === $report && $workReport->matches($employee, $sessionId, $updateIds)) {
            return true;
        }
        if ($session['out_utc'] !== null || (int) $session['open_slot'] !== 1) {
            throw new DomainException('This attendance session has already been closed.');
        }
        if (MissedCheckout::expired($session, $time)) {
            $actor = (int) $employee['user_id'];
            $attempt = hash('sha256', $key);
            if (! (new AccessAuditModel($this->db))->hasBlockedCheckout($session, $sessionId, $actor, $attempt)) {
                (new Administration($this->db))->record($actor, 'attendance.tap_out_blocked', $sessionId, $session,
                    ['status' => 'open'], [
                        'status' => 'blocked', 'employee_id' => $employee['id'], 'work_date' => $session['work_date'],
                        'session_timezone' => $session['timezone'], 'attempted_at_utc' => $utc, 'attempt' => $attempt,
                        'reason' => 'After branch-local midnight for ' . display_date($session['work_date']) . '. Attendance correction required.',
                    ]);
            }
            return false;
        }
        if ($report !== '' && (mb_strlen($report) < 3 || mb_strlen($report) > 2000)) {
            throw new DomainException('Enter a work summary between 3 and 2,000 characters or leave it blank.');
        }

        $breaks = new AttendanceBreakModel($this->db);
        $lastBreak = $breaks->latestForSession($employee, $sessionId);
        if ($utc < ($lastBreak['end_utc'] ?? $lastBreak['start_utc'] ?? $session['in_utc'])) {
            throw new DomainException('Tap Out cannot precede the last recorded attendance event.');
        }
        $branch = (int) ($session['work_branch_id'] ?? $session['branch_id']);
        $evidence = (new AttendanceGeofence($this->db))->evidence($employee, $branch, $location, 'out', AttendanceLocationPeriod::utc($time));
        if (! $this->sessions->closeIfOpen($employee, $sessionId, $utc, $key, $report, $evidence)) {
            throw new DomainException('This attendance session has already been closed.');
        }
        // Close a break from the retired workflow at checkout so recorded break time stays excluded.
        if ($lastBreak !== null && $lastBreak['end_utc'] === null
            && ! $breaks->close($employee, $sessionId, (int) $lastBreak['id'], $key, $utc)) {
            throw new DomainException('The open break could not be closed. Refresh the page before retrying.');
        }
        // The attendance close and immutable task-update links commit or roll back together.
        $workReport->attach($employee, $session, $time, $updateIds);
        return true;
    }

    public function emergencyReport(array $employee, int $sessionId, string $report, DateTimeImmutable $time): void
    {
        if (mb_strlen($report) < 3 || mb_strlen($report) > 2000) {
            throw new DomainException('Enter a work summary of 3 to 2,000 characters.');
        }
        $this->withActiveEmployee($employee, function (array $current) use ($sessionId, $report, $time): void {
            $model = new EmergencyCheckoutModel($this->db);
            $record = $model->record($current, $sessionId) ?? throw new DomainException('Select your emergency checkout.');
            $session = $this->sessions->findForEmployee($current, $sessionId);
            if ($record['report_submitted_at'] !== null && ($session['work_report'] ?? null) === $report) {
                return;
            }
            $stamp = $this->utc($time);
            if (! $this->sessions->addEmergencyReport($current, $sessionId, $report) || ! $model->recordReport($current, $sessionId, $stamp)) {
                throw new DomainException('This work summary has already been saved.');
            }
            (new Administration($this->db))->record((int) $current['user_id'], 'attendance.emergency_report', $sessionId, $record,
                null, ['recorded_at' => $stamp, 'late' => $stamp > $record['report_due_at']]);
        });
    }

    private function utc(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format(DATE_ATOM);
    }
}
