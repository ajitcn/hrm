<?php

namespace App\Modules\Planner\Models;

use App\Models\OrganizationScopedModel;

final class ShiftRosterModel extends OrganizationScopedModel
{
    protected $table = 'hr_shift_roster';

    public function current(array $employee, string $date): ?array
    {
        return $this->inOrganization($employee)->where([
            'employee_id' => $employee['id'], 'branch_id' => $employee['branch_id'], 'work_date' => $date,
        ])->orderBy('revision', 'DESC')->get(1)->getRowArray();
    }

    public function forEmployees(array $scope, array $employees, array $branches, string $start, string $end): array
    {
        $rows = $this->inOrganization($scope)->whereIn('employee_id', $employees ?: [0])
            ->whereIn('branch_id', $branches ?: [0])->where(['work_date >=' => $start, 'work_date <=' => $end])
            ->orderBy('revision', 'DESC')->get()->getResultArray();
        $latest = [];
        foreach ($rows as $row) {
            $latest[$row['employee_id']][$row['branch_id']][$row['work_date']] ??= $row;
        }
        return $latest;
    }

    public function append(array $record): int
    {
        $this->db->table($this->table)->insert($record);
        return (int) $this->db->insertID();
    }
}
