<?php

namespace App\Modules\Work\Controllers;

use App\Modules\Access\Services\ModuleActionAccess;
use App\Libraries\RecordQuery;
use App\Modules\Work\Models\WorkProjectModel;
use App\Modules\Work\Services\WorkPresenter;
use App\Modules\Work\Services\WorkProjects;
use DomainException;

final class WorkProjectsController extends WorkController
{
    public function index(int $company)
    {
        try {
            [$org, $scope, $permissions, $allowed] = $this->authorizeAction($company, 'projects', 'view');
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$company/projects";
        $model = new WorkProjectModel();
        $canCreate = ModuleActionAccess::allows($permissions, 'projects', 'create');
        $canUpdate = ModuleActionAccess::allows($permissions, 'projects', 'update');
        $branches = $model->branches($scope, $allowed);
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), ['Active', 'Archived']);
        $page = min(100000, filter_var($this->request->getGet('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1);
        $query = $model->visible($scope, $allowed);
        if ($filters['q'] !== '') {
            $query->groupStart()->like('hr_work_projects.name', $filters['q'])->orLike('b.name', $filters['q'])->groupEnd();
        }
        if ($filters['status'] !== '') {
            $query->where($filters['status'] === 'Archived' ? 'hr_work_projects.archived_at !=' : 'hr_work_projects.archived_at', null);
        }
        $total = $query->countAllResults(false);
        $projects = $query->orderBy('b.name')->orderBy('hr_work_projects.name')->get(30, ($page - 1) * 30)->getResultArray();
        $rows = array_map(static fn (array $project): array => [
            'name' => $project['name'], 'cells' => [
                $project['branch_name'], ['badge' => $project['archived_at'] === null ? 'Active' : 'Archived', 'active' => $project['archived_at'] === null],
            ],
            'actions' => $canUpdate && $project['branch_archived_at'] === null
                ? [['label' => 'Edit', 'href' => '#project-' . $project['id'], 'editor' => true, 'quiet' => true, 'icon' => 'edit']]
                : [],
        ], $projects);
        $collection = [
            'key' => 'work-projects', 'heading' => 'Branch projects', 'nameColumn' => 'Project', 'columns' => ['Branch', 'Status'],
            'rows' => $rows, 'meta' => RecordQuery::countLabel(count($rows), $total, 'project', 'projects'),
            'empty' => 'No projects match this view.', 'responsiveRows' => true,
        ];
        $searchForm = (new WorkPresenter())->search($path, $filters + ['statuses' => ['Active', 'Archived']], 'Project or branch');
        $pager = ['page' => $page, 'more' => $page * 30 < $total, 'filters' => array_filter($filters)];
        return $this->workPage(compact('org', 'permissions', 'path', 'branches', 'projects', 'collection', 'pager', 'searchForm', 'canCreate', 'canUpdate') + [
            'primaryRecordAction' => ! $canCreate || $branches === [] ? null : ['label' => 'Add project', 'href' => '#project-new', 'editor' => true, 'icon' => 'plus'],
        ], 'projects', 'Projects', 'projects');
    }

    public function save(int $company, ?int $id = null)
    {
        try {
            [, $scope, , $branches] = $this->authorizeAction($company, 'projects', $id === null ? 'create' : 'update');
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->workWrite("organization/$company/projects", function () use ($scope, $branches, $id): void {
            (new WorkProjects(db_connect()))->save($scope, $branches, (int) auth()->id(), $this->request->getPost(), $id);
        }, 'Project saved.');
    }
}
