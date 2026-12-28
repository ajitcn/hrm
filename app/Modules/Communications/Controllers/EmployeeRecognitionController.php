<?php

namespace App\Modules\Communications\Controllers;

use App\Modules\Communications\Services\EmployeeRecognition;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Controllers\OrganizationRecordController;
use DateTimeImmutable;

final class EmployeeRecognitionController extends OrganizationRecordController
{
    public function index()
    {
        $employee = $this->employee();
        if ($employee === null) {
            return $this->denied();
        }
        $data = (new EmployeeRecognition(db_connect()))->directory($employee, new DateTimeImmutable());
        return $this->selfRecordPage('components/self_record_page', [
            'title' => 'Team milestones & thanks', 'feature' => 'App\Modules\Communications\Views\recognition',
            'featureData' => $data, 'primaryRecordAction' => $data['peers'] === [] ? null : [
                'label' => 'Send thanks', 'href' => '#send-thanks', 'editor' => true, 'icon' => 'plus',
            ],
        ]);
    }

    public function preferences()
    {
        $employee = $this->employee();
        if ($employee === null) {
            return $this->denied();
        }
        return $this->recordWrite('my-recognition', function () use ($employee): void {
            (new EmployeeRecognition(db_connect()))->preferences($employee, (int) auth()->id(), $this->request->getPost());
        }, 'Milestone privacy saved.');
    }

    public function send()
    {
        $employee = $this->employee();
        if ($employee === null) {
            return $this->denied();
        }
        return $this->recordWrite('my-recognition', function () use ($employee): void {
            (new EmployeeRecognition(db_connect()))->send($employee, (int) auth()->id(), $this->number('recipient') ?? 0,
                $this->input('kind'), new DateTimeImmutable());
        }, 'Message sent.');
    }

    private function employee(): ?array
    {
        return db_connect()->tableExists('hr_employee_thanks') ? (new EmployeeModel())->activeForAccount((int) auth()->id()) : null;
    }
}
