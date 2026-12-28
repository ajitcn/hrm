<?php

namespace App\Modules\Work\Controllers;

use App\Modules\Access\Services\ModuleActionAccess;
use App\Libraries\RecordQuery;
use App\Modules\Organizations\Controllers\OrganizationRecordController;
use App\Modules\Work\Models\TimesheetModel;
use App\Modules\Work\Services\TimesheetPresenter;
use App\Modules\Work\Services\Timesheets;
use DomainException;

final class TeamTimesheetsController extends OrganizationRecordController
{
    public function index(int $company)
    {
        try {
            [$org, $scope, $permissions, $branches] = $this->access($company, 'view');
        } catch (DomainException) {
            return $this->denied();
        }
        $actor = (int) auth()->id();
        $presenter = new TimesheetPresenter();
        [$page, $status] = $presenter->filters($this->request->getGet('page'), $this->request->getGet('status'));
        $requestId = RecordQuery::positiveId($this->request->getGet('request'));
        $page = $requestId === null ? $page : 1;
        $rows = (new TimesheetModel())->directory($scope, $branches, null, $status, $page, $requestId);
        $canReview = ModuleActionAccess::allows($permissions, 'timesheets', 'review');
        return $this->page(compact('org', 'permissions') + $presenter->directory("organization/$company/timesheets", $rows, $page, $status, $actor, true, $canReview, $requestId)
            + ['section' => 'timesheets', 'pageTitle' => 'Team timesheets', 'featureView' => 'App\Modules\Work\Views\timesheets']);
    }

    public function review(int $company, int $id)
    {
        try {
            [, $scope, , $branches] = $this->access($company, 'review');
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->recordWrite("organization/$company/timesheets", function () use ($scope, $branches, $id): void {
            (new Timesheets(db_connect()))->review($scope, $branches, (int) auth()->id(), $id,
                $this->input('decision'), $this->request->getPost('reason'));
        }, 'Timesheet decision recorded.');
    }

    private function access(int $company, string $action): array
    {
        if (! db_connect()->tableExists('hr_timesheets')) {
            throw new DomainException('Apply the timesheet migration.');
        }
        return $this->authorizeAction($company, 'timesheets', $action);
    }
}
