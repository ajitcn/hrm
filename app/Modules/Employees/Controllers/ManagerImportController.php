<?php

namespace App\Modules\Employees\Controllers;

use App\Modules\Employees\Services\EmployeeWorkbook;
use App\Modules\Employees\Services\ManagerImport;
use App\Modules\Employees\Services\ManagerImportPresenter;
use App\Modules\Reports\Services\ExcelReport;
use DomainException;

final class ManagerImportController extends EmployeeRecordController
{
    private const KEY = 'reporting_manager_review';

    public function index(int $id)
    {
        try {
            [$org, $scope, $permissions, $branches] = $this->authorize($id, 'employees');
            $pending = $this->pending($scope, $branches);
            $review = null;
            if ($pending) {
                $result = (new ManagerImport(db_connect(), $branches))->review($scope, $pending['rows']);
                if ($pending['signature'] !== $result['signature']) {
                    $pending['signature'] = $result['signature'];
                    $pending['token'] = bin2hex(random_bytes(24));
                    session()->setTempdata(self::KEY, $pending, max(1, $pending['expires'] - time()));
                }
                $review = (new ManagerImportPresenter())->present($result, $pending['token']);
            }
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$id/employees/manager-import";
        return $this->employeePage(compact('org', 'permissions', 'review', 'path') + [
            'navigationKey' => 'reporting-lines', 'pageTitle' => 'Assign reporting managers',
            'primaryRecordAction' => ['label' => $review ? 'Replace file' : 'Upload assignments',
                'href' => '#manager-upload', 'icon' => 'plus', 'editor' => true],
        ], 'manager_import');
    }

    public function sample(int $id)
    {
        try {
            $this->authorize($id, 'employees');
        } catch (DomainException) {
            return $this->denied();
        }
        $file = (new ExcelReport())->render(EmployeeWorkbook::MANAGER_HEADERS,
            [['EMP-002', 'EMP-001'], ['EMP-003', 'EMP-001']], [26, 36]);
        return $this->response->download('manager-assignments.xlsx', $file, true)->setHeader('Cache-Control', 'private, no-store');
    }

    public function preview(int $id)
    {
        try {
            [, $scope, , $branches] = $this->authorize($id, 'employees');
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->employeeChange("organization/$id/employees/manager-import", function () use ($scope, $branches): void {
            session()->removeTempdata(self::KEY);
            $file = $this->request->getFile('assignments_xlsx');
            if (! $file || ! $file->isValid() || $file->getSize() > 1048576
                || strtolower(pathinfo($file->getClientName(), PATHINFO_EXTENSION)) !== 'xlsx') {
                throw new DomainException('Choose a manager assignment .xlsx file up to 1 MB.');
            }
            $rows = (new EmployeeWorkbook())->rows($file->getTempName(), managers: true);
            if (! $rows || strlen(serialize($rows)) > 250000) {
                throw new DomainException('Use the two-column template with 1 to 250 assignments.');
            }
            session()->setTempdata(self::KEY, compact('scope', 'branches', 'rows') + [
                'actor' => (int) auth()->id(), 'expires' => time() + 900, 'signature' => null, 'token' => bin2hex(random_bytes(24)),
            ], 900);
        }, 'Review the assignments below. No managers have changed.');
    }

    public function confirm(int $id)
    {
        return $this->finish($id, true);
    }

    public function discard(int $id)
    {
        return $this->finish($id, false);
    }

    private function finish(int $id, bool $commit)
    {
        try {
            [, $scope, , $branches] = $this->authorize($id, 'employees');
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->employeeChange("organization/$id/employees/manager-import", function () use ($scope, $branches, $commit): void {
            $pending = $this->pending($scope, $branches);
            if (! $pending || ! hash_equals($pending['token'], $this->input('token'))) {
                throw new DomainException('Review expired or changed. Open the current review or upload again.');
            }
            if ($commit) {
                (new ManagerImport(db_connect(), $branches))->confirm($scope, (int) auth()->id(),
                    $pending['rows'], $pending['signature'], $this->input('reason'));
            }
            session()->removeTempdata(self::KEY);
        }, $commit ? 'Reporting managers updated.' : 'Assignment review discarded.');
    }

    private function pending(array $scope, ?array $branches): ?array
    {
        $pending = session()->getTempdata(self::KEY);
        return is_array($pending) && $pending['actor'] === (int) auth()->id() && $pending['scope'] === $scope
            && $pending['branches'] === $branches && $pending['expires'] > time() ? $pending : null;
    }
}
