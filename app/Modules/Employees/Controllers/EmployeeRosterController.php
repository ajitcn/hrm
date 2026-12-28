<?php

namespace App\Modules\Employees\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Access\Services\AdminAccess;
use App\Modules\Employees\Services\EmployeeAccessGrant;
use App\Modules\Employees\Services\EmployeeRoster;
use App\Modules\Employees\Services\ReportingLineDirectory;
use App\Modules\Employees\Services\ReportingManagerAssignment;
use DomainException;

final class EmployeeRosterController extends EmployeeRecordController
{
    public function accessHolders(int $companyId)
    {
        try {
            [$org, $scope, $permissions] = $this->authorizeAccessHolders($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $data = (new EmployeeRoster(db_connect()))->accessHolders($scope, $this->request->getGet() ?? [], $org['timezone']);
        return $this->employeePage(compact('org', 'permissions') + $data + ['navigationKey' => 'access-holders'], 'access_holders');
    }

    public function saveAccessHolder(int $companyId, int $grantId)
    {
        try {
            [, $scope] = $this->authorizeAccessHolders($companyId);
        } catch (DomainException) {
            return $this->denied();
        }

        $operation = $this->input('operation');
        $path = EmployeeRoster::accessHoldersPath($companyId, $this->request->getPost() ?? []);
        if ($operation === 'restore') {
            return $this->employeeChange($path, fn () => (new EmployeeAccessGrant(db_connect()))->restore(
                $scope, $grantId, (int) auth()->id(), $this->input('expected_granted_at'),
                $this->input('expected_revoked_at'), $this->input('reason'),
            ), 'Access grant restored.');
        }
        $replacement = $operation === 'change_role' ? $this->input('new_role') : null;
        return $this->employeeChange($path, function () use ($operation, $scope, $grantId, $replacement): void {
            if (! in_array($operation, ['change_role', 'revoke'], true)) {
                throw new DomainException('Choose an available access action.');
            }
            (new EmployeeAccessGrant(db_connect()))->save(
                $scope, $grantId, (int) auth()->id(), $this->input('expected_granted_at'), $this->input('reason'), $replacement,
            );
        }, $operation === 'revoke' ? 'Access grant revoked.' : 'Access role changed.');
    }

    private function authorizeAccessHolders(int $companyId): array
    {
        $access = $this->authorize($companyId, 'users');
        if (! in_array('employees', $access[2], true)) {
            throw new DomainException('Employee directory access is required.');
        }
        return $access;
    }

    public function reportingLines(int $companyId)
    {
        try {
            [$org, $scope, $permissions, $branches] = $this->authorize($companyId, 'employees');
        } catch (DomainException) {
            return $this->denied();
        }
        $data = (new ReportingLineDirectory(db_connect()))->prepare($scope, $this->request->getGet() ?? [], $permissions, $branches);
        return $this->employeePage(compact('org', 'permissions') + $data + ['navigationKey' => 'reporting-lines'], 'reporting_lines');
    }

    public function saveReportingManager(int $companyId, int $employeeId)
    {
        try {
            ['scope' => $scope, 'permissions' => $permissions, 'employeeBranches' => $branches] = $this->record($companyId, $employeeId);
            if (! AdminAccess::canUpdateEmployees($permissions)) {
                return $this->denied();
            }
        } catch (DomainException) {
            return $this->denied();
        }

        $input = $this->request->getPost() ?? [];
        $expected = ($input['expected_manager_id'] ?? null) === '0' ? 0 : RecordQuery::positiveId($input['expected_manager_id'] ?? null);
        $path = ReportingLineDirectory::returnPath($companyId, $input);
        $assignment = new ReportingManagerAssignment(db_connect(), $branches);
        $actor = (int) auth()->id();
        $reason = $this->input('reason');
        if ($this->input('operation') === 'remove') {
            return $this->employeeChange($path, fn () => $assignment->remove($scope, $employeeId, $actor, $expected, $reason),
                'Reporting manager removed.');
        }
        return $this->employeeChange(
            $path,
            fn () => $assignment->change(
                $scope, $employeeId, $actor, RecordQuery::positiveId($input['manager_id'] ?? null), $expected, $reason,
            ),
            'Reporting manager saved.',
        );
    }
}
