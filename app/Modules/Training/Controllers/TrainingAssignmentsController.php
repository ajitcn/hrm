<?php

namespace App\Modules\Training\Controllers;

use App\Libraries\RecordQuery;
use App\Libraries\PrivatePdf;
use App\Modules\Employees\Models\EmployeeModel;
use App\Modules\Organizations\Models\AccessAuditModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Training\Models\TrainingAssignmentModel;
use App\Modules\Training\Models\TrainingCourseModel;
use App\Modules\Training\Services\TrainingAssignments;
use App\Modules\Training\Services\TrainingPresenter;
use DomainException;

final class TrainingAssignmentsController extends TrainingController
{
    public function index(int $companyId, ?int $employeeId = null)
    {
        try {
            $data = $this->trainingContext($companyId);
            $data['employee'] = $employeeId === null ? null : (new EmployeeModel())->requireInOrganization($data['scope'], $employeeId, branches: $data['employeeBranches']);
        } catch (DomainException) {
            return $this->denied();
        }

        $actor = (int) auth()->id();
        $trainingPath = "organization/$companyId/training";
        $path = $this->path($companyId, $employeeId);
        $employee = $data['employee'];
        $canManage = $employee !== null && (int) $employee['user_id'] !== $actor;
        $courses = (new TrainingCourseModel())->courses($data['scope'], true);
        $model = new TrainingAssignmentModel();
        $employeeOptions = [];
        if ($employee === null && $courses !== []) {
            foreach ($model->eligibleEmployees($data['scope'], $actor, $data['employeeBranches']) as $candidate) {
                $number = $candidate['employee_number'] ?? '';
                $employeeOptions[(int) $candidate['id']] = $candidate['name'] . ($number === '' ? '' : ' · ' . $number) . ' · ' . $candidate['branch_name'];
            }
        }
        $branch = $employee === null ? null
            : (new OrganizationReadModel())->activeBranch($data['scope'], (int) $employee['branch_id']);
        $canAssign = $courses !== [] && ($employee === null ? $employeeOptions !== []
            : $canManage && (bool) $employee['active'] && $branch !== null);
        $records = $employee === null ? $model->forOrganization($data['scope'], $data['employeeBranches']) : $model->forEmployee($employee);
        $reasons = $employee === null ? [] : (new AccessAuditModel())->reasonsForSubjects($data['scope'], array_column($records, 'id'),
            ['training.assigned', 'training.update', 'training.complete'], $data['employeeBranches']);
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), TrainingPresenter::STATUSES);
        if ($employee === null) {
            $filters += [
                'branch' => (string) (RecordQuery::positiveId($this->request->getGet('branch')) ?? ''),
                'course' => (string) (RecordQuery::positiveId($this->request->getGet('course')) ?? ''),
            ];
        }
        $page = filter_var($this->request->getGet('page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
        $presented = (new TrainingPresenter())->assignments($records, $path, $filters, $page, $employee, $canManage, actorId: $actor, reasons: $reasons);
        if ($employee !== null) {
            $data += $this->sectionSummary($data, 'training', $presented['trainingSummary'], display: [
                'links' => [
                    ['label' => 'Training assignments', 'href' => site_url($trainingPath), 'icon' => 'list'],
                    ['label' => 'Course catalog', 'href' => site_url("$trainingPath/courses"), 'icon' => 'file'],
                ],
            ]);
        }
        return $this->trainingPage($data + $presented + compact('path', 'trainingPath', 'courses', 'employeeOptions', 'canAssign') + [
            'assignmentKey' => $canAssign ? bin2hex(random_bytes(16)) : '',
            'primaryRecordAction' => $canAssign ? ['label' => 'Assign training', 'href' => '#training-assign', 'icon' => 'plus', 'editor' => true] : null,
        ], 'assignments', $employee === null ? 'Training & qualifications' : 'Training history', 'training');
    }

    public function assign(int $companyId, ?int $employeeId = null)
    {
        try {
            $data = $this->trainingContext($companyId);
        } catch (DomainException) {
            return $this->denied();
        }
        $path = $this->path($companyId, $employeeId);
        if ($employeeId === null) {
            $path = TrainingPresenter::assignmentReturnPath($path, $this->request->getPost() ?? []);
        }
        return $this->trainingChange($path, function () use ($data, $employeeId): void {
            (new TrainingAssignments(db_connect()))->assign(
                $data['scope'], $employeeId ?? $this->number('employee_id') ?? 0, $this->number('course_id') ?? 0,
                (int) auth()->id(), $this->input('due_on'), $this->input('request_key'), $this->input('reason'), $data['employeeBranches'],
            );
        }, 'Training assigned.');
    }

    public function change(int $companyId, int $employeeId, int $assignmentId)
    {
        try {
            $data = $this->trainingContext($companyId);
            (new EmployeeModel())->requireInOrganization($data['scope'], $employeeId, branches: $data['employeeBranches']);
        } catch (DomainException) {
            return $this->denied();
        }
        $action = $this->input('action');
        $path = $this->path($companyId, $employeeId);
        if ($this->input('return_to') === 'assignments' && in_array($action, ['update', 'complete'], true)) {
            $path = TrainingPresenter::assignmentReturnPath($this->path($companyId, null), $this->request->getPost() ?? []);
        }
        return $this->trainingChange($path, function () use ($data, $employeeId, $assignmentId, $action): void {
            $input = [];
            foreach (['status', 'due_on', 'completed_on', 'certificate_expires_on', 'evidence_note', 'reason'] as $field) {
                $input[$field] = $this->input($field);
            }
            (new TrainingAssignments(db_connect()))->change(
                $data['scope'], $employeeId, $assignmentId, (int) auth()->id(), $this->number('revision') ?? 0, $action,
                $input, $action === 'complete' ? $this->evidenceUpload() : null, $data['employeeBranches'],
            );
        }, 'Training record updated.');
    }

    private function evidenceUpload(): ?string
    {
        $upload = $this->request->getFile('evidence');
        if ($upload === null || $upload->getError() === UPLOAD_ERR_NO_FILE) {
            return null;
        }
        if (! $upload->isValid() || $upload->getSize() > PrivatePdf::MAX_BYTES) {
            throw new DomainException('Choose a PDF up to 2 MB for training evidence.');
        }
        $contents = file_get_contents($upload->getTempName(), length: PrivatePdf::MAX_BYTES + 1);
        if ($contents === false) {
            throw new DomainException('The uploaded evidence could not be read.');
        }
        return $contents;
    }

    private function path(int $companyId, ?int $employeeId): string
    {
        return $employeeId === null ? "organization/$companyId/training" : "organization/$companyId/employees/$employeeId/training";
    }
}
