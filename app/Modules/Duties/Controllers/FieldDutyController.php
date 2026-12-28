<?php

namespace App\Modules\Duties\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Duties\Models\FieldDutyEventModel;
use App\Modules\Duties\Models\FieldDutyModel;
use App\Modules\Duties\Services\FieldDuties;
use App\Modules\Duties\Services\FieldDutyPresenter;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Employees\Models\EmployeeWorkBranchModel;
use App\Modules\Organizations\Controllers\OrganizationRecordController;
use App\Modules\Work\Models\WorkTaskModel;
use DomainException;
use DateTimeImmutable;
use DateTimeZone;

final class FieldDutyController extends OrganizationRecordController
{
    public function index(?int $company = null)
    {
        try {
            [$scope, $allowed, $owner, $org, $permissions, $path] = $this->access($company);
        } catch (DomainException) {
            return $this->denied();
        }
        $presenter = new FieldDutyPresenter();
        $filters = $presenter->filters($this->request->getGet('q'), $this->request->getGet('status'));
        $page = min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
        $model = new FieldDutyModel();
        [$rows, $total] = $model->directory($scope, $allowed, $owner, $filters, $page);
        $team = $owner === null;
        $assignees = $team ? (new WorkTaskModel())->assignees($scope, $allowed, (int) auth()->id()) : [];
        $branchOptions = $allowed;
        if (! $team) {
            $today = (new DateTimeImmutable('now', new DateTimeZone($scope['timezone'])))->format('Y-m-d');
            $branchOptions = [(int) $scope['branch_id'], ...array_keys((new EmployeeWorkBranchModel())->usable($scope, $today))];
        }
        $branches = $model->branches($scope, $branchOptions);
        $data = $presenter->directory($path, $rows, $total, $filters, $page) + compact('path', 'assignees', 'branches', 'team', 'org', 'permissions') + [
            'kinds' => FieldDuties::KINDS, 'requestKey' => bin2hex(random_bytes(16)),
            'primaryRecordAction' => $team && $assignees === [] ? null : [
                'label' => $team ? 'Propose duty' : 'Request duty', 'href' => '#field-duty-new', 'editor' => true, 'icon' => 'plus',
            ],
        ];
        return $this->show('directory', $team ? 'Field duties' : 'My field duties', $data);
    }

    public function duty(int $company, int $id)
    {
        return $this->detail($id, $company);
    }

    public function detail(int $id, ?int $company = null)
    {
        try {
            [$scope, $allowed, $owner, $org, $permissions, $back] = $this->access($company);
            $record = (new FieldDutyModel())->record($scope, $id, $allowed, $owner)
                ?? throw new DomainException('Duty access denied.');
        } catch (DomainException) {
            return $this->denied();
        }
        $actions = (new FieldDuties(db_connect()))->actions($record, (int) auth()->id(), $owner === null);
        $branches = isset($actions['approve']) && $record['work_branch_id'] === null ? (new FieldDutyModel())->branches($scope, $allowed) : [];
        $path = "$back/$id";
        $data = (new FieldDutyPresenter())->detail($record, (new FieldDutyEventModel())->history($scope, $id))
            + compact('org', 'permissions', 'record', 'path', 'back', 'actions', 'branches') + [
                'primaryRecordAction' => $actions === [] ? null : [
                    'label' => count($actions) === 1 ? reset($actions) : 'Update duty',
                    'href' => '#field-duty-action', 'editor' => true, 'icon' => 'edit',
                ],
            ];
        return $this->show('detail', $record['title'], $data);
    }

    public function submit(?int $company = null)
    {
        try {
            [$scope, $allowed, $owner, , , $path] = $this->access($company);
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->recordWrite($path, function () use ($path, $scope, $allowed, $owner): string {
            $id = (new FieldDuties(db_connect()))->submit($scope, $allowed, (int) auth()->id(), $owner, $this->request->getPost());
            return "$path/$id";
        }, 'Duty submitted for approval.');
    }

    public function teamChange(int $company, int $id)
    {
        return $this->change($id, $company);
    }

    public function change(int $id, ?int $company = null)
    {
        try {
            [$scope, $allowed, $owner, , , $path] = $this->access($company);
            if ((new FieldDutyModel())->record($scope, $id, $allowed, $owner) === null) {
                return $this->denied();
            }
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->recordWrite("$path/$id", function () use ($scope, $allowed, $owner, $id): void {
            (new FieldDuties(db_connect()))->transition($scope, $allowed, (int) auth()->id(), $owner, $id, $this->request->getPost());
        }, 'Duty updated.');
    }

    private function access(?int $company): array
    {
        if ($company !== null) {
            [$org, $scope, $permissions, $allowed] = $this->authorize($company, 'duties');
            return [$scope, $allowed, null, $org, $permissions, "organization/$company/duties"];
        }
        $employee = (new EmployeeModel())->activeForAccount((int) auth()->id())
            ?? throw new DomainException('Employee access denied.');
        return [$employee, null, (int) $employee['id'], null, [], 'my-duties'];
    }

    private function show(string $view, string $title, array $data)
    {
        $feature = 'App\Modules\Duties\Views\\' . $view;
        if ($data['org'] === null) {
            return $this->selfRecordPage('components/self_record_page', [
                'feature' => $feature, 'title' => $title, 'featureData' => $data, 'primaryRecordAction' => $data['primaryRecordAction'],
            ]);
        }
        return $this->page($data + ['section' => 'duties', 'pageTitle' => $title, 'featureView' => $feature]);
    }
}
