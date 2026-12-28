<?php

namespace App\Modules\Approvals\Controllers;

use App\Controllers\BaseController;
use App\Modules\Approvals\Models\ApprovalInboxModel;
use App\Modules\Approvals\Services\ApprovalInboxPresenter;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Platform\Services\TenantEntitlements;
use DateTimeZone;

final class MyRequestsController extends BaseController
{
    public function index()
    {
        $actor = (int) auth()->id();
        $db = db_connect();
        $employee = (new EmployeeModel($db))->activeForAccount($actor);
        if ($employee === null) {
            return $this->response->setHeader('Cache-Control', 'no-store')->setStatusCode(403)
                ->setBody('Employee request access is unavailable.');
        }

        helper('form');
        $model = new ApprovalInboxModel($db);
        $modules = (new TenantEntitlements($db))->availableModules((int) $employee['tenant_id']);
        $kinds = $model->availableKinds($modules);
        $presenter = new ApprovalInboxPresenter(new DateTimeZone($employee['timezone']), $kinds, 'my-requests');
        $filters = $presenter->filters($this->request->getGet());
        $page = $presenter->pageNumber($this->request->getGet('page'));
        $requests = $model->own($employee, $kinds, $actor, $filters, $page);
        return $this->response->setHeader('Cache-Control', 'private, no-store')->setBody(
            view('App\Modules\Approvals\Views\my_requests', $presenter->directory($requests['rows'], $filters, $page, $requests['counts']), ['saveData' => false]),
        );
    }
}
