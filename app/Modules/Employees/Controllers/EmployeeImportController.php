<?php

namespace App\Modules\Employees\Controllers;

use App\Modules\Employees\Services\EmployeeImport;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DomainException;

final class EmployeeImportController extends EmployeeRecordController
{
    public function index(int $id)
    {
        try {
            [$org, $scope, $permissions, $allowedBranches] = $this->authorize($id, 'employees');
        } catch (DomainException) {
            return $this->denied();
        }
        $branches = array_filter((new OrganizationReadModel())->branches($scope), static fn ($branch) => $branch['archived_at'] === null
            && ($allowedBranches === null || in_array((int) $branch['id'], $allowedBranches, true)));
        $headers = implode(',', EmployeeImport::HEADERS);
        $primaryRecordAction = ['label' => 'Import employees', 'href' => '#employee-import', 'icon' => 'plus', 'editor' => true];
        return $this->employeePage(compact('org', 'permissions', 'branches', 'headers', 'primaryRecordAction'), 'import');
    }

    public function save(int $id)
    {
        try {
            [, $scope, , $branches] = $this->authorize($id, 'employees');
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->employeeChange("organization/$id/employees/import", function () use ($scope, $branches): void {
            $upload = $this->request->getFile('employees_csv');
            if ($upload === null || ! $upload->isValid() || $upload->getSize() > 1024 * 1024) {
                throw new DomainException('Choose a CSV or Excel .xlsx file up to 1 MB.');
            }
            $format = strtolower(pathinfo($upload->getClientName(), PATHINFO_EXTENSION));
            (new EmployeeImport(db_connect()))->import($scope, (int) auth()->id(), $upload->getTempName(), $format, $branches);
        }, 'Employee drafts imported. Review them in the directory.');
    }
}
