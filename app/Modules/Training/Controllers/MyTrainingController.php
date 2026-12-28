<?php

namespace App\Modules\Training\Controllers;

use App\Controllers\BaseController;
use App\Libraries\RecordQuery;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Training\Models\TrainingAssignmentModel;
use App\Modules\Training\Services\TrainingPresenter;

final class MyTrainingController extends BaseController
{
    public function index()
    {
        $employee = (new EmployeeModel())->activeForAccount((int) auth()->id());
        if ($employee === null) {
            return $this->response->setStatusCode(403)->setHeader('Cache-Control', 'no-store')->setBody('Training access is unavailable.');
        }
        helper('form');
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), TrainingPresenter::STATUSES);
        $page = filter_var($this->request->getGet('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
        $data = (new TrainingPresenter())->assignments(
            (new TrainingAssignmentModel())->forEmployee($employee), 'my-training', $filters, $page, $employee, false, true,
        );
        return $this->response->setHeader('Cache-Control', 'private, no-store')
            ->setBody(view('App\Modules\Training\Views\my_training', $data, ['saveData' => false]));
    }
}
