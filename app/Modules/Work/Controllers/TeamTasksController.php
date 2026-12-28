<?php

namespace App\Modules\Work\Controllers;

use App\Modules\Access\Services\ModuleActionAccess;
use App\Modules\Work\Models\WorkProjectModel;
use App\Modules\Work\Models\WorkTaskModel;
use App\Modules\Work\Models\WorkTaskUpdateModel;
use App\Modules\Work\Services\WorkPresenter;
use App\Modules\Work\Services\WorkTasks;
use DateTimeImmutable;
use DomainException;

final class TeamTasksController extends WorkController
{
    public function index(int $company)
    {
        try {
            [$org, $scope, $permissions, $branches] = $this->authorizeAction($company, 'tasks', 'view');
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$company/tasks";
        $tasks = new WorkTaskModel();
        $actor = (int) auth()->id();
        $assignees = ModuleActionAccess::allows($permissions, 'tasks', 'create') ? $tasks->assignees($scope, $branches, $actor) : [];
        $projects = $assignees === [] ? [] : (new WorkProjectModel())->options($scope, $branches);
        $presenter = new WorkPresenter();
        $filters = $presenter->filters($this->request->getGet('q'), $this->request->getGet('status'));
        $page = min(100000, filter_var($this->request->getGet('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1);
        $now = new DateTimeImmutable();
        $queue = $tasks->queue($scope, $branches, null, $filters, $page, $now);
        $data = $presenter->directory($queue, $path, $filters, $page, true, $now);
        return $this->workPage($data + compact('org', 'permissions', 'path', 'assignees', 'projects') + [
            'requestKey' => bin2hex(random_bytes(16)),
            'primaryRecordAction' => $assignees === [] ? null : [
                'label' => 'Assign task', 'href' => '#assign-task', 'editor' => true, 'icon' => 'plus',
            ],
        ], 'team_tasks', 'Team tasks', 'tasks');
    }

    public function detail(int $company, int $id)
    {
        try {
            [$org, $scope, $permissions, $branches] = $this->authorizeAction($company, 'tasks', 'view');
            $task = (new WorkTaskModel())->findVisible($scope, $id, $branches);
            if ($task === null) {
                return $this->denied();
            }
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$company/tasks";
        $data = (new WorkPresenter())->detail(
            $task, (new WorkTaskUpdateModel())->history($scope, $id), $path, true, (int) auth()->id(),
            (new WorkProjectModel())->options($scope, [(int) $task['branch_id']]),
        );
        $data['canReview'] = $data['canReview'] && ModuleActionAccess::allows($permissions, 'tasks', 'review');
        $data['canEdit'] = $data['canEdit'] && ModuleActionAccess::allows($permissions, 'tasks', 'update');
        $data['canCancel'] = $data['canCancel'] && ModuleActionAccess::allows($permissions, 'tasks', 'cancel');
        $primary = $data['canReview'] ? ['label' => 'Review task', 'href' => '#review-task', 'editor' => true, 'icon' => 'audit']
            : ($data['canEdit'] ? ['label' => 'Edit task', 'href' => '#edit-task', 'editor' => true, 'icon' => 'edit'] : null);
        $links = [['label' => 'Team tasks', 'href' => $data['backPath'], 'icon' => 'list', 'quiet' => true]];
        if ($data['canCancel']) {
            $links[] = ['label' => 'Cancel task', 'href' => '#cancel-task', 'editor' => true, 'icon' => 'exit'];
        }
        $primary ??= array_shift($links);
        return $this->workPage($data + compact('org', 'permissions') + [
            'primaryRecordAction' => $primary, 'secondaryRecordActions' => $links,
        ], 'task_detail', $task['title'], 'tasks');
    }

    public function assign(int $company)
    {
        try {
            [, $scope, , $branches] = $this->authorizeAction($company, 'tasks', 'create');
        } catch (DomainException) {
            return $this->denied();
        }
        $path = "organization/$company/tasks";
        return $this->workWrite($path, function () use ($path, $scope, $branches): string {
            $id = (new WorkTasks(db_connect()))->assign($scope, $branches, (int) auth()->id(), $this->request->getPost());
            return "$path/$id";
        }, 'Task assigned.');
    }

    public function edit(int $company, int $id)
    {
        return $this->mutate($company, $id, false);
    }

    public function decide(int $company, int $id)
    {
        return $this->mutate($company, $id, true);
    }

    private function mutate(int $company, int $id, bool $decision)
    {
        try {
            $action = $decision ? match ($this->input('decision')) {
                'review', 'return' => 'review', 'cancel' => 'cancel',
                default => throw new DomainException('Choose a valid task decision.'),
            } : 'update';
            [, $scope, , $branches] = $this->authorizeAction($company, 'tasks', $action);
            if ((new WorkTaskModel())->findVisible($scope, $id, $branches) === null) {
                return $this->denied();
            }
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->workWrite("organization/$company/tasks/$id", function () use ($scope, $branches, $id, $decision): void {
            $tasks = new WorkTasks(db_connect());
            $actor = (int) auth()->id();
            if ($decision) {
                $tasks->decide($scope, $branches, $actor, $id, $this->request->getPost());
            } else {
                $tasks->edit($scope, $branches, $actor, $id, $this->request->getPost());
            }
        }, $decision ? 'Task decision recorded.' : 'Task updated.');
    }
}
