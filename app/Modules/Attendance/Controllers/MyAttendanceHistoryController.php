<?php

namespace App\Modules\Attendance\Controllers;

use App\Modules\Attendance\Models\AttendanceRegisterModel;
use App\Modules\Employees\Models\EmployeeModel;

final class MyAttendanceHistoryController extends AttendanceRegisterPage
{
    public function index()
    {
        return $this->history(false);
    }

    public function export()
    {
        return $this->history(true);
    }

    private function history(bool $download)
    {
        $db = db_connect();
        $employee = (new EmployeeModel($db))->activeForAccount((int) auth()->id());
        if ($employee === null) {
            return $this->denied();
        }
        $branches = (new AttendanceRegisterModel($db))->ownBranchIds($employee);
        $scope = ['tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id']];
        return $this->showRegister($scope, $branches, $employee['timezone'], 'my-attendance/history', $download, (int) $employee['id']);
    }
}
