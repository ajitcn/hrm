<?php

namespace App\Modules\Work\Controllers;

use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Work\Models\WorkTaskModel;
use App\Modules\Work\Models\WorkTaskUpdateModel;
use App\Modules\Work\Services\WorkPresenter;
use App\Modules\Work\Services\WorkTasks;
use DateTimeImmutable;

final class MyTasksController extends WorkController
{
    public function index()
    {
        $employee = (new EmployeeModel())->activeForAccount((int) auth()->id());
        if ($employee === null) {
            return $this->denied();
        }
        $presenter = new WorkPresenter();
        $filters = $presenter->filters($this->request->getGet('q'), $this->request->getGet('status'));
        $page = min(100000, filter_var($this->request->getGet('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1);
        $now = new DateTimeImmutable();
        $queue = (new WorkTaskModel())->queue($employee, null, (int) $employee['id'], $filters, $page, $now);
        return $this->selfPage('my_tasks', $presenter->directory($queue, 'my-tasks', $filters, $page, false, $now));
    }

    public function detail(int $id)
    {
        $actor = (int) auth()->id();
        $employee = (new EmployeeModel())->activeForAccount($actor);
        $task = $employee === null ? null : (new WorkTaskModel())->findVisible($employee, $id, employeeId: (int) $employee['id']);
        if ($task === null) {
            return $this->denied();
        }
        $data = (new WorkPresenter())->detail(
            $task, (new WorkTaskUpdateModel())->history($employee, $id), 'my-tasks', false, $actor,
        );
        return $this->selfPage('my_task', $data);
    }

    public function update(int $id)
    {
        $actor = (int) auth()->id();
        $employee = (new EmployeeModel())->activeForAccount($actor);
        if ($employee === null || (new WorkTaskModel())->findVisible($employee, $id, employeeId: (int) $employee['id']) === null) {
            return $this->denied();
        }
        return $this->workWrite("my-tasks/$id", function () use ($employee, $actor, $id): void {
            (new WorkTasks(db_connect()))->progress($employee, $actor, $id, $this->request->getPost());
        }, 'Task progress recorded.');
    }

    private function selfPage(string $view, array $data)
    {
        helper('form');
        return $this->response->setHeader('Cache-Control', 'private, no-store')
            ->setBody(view('App\\Modules\\Work\\Views\\' . $view, $data, ['saveData' => false]));
    }
}
