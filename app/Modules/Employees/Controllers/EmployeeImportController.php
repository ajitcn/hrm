<?php

namespace App\Modules\Employees\Controllers;

use App\Modules\Employees\Services\EmployeeImport;
use App\Modules\Employees\Services\EmployeeImportPresenter;
use App\Modules\Employees\Services\EmployeeWorkbook;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DomainException;

final class EmployeeImportController extends EmployeeRecordController
{
    private const KEY = 'employee_directory_review';

    public function index(int $id)
    {
        try {
            [$org, $scope, $permissions, $allowedBranches] = $this->authorize($id, 'employees');
            $pending = $this->pending($scope, $allowedBranches);
            $review = null;
            if ($pending !== null) {
                $result = (new EmployeeImport(db_connect()))->review($scope, $pending['rows'], $allowedBranches);
                // Issue a fresh confirmation only for the rows and branch mappings actually rendered.
                if ($pending['signature'] !== $result['signature']) {
                    $pending['signature'] = $result['signature'];
                    $pending['token'] = bin2hex(random_bytes(24));
                    session()->setTempdata(self::KEY, $pending, max(1, $pending['expires'] - time()));
                }
                $review = (new EmployeeImportPresenter())->present($result, $pending['token']);
            }
        } catch (DomainException) {
            return $this->denied();
        }
        $branches = $this->activeBranches($scope, $allowedBranches);
        $sampleUrl = site_url("organization/$id/employees/import/sample.xlsx");
        $directoryHeaders = implode(', ', EmployeeWorkbook::DIRECTORY_HEADERS);
        $primaryRecordAction = ['label' => $review ? 'Replace file' : 'Upload file', 'href' => '#employee-import', 'icon' => 'plus', 'editor' => true];
        return $this->employeePage(compact('org', 'permissions', 'branches', 'directoryHeaders', 'primaryRecordAction', 'review', 'sampleUrl'), 'import');
    }

    private function activeBranches(array $scope, ?array $allowedBranches): array
    {
        return array_values(array_filter((new OrganizationReadModel())->branches($scope, $allowedBranches),
            static fn ($branch) => $branch['archived_at'] === null));
    }

    public function sample(int $id)
    {
        try {
            [$org, $scope, , $allowedBranches] = $this->authorize($id, 'employees');
        } catch (DomainException) {
            return $this->denied();
        }
        try {
            $branches = $this->activeBranches($scope, $allowedBranches);
            $file = (new EmployeeWorkbook())->sample($org, $branches);
            return $this->response->download('employee-import-sample.xlsx', $file, true)
                ->setHeader('Cache-Control', 'private, no-store');
        } catch (DomainException $error) {
            return redirect()->to(site_url("organization/$id/employees/import"))->with('admin_error', $error->getMessage());
        }
    }

    public function preview(int $id)
    {
        try {
            [, $scope, , $branches] = $this->authorize($id, 'employees');
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->employeeChange("organization/$id/employees/import", function () use ($scope, $branches): void {
            // Replacing a file invalidates any older confirmation, even if parsing fails.
            session()->removeTempdata(self::KEY);
            $upload = $this->request->getFile('employees_xlsx');
            if ($upload === null || ! $upload->isValid() || $upload->getSize() > 1024 * 1024
                || strtolower(pathinfo($upload->getClientName(), PATHINFO_EXTENSION)) !== 'xlsx') {
                throw new DomainException('Choose an employee directory .xlsx file up to 1 MB.');
            }
            $rows = (new EmployeeImport(db_connect()))->read($upload->getTempName());
            session()->setTempdata(self::KEY, compact('scope', 'branches', 'rows') + [
                'actor' => (int) auth()->id(), 'expires' => time() + 900, 'signature' => null, 'token' => bin2hex(random_bytes(24)),
            ], 900);
        }, 'File loaded for review. No drafts have been created.');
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
        return $this->employeeChange("organization/$id/employees/import", function () use ($scope, $branches, $commit): void {
            $pending = $this->pending($scope, $branches);
            $token = $this->request->getPost('token');
            if (! $pending || ! is_string($token) || ! hash_equals($pending['token'], $token)) {
                throw new DomainException('This review expired or changed. Open the current review or upload the file again.');
            }
            if ($commit) {
                (new EmployeeImport(db_connect()))->confirm($scope, (int) auth()->id(), $pending['rows'],
                    $branches, $pending['signature']);
            }
            session()->removeTempdata(self::KEY);
        }, $commit ? 'Employee drafts imported. No invitations were sent.' : 'Review discarded.');
    }

    private function pending(array $scope, ?array $branches): ?array
    {
        $pending = session()->getTempdata(self::KEY);
        return is_array($pending) && $pending['actor'] === (int) auth()->id() && $pending['scope'] === $scope
            && $pending['branches'] === $branches && $pending['expires'] > time() ? $pending : null;
    }
}
