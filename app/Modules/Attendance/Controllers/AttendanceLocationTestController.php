<?php

namespace App\Modules\Attendance\Controllers;

use App\Modules\Attendance\Services\AttendanceGeofence;
use App\Modules\Attendance\Services\EmployeeAttendanceLocations;
use App\Modules\Organizations\Controllers\OrganizationController;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DomainException;

final class AttendanceLocationTestController extends OrganizationController
{
    public function branch(int $companyId, int $branchId)
    {
        return $this->test($companyId, $branchId, false);
    }

    public function employee(int $companyId, int $employeeId)
    {
        return $this->test($companyId, $employeeId, true);
    }

    private function test(int $companyId, int $targetId, bool $employee)
    {
        try {
            [, $scope, , $branches] = $this->authorize($companyId, 'attendance_location');
            if ($employee) {
                (new EmployeeAttendanceLocations(db_connect()))->authorizedEmployee($scope, $branches, $targetId, (int) auth()->id());
            } elseif (($branches !== null && ! in_array($targetId, $branches, true))
                || (new OrganizationReadModel())->activeBranch($scope, $targetId) === null) {
                return $this->denied();
            }
        } catch (DomainException) {
            return $this->denied();
        }

        $this->response->noCache();
        try {
            $result = AttendanceGeofence::preview([
                'latitude' => $this->input('latitude'), 'longitude' => $this->input('longitude'), 'radius_km' => $this->input('radius_km'),
            ], [
                'latitude' => $this->input('test_latitude'), 'longitude' => $this->input('test_longitude'),
                'accuracy_m' => $this->input('test_accuracy'),
            ]);
            return $this->response->setJSON(['preview' => $result]);
        } catch (DomainException $error) {
            return $this->response->setStatusCode(400)->setJSON(['error' => $error->getMessage()]);
        }
    }
}
