<?php

namespace App\Modules\Work\Services;

use App\Modules\Organizations\Services\Administration;
use App\Modules\Work\Models\WorkProjectModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class WorkProjects
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function save(array $scope, ?array $branches, int $actor, array $input, ?int $id = null): void
    {
        $branch = WorkInput::id($input['branch_id'] ?? null, 'Choose a project branch.');
        $name = WorkInput::text($input['name'] ?? null, 1, 120, 'Enter a project name up to 120 characters.');
        $model = new WorkProjectModel($this->db);
        $admin = new Administration($this->db);
        $admin->write(function () use ($scope, $branches, $actor, $input, $id, $branch, $name, $model, $admin): void {
            if (! in_array($branch, array_map('intval', array_column($model->branches($scope, $branches), 'id')), true)) {
                throw new DomainException('Choose an active branch you can manage.');
            }
            $auditScope = $scope + ['branch_id' => $branch];
            if ($id === null) {
                $duplicate = $model->visible($scope, [$branch])->where('hr_work_projects.name', $name)->get(1)->getRowArray();
                if ($duplicate !== null) {
                    throw new DomainException('A project with this name already exists in the branch.');
                }
                $newId = $model->addProject($auditScope + ['name' => $name]);
                $admin->record($actor, 'work_project.created', $newId, $auditScope, null, ['revision' => 1]);
                return;
            }

            $revision = WorkInput::id($input['revision'] ?? null, 'Reload the project before editing.');
            $state = $input['state'] ?? null;
            if (! in_array($state, ['active', 'archived'], true)) {
                throw new DomainException('Choose a project status.');
            }
            $previous = $model->forBranch($scope, $branch, $id, lock: true);
            if ($previous === null || (int) $previous['revision'] !== $revision) {
                throw new DomainException('This project was changed or is unavailable. Reload and try again.');
            }
            $reason = WorkInput::text($input['reason'] ?? null, 3, 500, 'Enter a reason between 3 and 500 characters.');
            $archivedAt = $state === 'active' ? null : ($previous['archived_at'] ?? Administration::now());
            if (! $model->revise($scope, $id, $branch, $revision, [
                'name' => $name, 'archived_at' => $archivedAt, 'revision' => $revision + 1,
            ])) {
                throw new DomainException('Reload the project before editing.');
            }
            $admin->record($actor, 'work_project.updated', $id, $auditScope,
                ['revision' => $revision, 'archived' => $previous['archived_at'] !== null],
                ['revision' => $revision + 1, 'archived' => $archivedAt !== null, 'reason' => $reason],
            );
        });
    }
}
