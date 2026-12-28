<?php

namespace App\Modules\Cases\Controllers;

use App\Modules\Cases\Services\CasePresenter;
use App\Modules\Cases\Services\CaseRecords;
use App\Modules\Cases\Services\CaseUnavailable;
use App\Modules\Cases\Services\CaseWorkflow;
use DomainException;

final class CaseRoutingController extends CaseController
{
    public function index(int $companyId, int $id)
    {
        try {
            $workspace = $this->staffContext($companyId, 'case_intake');
        } catch (DomainException) {
            return $this->denied();
        }
        try {
            $data = (new CaseRecords(db_connect()))->routing($workspace['scope'], $id, (int) auth()->id());
        } catch (CaseUnavailable) {
            return $this->missing();
        }
        $path = "organization/$companyId/cases/$id/routing";
        $inbox = site_url("organization/$companyId/cases") . '?view=routing';
        return $this->staffPage($workspace + (new CasePresenter())->routing($data) + compact('path', 'inbox'), "Route case #$id", 'routing');
    }

    public function save(int $companyId, int $id)
    {
        try {
            $workspace = $this->staffContext($companyId, 'case_intake');
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->caseWrite("organization/$companyId/cases/$id/routing", function () use ($workspace, $id): void {
            (new CaseWorkflow(db_connect()))->route($workspace['scope'], $id, (int) auth()->id(), $this->number('revision') ?? 0,
                $this->number('reviewer_id') ?? 0, $this->input('note'));
        }, 'Reviewer assigned.');
    }
}
