<?php

namespace App\Modules\Training\Controllers;

use App\Libraries\PrivatePdf;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Training\Models\TrainingAssignmentModel;
use DomainException;

final class TrainingEvidenceController extends TrainingController
{
    public function employee(int $companyId, int $employeeId, int $assignmentId)
    {
        try {
            $data = $this->trainingContext($companyId);
            $employee = (new EmployeeModel())->requireInOrganization($data['scope'], $employeeId, branches: $data['employeeBranches']);
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->download($employee, $assignmentId);
    }

    public function mine(int $assignmentId)
    {
        $employee = (new EmployeeModel())->activeForAccount((int) auth()->id());
        return $employee === null ? $this->denied() : $this->download($employee, $assignmentId);
    }

    private function download(array $employee, int $assignmentId)
    {
        $encrypted = (new TrainingAssignmentModel())->evidence($employee, $assignmentId);
        if ($encrypted === null) {
            return $this->response->setStatusCode(404)->setHeader('Cache-Control', 'no-store');
        }
        try {
            $contents = (new PrivatePdf())->contents($encrypted);
        } catch (DomainException) {
            return $this->response->setStatusCode(503)->setHeader('Cache-Control', 'no-store')
                ->setBody('The training evidence is temporarily unavailable.');
        }
        (new Administration(db_connect()))->record((int) auth()->id(), 'training.evidence_downloaded', $assignmentId,
            $employee, null, ['employee_id' => $employee['id']]);
        return $this->response->download("training-evidence-$assignmentId.pdf", $contents)
            ->noCache()->setContentType('application/pdf')->setHeader('X-Content-Type-Options', 'nosniff');
    }
}
