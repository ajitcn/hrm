<?php

namespace App\Modules\Attendance\Controllers;

use DomainException;

final class AttendanceRegisterController extends AttendanceRegisterPage
{
    public function index(int $company)
    {
        return $this->register($company, false);
    }

    public function export(int $company)
    {
        return $this->register($company, true);
    }

    private function register(int $company, bool $download)
    {
        try {
            [$org, $scope, $permissions, $branches] = $this->authorize($company, 'attendance');
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->showRegister($scope, $branches, $org['timezone'], "organization/$company/attendance/register", $download,
            org: $org, permissions: $permissions);
    }
}
