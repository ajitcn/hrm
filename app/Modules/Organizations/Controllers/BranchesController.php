<?php

namespace App\Modules\Organizations\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Access\Services\ModuleActionAccess;
use App\Libraries\RecordQuery;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Organizations\Services\BranchDirectoryPresenter;
use App\Modules\Organizations\Services\BranchLocationDetails;
use DomainException;

final class BranchesController extends OrganizationController
{
    public function index(int $id)
    {
        try {
            [$org, $scope, $permissions, $branches] = $this->authorizeAction($id, 'branches', 'view');
        } catch (DomainException) {
            return $this->denied();
        }

        $section = 'branches';
        $path = "organization/$id/branches";
        $statuses = BranchDirectoryPresenter::STATUSES;
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), $statuses);
        $records = new OrganizationReadModel(db_connect());
        $data = compact('org', 'section', 'permissions', 'filters') + [
            'searchForm' => $filters + [
                'path' => $path, 'resetUrl' => site_url($path), 'label' => 'Search branches',
                'statuses' => $statuses, 'activeCount' => count(array_filter($filters, static fn ($value): bool => $value !== '')),
            ],
        ] + (new BranchDirectoryPresenter())->prepare(
            $records->branches($scope, $branches), $filters, ModuleActionAccess::allows($permissions, 'branches', 'update'),
            ModuleActionAccess::allows($permissions, 'branches', 'archive'),
        ) + ['canCreate' => ModuleActionAccess::allows($permissions, 'branches', 'create')];
        return $this->page($data);
    }

    public function save(int $id)
    {
        try {
            $recordId = $this->number('id');
            $action = match ($this->input('action')) {
                '' => $recordId === null ? 'create' : 'update',
                'archive', 'restore' => $recordId === null ? null : 'archive',
                default => null,
            };
            if ($action === 'update') {
                [, , , $branches] = $this->authorizeAction($id, 'branches', 'update');
                AdminAccess::requireBranch($branches, $recordId);
            }
        } catch (DomainException) {
            return $this->denied();
        }
        return $action === null ? $this->denied() : $this->saveSection($id, 'branches', ModuleActionAccess::permissions('branches', $action));
    }

    public function create(int $id)
    {
        try {
            [$org, , $permissions] = $this->authorizeAction($id, 'branches', 'create');
        } catch (DomainException) {
            return $this->denied();
        }

        return $this->page(compact('org', 'permissions') + [
            'section' => 'branches',
            'navigationKey' => 'branch-add',
            'pageTitle' => 'Add branch',
            'featureView' => 'App\Modules\Organizations\Views\org_branch_create',
        ]);
    }

    protected function sectionLocation(int $id, string $section): string
    {
        $url = parent::sectionLocation($id, $section);
        if ($this->input('origin') === 'branch-create') {
            return $url . '/new';
        }
        $filters = RecordQuery::filters($this->request->getPost('return_q'), $this->request->getPost('return_status'), BranchDirectoryPresenter::STATUSES);
        $query = http_build_query(array_filter($filters, static fn ($value): bool => $value !== ''));
        return $query === '' ? $url : $url . '?' . $query;
    }

    protected function saveFeature(Administration $admin, int $actor, array $org, array $scope, array $permissions, string $section): string
    {
        return $this->branch($admin, $actor, $org, $scope);
    }

    private function branch(Administration $admin, int $actor, array $org, array $scope): string
    {
        $id = $this->number('id');
        if ($id !== null) {
            $this->scopedRow('hr_branches', $scope, $id);
        }
        $action = $this->input('action');
        if ($id !== null && in_array($action, ['archive', 'restore'], true)) {
            $values = ['archived_at' => $action === 'archive' ? Administration::now() : null];
        } else {
            $values = ['name' => $this->name(), 'timezone' => $this->timezone($org['timezone'])] + $scope
                + BranchLocationDetails::fromInput($this->request->getPost('address'), $this->request->getPost('google_maps_url'));
        }
        $admin->saveOrganization($actor, 'branch', $id, $values);
        return 'Branch saved.';
    }
}
