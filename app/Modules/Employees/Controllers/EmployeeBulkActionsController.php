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
            && ($preview['allowedBranches'] ?? null) === $allowedBranches;
        if ($view === 'preview' && $usable) {
            $back = site_url(EmployeeBulkDirectory::path($path, ['view' => 'edit'] + ($preview['returnFilters'] ?? [])));
            return $this->employeePage($data + ['review' => $directory->review($preview), 'reason' => $preview['reason'],
                'token' => $preview['token'], 'back' => $back], 'bulk_actions');
        }

        $draft = $view === 'edit' && $usable ? $preview : null;
        $read = new OrganizationReadModel();
        $branches = array_column($read->branches($scope), null, 'id');
        if ($allowedBranches !== null) {
            $branches = array_intersect_key($branches, array_flip($allowedBranches));
        }
        $destinations = array_filter($branches, static fn (array $branch): bool => $branch['archived_at'] === null);
        $shifts = $read->shiftOptions($scope);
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
        $operations = [];
        if ($shifts !== []) {
            $operations['shift'] = 'Schedule a shift change';
        }
        if ($destinations !== [] && array_diff(['branches', 'users'], $permissions) === []) {
            $operations['branch'] = 'Transfer home branch today';
        }
        $collection = $directory->selection(array_slice($rows, 0, $size), $branches, $draft, $operations !== []);
        $operation = isset($operations[$draft['operation'] ?? '']) ? $draft['operation'] : array_key_first($operations);
        $form = [
            'operation' => $operation, 'reason' => $draft['reason'] ?? '', 'date' => $draft['date'] ?? '',
            'target' => $draft['target'] ?? null,
            'fields' => ['return_q' => $search, 'return_branch' => (string) $branch, 'return_page' => (string) $page],
        ];

        return $this->employeePage($data + ['review' => null] + compact('branches', 'destinations', 'shifts', 'branch', 'search',
            'collection', 'page', 'previous', 'next', 'activeFilterCount', 'operations', 'form'), 'bulk_actions');
    }

    public function preview(int $companyId)
    {
        try {
            [, $scope, $permissions, $allowedBranches] = $this->authorize($companyId, 'employees');
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$companyId/employees/bulk";
        $input = $this->request->getPost() ?? [];
        $filters = EmployeeBulkDirectory::filters([
            'q' => $input['return_q'] ?? null, 'branch' => $input['return_branch'] ?? null, 'page' => $input['return_page'] ?? null,
        ]);
        try {
            $preview = (new EmployeeBulkActions(db_connect(), $allowedBranches))->preview($scope, (int) auth()->id(), $permissions, $input);
        } catch (DomainException $error) {
            return redirect()->to(site_url(EmployeeBulkDirectory::path($path, $filters)))->with('admin_error', $error->getMessage());
        }
        session()->set($this->key($companyId), $preview + ['returnFilters' => $filters, 'allowedBranches' => $allowedBranches]);

        return redirect()->to(site_url($path) . '?view=preview');
    }

    public function apply(int $companyId)
    {
        try {
            [, $scope, $permissions, $allowedBranches] = $this->authorize($companyId, 'employees');
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$companyId/employees/bulk";
        $preview = session()->get($this->key($companyId));
        $return = EmployeeBulkDirectory::path($path, $preview['returnFilters'] ?? []);
        return $this->employeeChange($path . '?view=preview', function () use ($preview, $scope, $permissions, $allowedBranches): void {
            $token = $this->request->getPost('token');
            if (! is_array($preview) || ! is_string($token) || ! hash_equals($preview['token'], $token)) {
                throw new DomainException('Preview the changes before applying them.');
            }
            (new EmployeeBulkActions(db_connect(), $allowedBranches))->apply($scope, (int) auth()->id(), $permissions, $preview);
        }, 'Bulk employee changes applied.', $return);
    }

    private function key(int $companyId): string
    {
        return 'employee_bulk_' . $companyId;
    }
}
