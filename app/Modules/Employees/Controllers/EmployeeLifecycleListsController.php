<?php

namespace App\Modules\Employees\Controllers;

use App\Modules\Employees\Services\EmployeeLifecycleLists;
use DomainException;

final class EmployeeLifecycleListsController extends EmployeeRecordController
{
    public function futureStarters(int $companyId)
    {
        return $this->listPage($companyId, 'future-starters');
    }

    public function leavers(int $companyId)
    {
        return $this->listPage($companyId, 'leavers');
    }

    public function probation(int $companyId)
    {
        return $this->listPage($companyId, 'probation-reviews');
    }

    private function listPage(int $companyId, string $navigationKey)
    {
        try {
            [$org, $scope, $permissions, $branches] = $this->authorize($companyId, 'employees');
        } catch (DomainException) {
            return $this->denied();
        }

        $data = (new EmployeeLifecycleLists(db_connect()))->forOrganization(
            $org, $scope, $navigationKey, $this->request->getGet() ?? [], (int) auth()->id(), $branches,
        );
        return $this->employeePage(compact('org', 'permissions', 'navigationKey') + $data, 'lifecycle_list');
    }
}
