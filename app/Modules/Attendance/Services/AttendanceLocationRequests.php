<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceLocationRequestModel;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DateTimeImmutable;
use DomainException;

final class AttendanceLocationRequests
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function submit(array $employee, string $key, array $input, DateTimeImmutable $at): void
    {
        $label = $input['label'];
        if ($label === '' || mb_strlen($label) > 80 || ! preg_match('/\A[a-f0-9]{32}\z/', $key)) {
            throw new DomainException('Enter a name for the location and reopen the form if needed.');
        }
        $centre = AttendanceGeofence::centreInput($input);
        $dates = AttendanceLocationPeriod::dates($input['starts_on'], $input['ends_on']);
        $employees = new EmployeeModel($this->db);
        $requests = new AttendanceLocationRequestModel($this->db);
        $admin = new Administration($this->db);
        $admin->write(function () use ($employees, $requests, $admin, $employee, $key, $label, $centre, $dates, $at): void {
            $employees->lockForChange($employee, (int) $employee['id']);
            $actor = (int) $employee['user_id'];
            $active = $employees->activeForAccount($actor);
            if ($active === null || (int) $active['id'] !== (int) $employee['id']) {
                throw new DomainException('Attendance access is unavailable.');
            }
            if ($requests->withKey($active, $key) !== null) {
                return;
            }
            $window = AttendanceLocationPeriod::window($dates, $active['timezone']);
            $received = AttendanceLocationPeriod::utc($at);
            if ($window['expires_at'] !== null && $window['expires_at'] <= $received) {
                throw new DomainException('Enter an end date today or later in your home branch time zone.');
            }
            $id = (int) $requests->insert([
                'tenant_id' => $active['tenant_id'], 'company_id' => $active['company_id'],
                'employee_id' => $active['id'], 'branch_id' => $active['branch_id'], 'request_key' => $key,
                'label' => $label, 'submitted_at' => $received,
                'centre_ciphertext' => (new EmployeeRecordEncryption())->seal(json_encode($centre, JSON_THROW_ON_ERROR)),
            ] + $dates);
            $admin->record($actor, 'attendance_location.requested', $id, $active, null, ['status' => 'pending']);
        });
    }

    public function decide(array $scope, ?array $branches, int $employeeId, int $requestId, int $actor, array $input, DateTimeImmutable $at): void
    {
        $decision = $input['decision'];
        $reason = $input['reason'];
        if (! in_array($decision, ['approved', 'declined'], true) || $reason === '' || mb_strlen($reason) > 200) {
            throw new DomainException('Choose a decision and enter a reason of up to 200 characters.');
        }
        $admin = new Administration($this->db);
        $locations = new EmployeeAttendanceLocations($this->db);
        $requests = new AttendanceLocationRequestModel($this->db);
        $admin->write(function () use ($admin, $locations, $requests, $scope, $branches, $employeeId, $requestId, $actor, $input, $at, $decision, $reason): void {
            (new EmployeeModel($this->db))->lockForChange($scope, $employeeId);
            $employee = $locations->authorizedEmployee($scope, $branches, $employeeId, $actor);
            $request = $requests->requestFor($employee, $requestId);
            if ($request === null || ($branches !== null && ! in_array((int) $request['branch_id'], $branches, true))) {
                throw new DomainException('This location request is unavailable.');
            }
            if ($request['status'] === $decision && (int) $request['reviewed_by'] === $actor) {
                return;
            }
            if ($request['status'] !== 'pending') {
                throw new DomainException('This request has already been reviewed.');
            }

            $id = $decision === 'approved' ? $locations->activateApproved($employee, $actor, $request, $input, $at) : null;
            if (! $requests->decide($employee, $requestId, [
                'status' => $decision, 'reviewed_at' => AttendanceLocationPeriod::utc($at), 'reviewed_by' => $actor,
                'location_id' => $id, 'review_ciphertext' => (new EmployeeRecordEncryption())->seal($reason),
            ])) {
                throw new DomainException('This request has already been reviewed.');
            }

            // The decision reason is retained on the protected request. The shared audit holds the transition and its reference.
            $admin->record($actor, 'attendance_location.reviewed', $requestId, $employee, ['status' => 'pending'],
                ['status' => $decision, 'location_id' => $id, 'reason' => 'Employee location request reviewed']);
        });
    }
}
