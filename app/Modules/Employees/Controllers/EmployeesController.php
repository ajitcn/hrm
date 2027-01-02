<?php

namespace App\Modules\Employees\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Models\EmployeeDirectoryModel;
use App\Modules\Employees\Services\EmployeeDirectoryPresenter;
use App\Modules\Employees\Services\EmployeeManagement;
use App\Modules\Organizations\Services\Administration;
use DomainException;

final class EmployeesController extends EmployeeRecordController
{
    public function index(int $id)
    {
        try {
            [$org, $scope, $permissions, $branches] = $this->authorize($id, AdminAccess::EMPLOYEE_VIEW);
        } catch (DomainException) {
            return $this->denied();
        }

        $data = $this->directoryData($org, $scope, $permissions, $branches) + [
            'section' => 'employees',
        ];
        $data['creationEvents'] = (new EmployeeDirectoryModel())->creationEvents($scope, $data['employees'], $data['onboarding']);
        $data['transferScope'] = array_diff(['employees', 'branches', 'users'], $permissions) === []
            ? $this->transferBranches($org, $branches) : [];
        $data += (new EmployeeDirectoryPresenter())->prepare(
            $data,
            'organization/' . $id . '/employees',
            $this->request->getGet() ?? [],
        );
        return $this->page($data);
    }

    public function save(int $id)
    {
        return $this->saveSection($id, 'employees', AdminAccess::EMPLOYEE_VIEW);
    }
    protected function saveFeature(Administration $admin, int $actor, array $org, array $scope, array $permissions, string $section): string
    {
        return $this->saveEmployee($admin, $actor, $scope, $permissions);
    }

    private function saveEmployee(Administration $admin, int $actor, array $scope, array $permissions): string
    {
        [$org, , , $branches] = $this->authorize((int) $scope['company_id'], AdminAccess::EMPLOYEE_VIEW);
        $employees = new EmployeeManagement(db_connect(), $this->request->getPost(), $branches, AdminAccess::organizationAccess($actor, $org));
        $result = $employees->save($admin, $actor, $scope, $permissions);
        if (isset($result['invite_code'])) {
            session()->setFlashdata('invite_code', $result['invite_code']);
        }
        return $result['message'];
    }

}
