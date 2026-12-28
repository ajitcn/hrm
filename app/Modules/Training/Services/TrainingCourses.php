<?php

namespace App\Modules\Training\Services;

use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Training\Models\TrainingCourseModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class TrainingCourses
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function save(array $scope, int $actor, ?int $id, int $revision, string $action, array $input): void
    {
        if ($input['reason'] === '' || mb_strlen($input['reason']) > 200) {
            throw new DomainException('Enter a reason of up to 200 characters.');
        }
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $scope, $actor, $id, $revision, $action, $input): void {
            // Use the same company lock as assignment creation so archive and enrollment cannot cross.
            (new OrganizationReadModel($this->db))->lock($scope);
            $model = new TrainingCourseModel($this->db);
            if ($action === 'create' && $id === null) {
                $code = strtoupper($input['code']);
                if (! preg_match('~\A[A-Z0-9][A-Z0-9._/-]{0,31}\z~', $code)) {
                    throw new DomainException('Enter a course code with up to 32 letters, digits, dots, slashes, underscores or hyphens.');
                }
                $changes = $this->details($input) + ['code' => $code];
                if ($model->byCode($scope, $code) !== null) {
                    throw new DomainException('That course code already exists in this organization.');
                }
                $courseId = (int) $model->insert($scope + $changes);
                $admin->record($actor, 'training_course.created', $courseId, $scope, null, $changes + ['reason' => $input['reason']]);
                return;
            }

            $course = $model->findInOrganization($scope, $id ?? 0);
            if ($revision !== (int) $course['revision']) {
                throw new DomainException('This course changed. Reload it before saving.');
            }
            $changes = match ($action) {
                'edit' => $this->details($input),
                'archive' => ['archived_at' => $course['archived_at'] ?? Administration::now()],
                'restore' => ['archived_at' => null],
                default => throw new DomainException('Choose a valid course action.'),
            };
            $model->revise($scope, $course, $changes);
            $admin->record($actor, 'training_course.' . $action, (int) $course['id'], $scope, array_intersect_key($course, $changes),
                $changes + ['reason' => $input['reason']]);
        });
    }

    private function details(array $input): array
    {
        $validity = filter_var($input['validity_months'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 120]]);
        if ($input['name'] === '' || mb_strlen($input['name']) > 120 || mb_strlen($input['description']) > 500 || $validity === false) {
            throw new DomainException('Enter a course name, a description up to 500 characters and certificate validity from 0 to 120 months.');
        }
        return ['name' => $input['name'], 'description' => $input['description'], 'validity_months' => $validity];
    }
}
