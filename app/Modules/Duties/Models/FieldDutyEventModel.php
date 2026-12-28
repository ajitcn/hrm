<?php

namespace App\Modules\Duties\Models;

use App\Models\OrganizationScopedModel;

final class FieldDutyEventModel extends OrganizationScopedModel
{
    protected $table = 'hr_field_duty_events';

    public function append(array $record): void
    {
        $this->db->table($this->table)->insert($record);
    }

    public function history(array $scope, int $id): array
    {
        return $this->inOrganization($scope)->where('duty_id', $id)->orderBy('revision')->get()->getResultArray();
    }
}
