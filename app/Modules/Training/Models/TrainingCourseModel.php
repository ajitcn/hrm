<?php

namespace App\Modules\Training\Models;

use App\Models\OrganizationScopedModel;
use DomainException;

final class TrainingCourseModel extends OrganizationScopedModel
{
    protected $table = 'hr_training_courses';
    protected $allowedFields = ['tenant_id', 'company_id', 'code', 'name', 'description', 'validity_months', 'revision', 'archived_at'];

    public function courses(array $scope, bool $activeOnly = false): array
    {
        $query = $this->inOrganization($scope)->orderBy('name')->orderBy('id');
        return ($activeOnly ? $query->where('archived_at', null) : $query)->get()->getResultArray();
    }

    public function findInOrganization(array $scope, int $id): array
    {
        return $this->inOrganization($scope)->where('id', $id)->get()->getRowArray()
            ?? throw new DomainException('Select a course in this organization.');
    }

    public function byCode(array $scope, string $code): ?array
    {
        return $this->inOrganization($scope)->where('code', $code)->get()->getRowArray();
    }

    public function revise(array $scope, array $course, array $changes): void
    {
        $this->inOrganization($scope)->where(['id' => $course['id'], 'revision' => $course['revision']])
            ->update($changes + ['revision' => (int) $course['revision'] + 1]);
        if ($this->db->affectedRows() !== 1) {
            throw new DomainException('This course changed. Reload it before saving.');
        }
    }
}
