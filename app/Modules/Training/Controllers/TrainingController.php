<?php

namespace App\Modules\Training\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Controllers\EmployeeRecordController;
use CodeIgniter\Database\Exceptions\DatabaseException;

abstract class TrainingController extends EmployeeRecordController
{
    protected function trainingContext(int $companyId): array
    {
        [$org, $scope, $permissions, $branches] = $this->authorize($companyId, 'training');
        [, , , $employeeBranches] = $this->authorize($companyId, 'employees');
        $employeeBranches = AdminAccess::intersectBranches($branches, $employeeBranches);
        return compact('org', 'scope', 'permissions', 'employeeBranches');
    }

    protected function trainingPage(array $data, string $view, string $title, string $key)
    {
        return $this->page($data + [
            'section' => 'employees', 'navigationKey' => $key, 'pageTitle' => $title,
            'featureView' => 'App\Modules\Training\Views\\' . $view,
        ]);
    }

    protected function trainingChange(string $path, callable $operation, string $message)
    {
        try {
            return $this->employeeChange($path, $operation, $message);
        } catch (DatabaseException $error) {
            log_message('error', 'Training write failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to(site_url($path))->with('admin_error', 'The training change could not be saved. Check the current record before retrying.');
        }
    }
}
