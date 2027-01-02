<?php

namespace App\Modules\Employees\Controllers;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Services\EmployeeBulkActions;
use App\Modules\Employees\Services\EmployeeBulkDirectory;
use App\Modules\Organizations\Models\OrganizationReadModel;
use DomainException;

final class EmployeeBulkActionsController extends EmployeeRecordController
{
    public function index(int $companyId)
    {
        try {
            [$org, $scope, $permissions, $allowedBranches] = $this->authorize($companyId, 'employees');
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$companyId/employees/bulk";
        $data = compact('org', 'permissions', 'path') + ['navigationKey' => 'employee-bulk'];
        $directory = new EmployeeBulkDirectory();
        $preview = session()->get($this->key($companyId));
        $actor = (int) auth()->id();
        $view = $this->request->getGet('view');
        $usable = is_array($preview) && $preview['actor'] === $actor && $preview['expires'] >= time()
            && ($preview['allowedBranches'] ?? null) === ($preview['operation'] === 'branch'
                ? $this->transferBranches($org, $allowedBranches) : $allowedBranches);
        if ($view === 'preview' && $usable) {
            $back = $preview['profile'] ?? null;
            $back = $back ? site_url("organization/$companyId/employees/$back") . '#quick-job' : site_url(EmployeeBulkDirectory::path($path, ['view' => 'edit'] + ($preview['returnFilters'] ?? [])));
            if (isset($preview['directoryReturn'])) {
                $back = site_url($preview['directoryReturn']);
            }
            return $this->employeePage($data + ['review' => $directory->review($preview), 'reason' => $preview['reason'],
                'token' => $preview['token'], 'back' => $back], 'bulk_actions');
        }

        $draft = $view === 'edit' && $usable ? $preview : null;
        $read = new OrganizationReadModel();
        $branches = array_column($read->branches($scope), null, 'id');
        if ($allowedBranches !== null) {
            $branches = array_intersect_key($branches, array_flip($allowedBranches));
        }
        $options = $directory->options($scope, $permissions, $allowedBranches);
        $filters = EmployeeBulkDirectory::filters($this->request->getGet() ?? []);
        if (! isset($branches[$filters['branch'] ?? 0])) {
            unset($filters['branch']);
        }
        $branch = $filters['branch'] ?? 0;
        $search = $filters['q'] ?? '';
        $page = $filters['page'] ?? 1;
        $searchFilters = array_diff_key($filters, ['page' => true]);
        $size = EmployeeBulkActions::PAGE_SIZE;
        $rows = (new EmployeeModel())->bulkCandidates($scope, $actor, $search, $branch, $size + 1, ($page - 1) * $size, $allowedBranches);
        $previous = $page > 1 ? site_url(EmployeeBulkDirectory::path($path, $searchFilters + ['page' => $page - 1])) : '';
        $next = count($rows) > $size && $page < 100000 ? site_url(EmployeeBulkDirectory::path($path, $searchFilters + ['page' => $page + 1])) : '';
        $activeFilterCount = count($searchFilters);
        $operations = $options['operations'];
        $collection = $directory->selection(array_slice($rows, 0, $size), $branches, $draft, $operations !== []);
        $operation = isset($operations[$draft['operation'] ?? '']) ? $draft['operation'] : array_key_first($operations);
        $form = [
            'operation' => $operation, 'reason' => $draft['reason'] ?? '', 'date' => $draft['date'] ?? '',
            'target' => $draft['target'] ?? null,
            'fields' => ['return_q' => $search, 'return_branch' => (string) $branch, 'return_page' => (string) $page],
        ];

        return $this->employeePage($data + ['review' => null] + $options + compact('branches', 'branch', 'search',
            'collection', 'page', 'previous', 'next', 'activeFilterCount', 'operations', 'form'), 'bulk_actions');
    }

    public function preview(int $companyId)
    {
        try {
            [$org, $scope, $permissions, $allowedBranches] = $this->authorize($companyId, 'employees');
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$companyId/employees/bulk";
        $input = $this->request->getPost() ?? [];
        $directoryReturn = null;
        if (($input['directory'] ?? '') === '1' && ($input['operation'] ?? '') === 'branch') {
            $fields = is_array($input['return_filters'] ?? null) ? $input['return_filters'] : [];
            $safe = array_filter(array_intersect_key($fields, array_flip(['q', 'employee_number', 'branch', 'department', 'designation', 'status', 'probation', 'order_by'])),
                static fn ($value) => is_string($value) && mb_strlen($value) <= 120);
            $directoryReturn = EmployeeBulkDirectory::path("organization/$companyId/employees", $safe);
        }
        $filters = EmployeeBulkDirectory::filters([
            'q' => $input['return_q'] ?? null, 'branch' => $input['return_branch'] ?? null, 'page' => $input['return_page'] ?? null,
        ]);
        if (($input['operation'] ?? '') === 'branch') {
            $allowedBranches = $this->transferBranches($org, $allowedBranches);
        }
        $profile = ($input['profile'] ?? '') === '1' && is_array($input['employee_ids'] ?? null)
            && count($input['employee_ids']) === 1 ? (int) ($input['employee_ids'][0] ?? 0) : 0;
        try {
            $service = new EmployeeBulkActions(db_connect(), $allowedBranches);
            $file = $this->request->getFile('selection_xlsx');
            if ($file && $file->getError() !== UPLOAD_ERR_NO_FILE) {
                if (! $file->isValid() || $file->getSize() > 1048576 || strtolower($file->getClientExtension()) !== 'xlsx'
                    || ! empty($input['employee_ids']) || $profile) {
                    throw new DomainException('Choose an Excel file up to 1 MB or select employees manually, using only one method.');
                }
                $input['employee_ids'] = $service->spreadsheetSelection($scope, $file->getTempName());
            }
            $preview = $service->preview($scope, (int) auth()->id(), $permissions, $input);
            if ($directoryReturn !== null) {
                $preview['directoryReturn'] = $directoryReturn;
            }
            if ($profile && isset(EmployeeBulkActions::JOB[$preview['operation']])) {
                $service->apply($scope, (int) auth()->id(), $permissions, $preview);
                return redirect()->to(site_url("organization/$companyId/employees/$profile"))->with('admin_notice', 'Employee assignment updated.');
            }
        } catch (DomainException $error) {
            if ($directoryReturn !== null) {
                return redirect()->to(site_url($directoryReturn))->with('admin_error', $error->getMessage());
            }
            return redirect()->to($profile ? site_url("organization/$companyId/employees/$profile") . '#quick-job' : site_url(EmployeeBulkDirectory::path($path, $filters)))->with('admin_error', $error->getMessage());
        }
        session()->set($this->key($companyId), $preview + ['profile' => $profile, 'returnFilters' => $filters, 'allowedBranches' => $allowedBranches]);

        return redirect()->to(site_url($path) . '?view=preview');
    }

    public function apply(int $companyId)
    {
        try {
            [$org, $scope, $permissions, $allowedBranches] = $this->authorize($companyId, 'employees');
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$companyId/employees/bulk";
        $preview = session()->get($this->key($companyId));
        if (($preview['operation'] ?? '') === 'branch') {
            $allowedBranches = $this->transferBranches($org, $allowedBranches);
        }
        $return = ! empty($preview['profile']) ? "organization/$companyId/employees/" . $preview['profile'] : EmployeeBulkDirectory::path($path, $preview['returnFilters'] ?? []);
        $return = $preview['directoryReturn'] ?? $return;
        return $this->employeeChange($path . '?view=preview', function () use ($preview, $scope, $permissions, $allowedBranches): void {
            $token = $this->request->getPost('token');
            if (! is_array($preview) || ! is_string($token) || ! hash_equals($preview['token'], $token)) {
                throw new DomainException('Preview the changes before applying them.');
            }
            (new EmployeeBulkActions(db_connect(), $allowedBranches))->apply($scope, (int) auth()->id(), $permissions, $preview);
        }, isset($preview['directoryReturn']) ? 'Home branch updated.' : (! empty($preview['profile']) ? 'Employee assignment updated.' : 'Bulk employee changes applied.'), $return);
    }

    private function key(int $companyId): string
    {
        return 'employee_bulk_' . $companyId;
    }
}
