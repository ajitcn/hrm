<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceLeaveDayModel;
use App\Modules\Employees\Models\EmployeeHistoryModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Leave\Models\LeaveRequestDayModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class AttendanceLeaveDays
{
    public const PORTIONS = ['full' => 'Full day', 'first_half' => 'First half', 'second_half' => 'Second half'];

    public function __construct(private BaseConnection $db)
    {
    }

    public function record(array $company, array $scope, int $employeeId, int $actor, string $date, string $portion, string $reference, string $key): void
    {
        if (! AttendanceDates::validDate($date) || ! isset(self::PORTIONS[$portion])
            || trim($reference) === '' || mb_strlen($reference) > 500 || ! preg_match('/\A[a-f0-9]{32}\z/', $key)) {
            throw new DomainException('Enter the work date, approved leave portion and approval reference.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $company, $scope, $employeeId, $actor, $date, $portion, $reference, $key): void {
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, $employeeId);
            $employee = $employees->requireInOrganization($scope, $employeeId, true);
            $branch = (int) $employee['branch_id'];
            (new AttendanceReviewAccess($this->db, $company, $actor))->requireReview($employee, $branch, $employees->reportingManagerAccount($employee));
            $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
            $placement = (new EmployeeHistoryModel($this->db))->attendancePlacementSince($employee);
            if ($date < max($profile['start_date'] ?? '', $placement ?? '')) {
                throw new DomainException('This leave date precedes the recorded employment or current branch assignment.');
            }

            $leave = new AttendanceLeaveDayModel($this->db);
            $existing = $leave->byKey($employee, $key);
            if ($existing !== null) {
                if ($existing['work_date'] === $date && $existing['portion'] === $portion && $existing['reference'] === $reference) {
                    return;
                }
                throw new DomainException('Refresh the form before entering a different leave record.');
            }
            if ($leave->activeOn($employee, $date) !== null) {
                throw new DomainException('This employee already has approved leave recorded for that date.');
            }
            if ((new LeaveRequestDayModel($this->db))->reservedDates($employee, $date, $date) !== []) {
                throw new DomainException('A leave request already reserves this day. Review it in Leave.');
            }
            $context = $scope + ['employee_id' => $employeeId, 'branch_id' => $branch];
            $id = (int) $leave->insert($context + [
                'work_date' => $date, 'portion' => $portion, 'reference' => $reference, 'request_key' => $key,
                'created_at' => Administration::now(), 'actor_id' => $actor, 'active_slot' => 1,
            ]);
            $admin->record($actor, 'attendance_leave.recorded', $id, $context, null, ['work_date' => $date, 'portion' => $portion]);
        });
    }

    public function revoke(array $company, array $scope, ?array $branches, int $actor, int $id, string $reason): void
    {
        $leave = new AttendanceLeaveDayModel($this->db);
        $target = $leave->findEntry($scope, $id, $branches);
        if ($target === null || trim($reason) === '' || mb_strlen($reason) > 500) {
            throw new DomainException('Select a leave entry in your scope and enter a reason.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $leave, $company, $scope, $branches, $actor, $id, $reason, $target): void {
            $employees = new EmployeeModel($this->db);
            $employeeId = (int) $target['employee_id'];
            $employees->lockForChange($scope, $employeeId);
            $employee = $employees->requireInOrganization($scope, $employeeId);
            $entry = $leave->findEntry($scope, $id, $branches);
            if ($entry['leave_request_id'] !== null) {
                throw new DomainException('Reverse this leave through the Leave module so the employee’s balance is updated.');
            }
            (new AttendanceReviewAccess($this->db, $company, $actor))->requireReview(
                $employee, (int) $entry['branch_id'], $employees->reportingManagerAccount($employee),
            );
            if ($leave->revoke($employee, $id, ['revoked_at' => Administration::now(), 'revoked_by' => $actor, 'revocation_reason' => $reason])) {
                $admin->record($actor, 'attendance_leave.revoked', $id, $scope + ['branch_id' => $entry['branch_id']],
                    ['active' => true], ['active' => false, 'employee_id' => $employeeId, 'work_date' => $entry['work_date']]);
            }
        });
    }
}
