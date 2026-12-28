<?php

namespace App\Modules\Cases\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Cases\Models\ConfidentialCaseModel;
use App\Modules\Cases\Services\CasePresenter;
use App\Modules\Cases\Services\CaseRecords;
use App\Modules\Cases\Services\CaseUnavailable;
use App\Modules\Cases\Services\CaseWorkflow;
use DomainException;

final class MyCasesController extends CaseController
{
    public function index()
    {
        try {
            $employee = $this->employeeContext();
        } catch (CaseUnavailable) {
            return $this->denied();
        }
        helper('form');
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), array_values(CaseWorkflow::STATUSES));
        $cases = (new ConfidentialCaseModel())->inbox($employee, 'employee', (int) $employee['id']);
        $data = (new CasePresenter())->inbox($cases, 'my-cases', 'employee', $filters) + [
            'submissionKey' => bin2hex(random_bytes(16)), 'categories' => CaseWorkflow::CATEGORIES,
        ];
        return $this->response->setHeader('Cache-Control', 'private, no-store')
            ->setBody(view('App\Modules\Cases\Views\my_cases', $data, ['saveData' => false]));
    }

    public function submit()
    {
        return $this->caseWrite('my-cases', function (): string {
            $id = (new CaseWorkflow(db_connect()))->submit(
                (int) auth()->id(), $this->input('request_key'), $this->input('category'), $this->input('subject'), $this->input('description'),
            );
            return "my-cases/$id";
        }, 'Case submitted.');
    }

    public function detail(int $id)
    {
        try {
            $data = (new CaseRecords(db_connect()))->detail($this->employeeContext(), $id, (int) auth()->id(), 'employee');
        } catch (CaseUnavailable) {
            return $this->missing();
        } catch (DomainException) {
            return $this->temporarilyUnavailable();
        }
        helper('form');
        $path = "my-cases/$id";
        $data = (new CasePresenter())->detail($data, 'employee', $path) + ['path' => $path];
        return $this->response->setHeader('Cache-Control', 'private, no-store')
            ->setBody(view('App\Modules\Cases\Views\my_case_detail', $data, ['saveData' => false]));
    }

    public function respond(int $id)
    {
        return $this->caseWrite("my-cases/$id", function () use ($id): void {
            (new CaseWorkflow(db_connect()))->transition($this->employeeContext(), $id, (int) auth()->id(), 'employee',
                $this->number('revision') ?? 0, 'respond', $this->input('note'));
        }, 'Information added to the case.');
    }
}
