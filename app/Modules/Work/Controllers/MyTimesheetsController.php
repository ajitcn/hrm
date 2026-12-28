<?php

namespace App\Modules\Work\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Controllers\OrganizationRecordController;
use App\Modules\Work\Models\TimesheetModel;
use App\Modules\Work\Models\WorkProjectModel;
use App\Modules\Work\Services\TimesheetPresenter;
use App\Modules\Work\Services\Timesheets;
use DateTimeImmutable;
use DateTimeZone;

final class MyTimesheetsController extends OrganizationRecordController
{
    public function index()
    {
        $employee = $this->employee();
        if ($employee === null) {
            return $this->denied();
        }
        $actor = (int) auth()->id();
        $presenter = new TimesheetPresenter();
        [$page, $status] = $presenter->filters($this->request->getGet('page'), $this->request->getGet('status'));
        $requestId = RecordQuery::positiveId($this->request->getGet('request'));
        $page = $requestId === null ? $page : 1;
        $items = (new TimesheetModel())->directory($employee, null, (int) $employee['id'], $status, $page, $requestId);
        $projects = (new WorkProjectModel())->options(array_intersect_key($employee, array_flip(['tenant_id', 'company_id'])), [(int) $employee['branch_id']]);
        return $this->selfRecordPage('components/self_record_page', [
            'title' => 'My timesheets', 'feature' => 'App\Modules\Work\Views\timesheets',
            'primaryRecordAction' => ['label' => 'Log time', 'href' => '#timesheet-new', 'editor' => true, 'icon' => 'plus'],
            'featureData' => $presenter->directory('my-timesheets', $items, $page, $status, $actor, false, requestId: $requestId) + [
                'projects' => $projects, 'key' => bin2hex(random_bytes(16)),
                'today' => (new DateTimeImmutable('now', new DateTimeZone($employee['timezone'])))->format('Y-m-d'),
            ],
        ]);
    }

    public function submit()
    {
        $employee = $this->employee();
        if ($employee === null) {
            return $this->denied();
        }
        return $this->recordWrite('my-timesheets', function () use ($employee): void {
            (new Timesheets(db_connect()))->submit($employee, (int) auth()->id(), $this->request->getPost(), new DateTimeImmutable());
        }, 'Timesheet submitted.');
    }

    public function withdraw(int $id)
    {
        $employee = $this->employee();
        if ($employee === null) {
            return $this->denied();
        }
        return $this->recordWrite('my-timesheets', function () use ($employee, $id): void {
            (new Timesheets(db_connect()))->withdraw($employee, (int) auth()->id(), $id, $this->request->getPost('reason'));
        }, 'Timesheet withdrawn.');
    }

    private function employee(): ?array
    {
        return db_connect()->tableExists('hr_timesheets') ? (new EmployeeModel())->activeForAccount((int) auth()->id()) : null;
    }
}
