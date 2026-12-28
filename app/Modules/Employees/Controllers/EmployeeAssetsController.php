<?php

namespace App\Modules\Employees\Controllers;

use App\Modules\Employees\Services\EmployeeAssets;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DomainException;

final class EmployeeAssetsController extends EmployeeRecordController
{
    public function assign(int $companyId, int $employeeId)
    {
        return $this->save($companyId, $employeeId, function (array $scope, int $actor) use ($employeeId): void {
            (new EmployeeAssets(db_connect()))->assign(
                $scope, $employeeId, $actor, $this->input('asset_tag'), $this->input('asset_name'),
                $this->input('reason'), $this->input('request_key'),
            );
        }, 'Asset assigned.');
    }

    public function recordReturn(int $companyId, int $employeeId, int $assetId)
    {
        return $this->save($companyId, $employeeId, function (array $scope, int $actor) use ($employeeId, $assetId): void {
            (new EmployeeAssets(db_connect()))->recordReturn($scope, $employeeId, $assetId, $actor, $this->input('reason'));
        }, 'Asset return recorded.');
    }

    private function save(int $companyId, int $employeeId, callable $operation, string $message)
    {
        try {
            $data = $this->record($companyId, $employeeId);
        } catch (DomainException) {
            return $this->denied();
        }

        $path = "organization/$companyId/employees/$employeeId/offboarding";
        try {
            return $this->employeeChange($path, fn () => $operation($data['scope'], (int) auth()->id()), $message);
        } catch (DatabaseException $error) {
            log_message('error', 'Employee asset write failed with database code {code}.', ['code' => $error->getCode()]);
            return redirect()->to(site_url($path))->with('admin_error', 'The asset change could not be saved. Check the current assignments before retrying.');
        }
    }
}
