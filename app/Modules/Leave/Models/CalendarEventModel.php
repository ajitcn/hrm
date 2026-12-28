<?php

namespace App\Modules\Leave\Models;

use App\Models\OrganizationScopedModel;

final class CalendarEventModel extends OrganizationScopedModel
{
    protected $table = 'hr_leave_calendar_events';

    public function calendar(array $scope, string $start, string $end, ?array $branches): array
    {
        $query = $this->inOrganization($scope)->where(['event_date >=' => $start, 'event_date <=' => $end, 'archived_at' => null]);
        if ($branches !== null) {
            $query->groupStart()->where('branch_id', null)->orWhereIn('branch_id', $branches ?: [0])->groupEnd();
        }
        return $query->orderBy('event_date')->orderBy('branch_id')->orderBy('name')->get()->getResultArray();
    }

    public function findScoped(array $scope, int $id, ?array $branches = null): ?array
    {
        return $this->inBranches($this->inOrganization($scope), $branches)->where('id', $id)->get(1)->getRowArray();
    }

    public function createdWithKey(array $scope, int $actor, string $key): bool
    {
        return $this->inOrganization($scope)->where(['created_by' => $actor, 'request_key' => $key])->countAllResults() > 0;
    }

    public function addEvent(array $values): int
    {
        $this->db->table($this->table)->insert($values);
        return (int) $this->db->insertID();
    }

    public function revise(array $scope, int $id, int $revision, array $values): bool
    {
        $this->inOrganization($scope)->where(['id' => $id, 'revision' => $revision, 'archived_at' => null])->update(
            $values + ['revision' => $revision + 1],
        );
        return $this->db->affectedRows() === 1;
    }
}
