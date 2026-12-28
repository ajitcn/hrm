<?php

namespace App\Modules\Training\Controllers;

use App\Modules\Access\Services\ModuleActionAccess;
use App\Libraries\RecordQuery;
use App\Modules\Training\Models\TrainingCourseModel;
use App\Modules\Training\Services\TrainingCourses;
use App\Modules\Training\Services\TrainingPresenter;
use DomainException;

final class TrainingCoursesController extends TrainingController
{
    public function index(int $companyId)
    {
        try {
            $data = $this->courseContext($companyId, 'view');
        } catch (DomainException) {
            return $this->denied();
        }
        $trainingPath = "organization/$companyId/training";
        $path = "$trainingPath/courses";
        $filters = RecordQuery::filters($this->request->getGet('q'), $this->request->getGet('status'), TrainingPresenter::COURSE_STATUSES);
        $permissions = $data['permissions'];
        $canManageAssignments = array_diff(['employees', 'training'], $permissions) === [];
        $canManageCatalog = ($data['employeeBranches'] ?? null) === null;
        $canCreate = $canManageCatalog && ModuleActionAccess::allows($permissions, 'training_courses', 'create', $canManageAssignments);
        $canUpdate = $canManageCatalog && ModuleActionAccess::allows($permissions, 'training_courses', 'update', $canManageAssignments);
        $canArchive = $canManageCatalog && ModuleActionAccess::allows($permissions, 'training_courses', 'archive', $canManageAssignments);
        $presented = (new TrainingPresenter())->catalog((new TrainingCourseModel())->courses($data['scope']), $path, $filters, $canUpdate, $canArchive);
        return $this->trainingPage($data + $presented + compact('path', 'trainingPath') + [
            'primaryRecordAction' => $canCreate ? ['label' => 'Add course', 'href' => '#training-new-course', 'icon' => 'plus', 'editor' => true] : null,
        ] + compact('canCreate', 'canUpdate', 'canArchive', 'canManageAssignments'), 'courses', 'Training courses', $canManageAssignments ? 'training' : 'training-courses');
    }

    public function save(int $companyId)
    {
        try {
            $action = match ($this->input('action')) {
                'create' => 'create', 'edit' => 'update', 'archive', 'restore' => 'archive',
                default => throw new DomainException('Choose a valid course action.'),
            };
            $data = $this->courseContext($companyId, $action);
        } catch (DomainException) {
            return $this->denied();
        }
        return $this->trainingChange("organization/$companyId/training/courses", function () use ($data): void {
            $input = [];
            foreach (['code', 'name', 'description', 'validity_months', 'reason'] as $field) {
                $input[$field] = $this->input($field);
            }
            (new TrainingCourses(db_connect()))->save(
                $data['scope'], (int) auth()->id(), $this->number('course_id'), $this->number('revision') ?? 0, $this->input('action'), $input,
            );
        }, 'Course updated.');
    }

    private function courseContext(int $companyId, string $action): array
    {
        try {
            [$org, $scope, $permissions] = $this->authorizeAction($companyId, 'training_courses', $action, false);
            return compact('org', 'scope', 'permissions');
        } catch (DomainException) {
            $data = $this->trainingContext($companyId);
            if ($action !== 'view' && $data['employeeBranches'] !== null) {
                throw new DomainException('Company-wide access is required to change the course catalog.');
            }
            return $data;
        }
    }
}
