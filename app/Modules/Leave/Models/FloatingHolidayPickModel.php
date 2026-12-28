<?php

namespace App\Modules\Leave\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class FloatingHolidayPickModel extends OrganizationScopedModel
{
    protected $table = 'hr_floating_holiday_picks';

    public function dates(array $employee, string $start, string $end): array
    {
        $table = $this->table;
        $rows = $this->own($employee)->select("$table.*, h.name")->join('hr_floating_holidays h',
            "h.id = $table.option_id AND h.tenant_id = $table.tenant_id AND h.company_id = $table.company_id")
            ->where(["$table.work_date >=" => $start, "$table.work_date <=" => $end, "$table.branch_id" => $employee['branch_id']])
            ->get()->getResultArray();
        return array_column($rows, null, 'work_date');
    }

    public function year(array $employee, int $year): array
    {
        return $this->own($employee)->where('year', $year)->get()->getResultArray();
    }

    public function forYears(array $employee, array $years): array
    {
        return $years === [] ? [] : $this->own($employee)->whereIn('year', $years)->get()->getResultArray();
    }

    public function pick(array $employee, int $id): ?array
    {
        return $this->own($employee)->where('id', $id)->get()->getRowArray();
    }

    public function add(array $record): int
    {
        $this->db->table($this->table)->insert($record);
        return (int) $this->db->insertID();
    }

    public function withdraw(array $employee, int $id, string $time): bool
    {
        $this->own($employee)->where('id', $id)->update(['active_slot' => null, 'withdrawn_at' => $time]);
        return $this->db->affectedRows() === 1;
    }

    public function optionTotals(array $scope, array $ids, ?array $branches = null): array
    {
        $rows = $this->inBranches($this->inOrganization($scope), $branches)->select('option_id')->selectCount('id', 'picks')
            ->whereIn('option_id', $ids ?: [0])->where('active_slot', 1)->groupBy('option_id')->get()->getResultArray();
        return array_column($rows, 'picks', 'option_id');
    }

    private function own(array $employee): BaseBuilder
    {
        return $this->inOrganization($employee)->where(["$this->table.employee_id" => $employee['id'], "$this->table.active_slot" => 1]);
    }
}
