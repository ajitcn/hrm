<?php

namespace App\Modules\Attendance\Controllers;

use App\Modules\Attendance\Services\AttendancePlaceSearch;
use App\Modules\Attendance\Services\Attendance;
use App\Modules\Attendance\Services\EmployeeAttendanceLocations;
use App\Modules\Attendance\Services\GoogleMapsShareLink;
use App\Modules\Organizations\Controllers\OrganizationController;
use App\Modules\Organizations\Models\OrganizationReadModel;
use Config\AttendanceMaps;
use DomainException;

final class AttendancePlaceSearchController extends OrganizationController
{
    public function branch(int $companyId, int $branchId)
    {
        return $this->search($companyId, $branchId, false);
    }

    public function employee(int $companyId, int $employeeId)
    {
        return $this->search($companyId, $employeeId, true);
    }

    public function own()
    {
        $actor = (int) auth()->id();
        $employee = (new Attendance(db_connect()))->employee($actor);
        if ($employee === null) {
            return $this->denied();
        }
        return $this->results($employee, [(int) $employee['branch_id']], true, $actor);
    }

    private function search(int $companyId, int $targetId, bool $employee)
    {
        try {
            [, $scope, , $branchIds] = $this->authorize($companyId, 'attendance_location');
            $actor = (int) auth()->id();
            if ($employee) {
                (new EmployeeAttendanceLocations(db_connect()))->authorizedEmployee($scope, $branchIds, $targetId, $actor);
            } elseif (($branchIds !== null && ! in_array($targetId, $branchIds, true))
                || (new OrganizationReadModel())->activeBranch($scope, $targetId) === null) {
                return $this->denied();
            }
        } catch (DomainException) {
            return $this->denied();
        }

        return $this->results($scope, $branchIds, $employee, $actor);
    }

    private function results(array $scope, ?array $branchIds, bool $employee, int $actor)
    {
        $this->response->noCache();
        try {
            $pinLink = $this->input('pin_link');
            if ($pinLink !== '') {
                $expanded = (new GoogleMapsShareLink())->expand($pinLink, $actor);
                return $this->response->setJSON(['pinLink' => $expanded]);
            }

            $search = new AttendancePlaceSearch(config(AttendanceMaps::class));
            $locality = $this->input('plus_locality');
            $results = $locality === ''
                ? $search->search($this->input('q'), $scope, $branchIds, $employee, $actor, $this->input('source'), [
                    'city' => $this->input('city'), 'postcode' => $this->input('postcode'),
                ])
                : $search->plusCodeReference($locality, $actor);
            return $this->response->setJSON(['results' => $results]);
        } catch (DomainException $error) {
            return $this->response->setStatusCode(400)->setJSON(['error' => $error->getMessage()]);
        }
    }
}
