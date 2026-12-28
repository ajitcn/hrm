<?php

namespace App\Modules\Work\Services;

use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Work\Models\WorkProjectModel;
use App\Modules\Work\Models\WorkTaskModel;
use App\Modules\Work\Models\WorkTaskUpdateModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class WorkTasks
{
    private WorkTaskModel $tasks;
    private Administration $admin;

    public function __construct(private BaseConnection $db)
    {
        $this->tasks = new WorkTaskModel($db);
        $this->admin = new Administration($db);
    }

    public function assign(array $scope, ?array $branches, int $actor, array $input): int
    {
        $id = WorkInput::id($input['employee_id'] ?? null, 'Choose an active employee.');
        $key = $input['request_key'] ?? null;
        if (! is_string($key) || preg_match('/\A[a-f0-9]{32}\z/', $key) !== 1) {
            throw new DomainException('Reload the task form before submitting.');
        }
        $fields = $this->fields($input);
        $this->checkAssignee((new EmployeeModel($this->db))->requireInOrganization($scope, $id, true), $branches, $actor);

        return $this->admin->write(function () use ($scope, $branches, $actor, $id, $key, $fields): int {
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, $id);
            $employee = $employees->requireInOrganization($scope, $id, true);
            $active = $employees->activeForAccount((int) $employee['user_id']);
            $branch = (int) $employee['branch_id'];
            $this->checkAssignee($employee, $branches, $actor);
            if ($active === null || (int) $active['id'] !== $id) {
                throw new DomainException('Choose an active employee you can assign work to.');
            }
            $existing = $this->tasks->byRequest($scope, $actor, $key);
            if ($existing !== null) {
                if ((int) $existing['employee_id'] !== $id || (int) $existing['branch_id'] !== $branch) {
                    throw new DomainException('Reload the task form before assigning another employee.');
                }
                return (int) $existing['id'];
            }
            $this->validateProject($scope, $branch, $fields['project_id']);
            $task = $scope + $fields + [
                'branch_id' => $branch, 'employee_id' => $id, 'timezone' => $active['timezone'],
                'status' => 'assigned', 'revision' => 1, 'assigned_by' => $actor, 'request_key' => $key,
            ];
            $task['id'] = $this->tasks->addTask($task);
            $this->append($scope, $task, $actor, 'assigned', '');
            $this->audit($scope, $task, $actor, 'assigned', null);
            return (int) $task['id'];
        });
    }

    public function edit(array $scope, ?array $branches, int $actor, int $id, array $input): void
    {
        $this->admin->write(function () use ($scope, $branches, $actor, $id, $input): void {
            $task = $this->lockTeamTask($scope, $branches, $actor, $id);
            if (! in_array($task['status'], WorkTaskModel::OPEN, true)) {
                throw new DomainException('Only open tasks can be edited.');
            }
            $values = $this->fields($input);
            if ($values['project_id'] !== ($task['project_id'] === null ? null : (int) $task['project_id'])) {
                $this->validateProject($scope, (int) $task['branch_id'], $values['project_id']);
            }
            $this->change($scope, $task, $actor, 'edited', $values, $input);
        });
    }

    public function decide(array $scope, ?array $branches, int $actor, int $id, array $input): void
    {
        $this->admin->write(function () use ($scope, $branches, $actor, $id, $input): void {
            $task = $this->lockTeamTask($scope, $branches, $actor, $id);
            $decision = $input['decision'] ?? null;
            $next = match (true) {
                $task['status'] === 'completed' && $decision === 'review' => 'reviewed',
                $task['status'] === 'completed' && $decision === 'return' => 'in_progress',
                in_array($task['status'], WorkTaskModel::OPEN, true) && $decision === 'cancel' => 'cancelled',
                default => throw new DomainException('That action is unavailable for the current task status.'),
            };
            $this->change($scope, $task, $actor, $decision, ['status' => $next], $input);
        });
    }

    public function progress(array $employee, int $actor, int $id, array $input): void
    {
        $scope = ['tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id']];
        $this->admin->write(function () use ($scope, $employee, $actor, $id, $input): void {
            $employees = new EmployeeModel($this->db);
            $employees->lockForChange($scope, (int) $employee['id']);
            $current = $employees->activeForAccount($actor);
            if ($current === null || (int) $current['id'] !== (int) $employee['id']) {
                throw new DomainException('An active employee profile is required.');
            }
            $task = $this->tasks->findVisible($scope, $id, employeeId: (int) $current['id']);
            $status = $input['status'] ?? null;
            if ($task === null || ! in_array($task['status'], WorkTaskModel::OPEN, true)
                || ! in_array($status, ['in_progress', 'blocked', 'completed'], true)) {
                throw new DomainException('Choose an available task and progress status.');
            }
            $this->change($scope, $task, $actor, 'progress', ['status' => $status], $input);
        });
    }

    private function lockTeamTask(array $scope, ?array $branches, int $actor, int $id): array
    {
        $task = $this->tasks->findVisible($scope, $id, $branches)
            ?? throw new DomainException('The task is outside your work scope.');
        // Task changes and Tap Out serialize on the same employee row, including transfers and exits.
        (new EmployeeModel($this->db))->lockForChange($scope, (int) $task['employee_id']);
        $task = $this->tasks->findVisible($scope, $id, $branches, lock: true);
        if ($task === null || (int) $task['employee_user_id'] === $actor) {
            throw new DomainException('A different authorized manager must manage this task.');
        }
        return $task;
    }

    private function checkAssignee(array $employee, ?array $branches, int $actor): void
    {
        if ((int) $employee['user_id'] === $actor || ($branches !== null && ! in_array((int) $employee['branch_id'], $branches, true))) {
            throw new DomainException('Choose an active employee you can assign work to.');
        }
    }

    private function fields(array $input): array
    {
        $title = WorkInput::text($input['title'] ?? null, 1, 120, 'Enter a task title up to 120 characters.');
        $instructions = WorkInput::text($input['instructions'] ?? '', 0, 2000, 'Use up to 2,000 characters for instructions.');
        $due = $input['due_on'] ?? null;
        if (! is_string($due) || ! AttendanceDates::validDate($due) || $due < '1000-01-01') {
            throw new DomainException('Enter a valid due date.');
        }
        $project = $input['project_id'] ?? '';
        return [
            'title' => $title, 'instructions' => $instructions, 'due_on' => $due,
            'project_id' => $project === '' ? null : WorkInput::id($project, 'Choose an available project.'),
        ];
    }

    private function validateProject(array $scope, int $branch, ?int $project): void
    {
        if ($project !== null) {
            $row = (new WorkProjectModel($this->db))->forBranch($scope, $branch, $project, lock: true);
            if ($row === null || $row['archived_at'] !== null) {
                throw new DomainException('Choose an active project in the assignment branch.');
            }
        }
    }

    private function change(array $scope, array $task, int $actor, string $kind, array $values, array $input): void
    {
        $revision = WorkInput::id($input['revision'] ?? null, 'Reload the task before saving.');
        $note = WorkInput::text($input['note'] ?? null, 3, 2000, 'Enter an outcome or reason between 3 and 2,000 characters.');
        if ($revision !== (int) $task['revision'] || ! $this->tasks->revise($scope, $task, $values + ['revision' => $revision + 1])) {
            throw new DomainException('The task changed while you were editing. Reload and try again.');
        }
        $updated = $values + ['revision' => $revision + 1] + $task;
        $this->append($scope, $updated, $actor, $kind, $note);
        $this->audit($scope, $updated, $actor, $kind, $task);
    }

    private function append(array $scope, array $task, int $actor, string $kind, string $note): void
    {
        (new WorkTaskUpdateModel($this->db))->append($scope + [
            'task_id' => $task['id'], 'revision' => $task['revision'], 'actor_id' => $actor, 'kind' => $kind,
            'title' => $task['title'], 'status' => $task['status'], 'note' => $note, 'recorded_at' => Administration::now(),
        ]);
    }

    private function audit(array $scope, array $task, int $actor, string $kind, ?array $before): void
    {
        // Free-text work and review notes are visible in scoped task history, not in general access logs.
        $keys = array_flip(['employee_id', 'project_id', 'due_on', 'status', 'revision']);
        $this->admin->record($actor, 'work_task.' . $kind, (int) $task['id'], $scope + ['branch_id' => $task['branch_id']],
            $before === null ? null : array_intersect_key($before, $keys), array_intersect_key($task, $keys));
    }
}
