<?php

namespace App\Modules\Attendance\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Models\OvertimeRequestModel;
use App\Modules\Attendance\Services\OvertimePresenter;
use App\Modules\Attendance\Services\OvertimeRequests;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Controllers\OrganizationRecordController;
use DomainException;

final class OvertimeController extends OrganizationRecordController
{
    public function index(?int $company = null)
    {
        try {
            [$scope, $owner, $org, $permissions, $branches, $path] = $this->access($company);
        } catch (DomainException) {
            return $this->denied();
        }
        $presenter = new OvertimePresenter();
        $filters = $presenter->filters($this->request->getGet('q'), $this->request->getGet('status'));
        $page = min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
        [$records, $total] = (new OvertimeRequestModel())->directory($scope, $branches, $owner, $filters, $page);
        $data = $presenter->directory($path, $records, $total, $filters, $page) + compact('org', 'permissions', 'path') + [
            'requestKey' => bin2hex(random_bytes(16)),
            'primaryRecordAction' => $owner === null ? null : [
                'label' => 'Request overtime', 'href' => '#request-overtime', 'editor' => true, 'icon' => 'plus',
            ],
        ];
        return $this->show('overtime_directory', $owner === null ? 'Overtime' : 'My overtime', $data);
    }

    public function teamDetail(int $company, int $id)
    {
        return $this->detail($id, $company);
    }

    public function detail(int $id, ?int $company = null)
    {
        try {
            [$scope, $owner, $org, $permissions, $branches, $back] = $this->access($company);
            $record = (new OvertimeRequestModel())->record($scope, $id, $branches, $owner)
                ?? throw new DomainException('Overtime access denied.');
            $employee = (new EmployeeModel())->requireInOrganization($scope, (int) $record['employee_id']);
        } catch (DomainException) {
            return $this->denied();
        }
        $actions = $org === null ? [] : (new OvertimeRequests(db_connect()))->actions($org, $employee, $record, $permissions, (int) auth()->id());
        $path = "$back/$id";
        $presenter = new OvertimePresenter();
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), OvertimeRequests::STATUS);
        $page = min(100000, RecordQuery::positiveId($this->request->getGet('page')) ?? 1);
        $backUrl = site_url($back) . $presenter->returnQuery($filters['q'], $filters['status'], $page);
        $data = $presenter->detail($record, $actions) + compact('org', 'permissions', 'path', 'backUrl') + [
            'returnFilters' => $filters + ['page' => (string) $page],
        ];
        return $this->show('overtime_detail', 'Overtime · ' . display_date($record['work_date']), $data);
    }

    public function submit()
    {
        try {
            [$employee] = $this->access(null);
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->recordWrite('my-overtime', function () use ($employee): void {
            (new OvertimeRequests(db_connect()))->submit($employee, (int) auth()->id(), $this->request->getPost());
        }, 'Overtime submitted for review.');
    }

    public function decide(int $company, int $id)
    {
        try {
            [$scope, , $org, $permissions, $branches, $path] = $this->access($company);
            $record = (new OvertimeRequestModel())->record($scope, $id, $branches, null)
                ?? throw new DomainException('Overtime access denied.');
        } catch (DomainException) {
            return $this->denied();
        }
        $filters = RecordQuery::filters($this->request->getPost('q'), $this->request->getPost('status'), OvertimeRequests::STATUS);
        $page = min(100000, RecordQuery::positiveId($this->request->getPost('page')) ?? 1);
        $query = (new OvertimePresenter())->returnQuery($filters['q'], $filters['status'], $page);
        return $this->recordWrite("$path/$id" . $query, function () use ($org, $record, $permissions, $branches): void {
            (new OvertimeRequests(db_connect()))->change($org, $record, $branches, $permissions, (int) auth()->id(), $this->request->getPost());
        }, 'Overtime updated.');
    }

    private function access(?int $company): array
    {
        if ($company !== null) {
            [$org, $scope, $permissions, $branches] = $this->authorize($company, 'attendance');
            return [$scope, null, $org, $permissions, $branches, "organization/$company/attendance/overtime"];
        }
        $employee = (new EmployeeModel())->activeForAccount((int) auth()->id()) ?? throw new DomainException('Employee access denied.');
        return [$employee, (int) $employee['id'], null, [], null, 'my-overtime'];
    }

    private function show(string $view, string $title, array $data)
    {
        $feature = 'App\Modules\Attendance\Views\\' . $view;
        if ($data['org'] === null) {
            return $this->selfRecordPage('components/self_record_page', [
                'feature' => $feature, 'title' => $title, 'featureData' => $data, 'primaryRecordAction' => $data['primaryRecordAction'],
            ]);
        }
        return $this->page($data + ['section' => 'attendance', 'navigationKey' => 'overtime', 'pageTitle' => $title, 'featureView' => $feature]);
    }
}
