<?php

namespace App\Modules\Performance\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Controllers\EmployeeRecordController;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DomainException;

abstract class PerformanceController extends EmployeeRecordController
{
    protected function access(int $company, string $action): array
    {
        [$org, $scope, $permissions, $branches] = $this->authorizeAction($company, 'performance', $action, false);
        [, , , $employeeBranches] = $this->authorize($company, AdminAccess::EMPLOYEE_VIEW);
        $branches = AdminAccess::intersectBranches($branches, $employeeBranches);
        if ($action === 'approve') {
            [, , , $payrollBranches] = $this->authorize($company, 'payroll_inputs');
            $branches = AdminAccess::intersectBranches($branches, $payrollBranches);
        }
        if ($branches === [] || ! db_connect()->tableExists('hr_performance_reviews')) {
            throw new DomainException('Performance review access is required.');
        }
        return compact('org', 'scope', 'permissions', 'branches');
    }

    protected function performancePage(array $data, string $view, string $title)
    {
        return $this->page($data + [
            'section' => 'employees', 'navigationKey' => 'performance', 'pageTitle' => $title,
            'pageDescription' => '', 'featureView' => 'App\Modules\Performance\Views\\' . $view,
        ]);
    }

    protected function writeReview(string $path, callable $operation, string $success)
    {
        try {
            return $this->employeeChange($path, $operation, $success);
        } catch (DatabaseException $error) {
            log_message('error', 'Performance review write failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to(site_url($path))->with('admin_error', 'The review could not be saved. Reload the review before retrying.');
        }
    }
}
