<?php

namespace App\Modules\Leave\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class FloatingHolidayModel extends OrganizationScopedModel
{
    protected $table = 'hr_floating_holidays';

    public function options(array $scope, int $year, ?int $branch): BaseBuilder
    {
        return $this->optionsInYears($scope, $year, $year, $branch);
    }

    public function optionsInYears(array $scope, ?int $fromYear, ?int $toYear, ?int $branch = null, ?array $branches = null): BaseBuilder
    {
        $query = $this->inOrganization($scope)->where('active_slot', 1);
        if ($fromYear !== null) {
            $query->where('work_date >=', "$fromYear-01-01");
        }
        if ($toYear !== null) {
            $query->where('work_date <=', "$toYear-12-31");
        }
        if ($branch !== null) {
            $query->whereIn('branch_key', [0, $branch]);
        }
        return $this->inBranches($query, $branches === null ? null : [0, ...$branches], 'branch_key')->orderBy('work_date')->orderBy('branch_key');
    }

    public function option(array $scope, int $id): ?array
    {
        return $this->inOrganization($scope)->where(['id' => $id, 'active_slot' => 1])->get()->getRowArray();
    }

    public function add(array $record): int
    {
        $this->db->table($this->table)->insert($record);
        return (int) $this->db->insertID();
    }

    public function archive(array $scope, int $id, string $time, ?array $branches = null): bool
    {
        $this->inBranches($this->inOrganization($scope), $branches, 'branch_key')
            ->where(['id' => $id, 'active_slot' => 1])->update(['active_slot' => null, 'archived_at' => $time]);
        return $this->db->affectedRows() === 1;
    }
}
