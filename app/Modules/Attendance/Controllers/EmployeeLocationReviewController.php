<?php

namespace App\Modules\Attendance\Controllers;

use App\Modules\Attendance\Services\AttendanceLocationRequests;
use App\Modules\Attendance\Services\EmployeeAttendanceLocations;
use App\Modules\Organizations\Controllers\OrganizationController;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DateTimeImmutable;
use DomainException;

final class EmployeeLocationReviewController extends OrganizationController
{
    public function decide(int $companyId, int $employeeId, int $requestId)
    {
        try {
            [, $scope, , $branches] = $this->authorize($companyId, 'attendance_location');
            (new EmployeeAttendanceLocations(db_connect()))->authorizedEmployee($scope, $branches, $employeeId, (int) auth()->id());
        } catch (DomainException) {
            return $this->denied();
        }

        $redirect = redirect()->to(site_url("organization/$companyId/attendance/location/employees/$employeeId"));
        try {
            $input = [];
            foreach (['decision', 'reason', 'latitude', 'longitude', 'radius_km', 'starts_on', 'ends_on'] as $key) {
                $input[$key] = $this->input($key);
            }
            if ($this->request->getPost('address') !== null) {
                $input['address'] = $this->request->getPost('address');
            }
            (new AttendanceLocationRequests(db_connect()))->decide(
                $scope, $branches, $employeeId, $requestId, (int) auth()->id(), $input, new DateTimeImmutable(),
            );
            return $redirect->with('admin_notice', $input['decision'] === 'approved' ? 'Work location approved.' : 'Work location declined.');
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (DatabaseException $error) {
            log_message('error', 'Work location review failed with database code {code}.', ['code' => $error->getCode()]);
            return $redirect->with('admin_error', 'Unable to save the decision. Check the request before retrying.');
        }
    }
}
