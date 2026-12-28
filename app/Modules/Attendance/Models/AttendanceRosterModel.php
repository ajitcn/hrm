<?php

namespace App\Modules\Attendance\Models;

use CodeIgniter\Model;
use CodeIgniter\Database\BaseBuilder;

final class AttendanceRosterModel extends Model
{
    public function employees(array $scope, ?array $branches, int $branch, int $page, string $search = ''): array
    {
        $query = $this->withBranches($this->db->table('hr_employees e')->select('e.*, b.name AS branch_name, b.timezone, m.user_id AS manager_user_id, n.number AS employee_number')
            ->join('hr_branches b', 'b.id = e.branch_id AND b.tenant_id = e.tenant_id AND b.company_id = e.company_id')
            ->join('hr_employees m', 'm.id = e.manager_id AND m.tenant_id = e.tenant_id AND m.company_id = e.company_id AND m.active = 1', 'left')
            ->join('hr_employee_numbers n', 'n.employee_id = e.id AND n.tenant_id = e.tenant_id AND n.company_id = e.company_id', 'left')
            ->where(['e.tenant_id' => $scope['tenant_id'], 'e.company_id' => $scope['company_id'], 'e.active' => 1, 'b.archived_at' => null]),
            $branches, 'e.branch_id', $branch);
        if ($search !== '') {
            $query->groupStart()->like('e.name', $search)->orLike('n.number', $search)->groupEnd();
        }
        return $query->orderBy('e.name')->orderBy('e.id')->get(26, ($page - 1) * 25)->getResultArray();
    }

    public function branches(array $scope, ?array $branches): array
    {
        return $this->withBranches($this->db->table('hr_branches')->select('id, name, timezone')
            ->where($scope + ['archived_at' => null]), $branches, 'id', 0)->orderBy('name')->get()->getResultArray();
    }

    public function branchBatch(array $scope, int $branch, int $after): array
    {
        return $this->db->table('hr_employees e')->select('e.*, b.timezone')
            ->join('hr_branches b', 'b.id = e.branch_id AND b.company_id = e.company_id AND b.tenant_id = e.tenant_id')
            ->where(['e.tenant_id' => $scope['tenant_id'], 'e.company_id' => $scope['company_id'],
                'e.active' => 1, 'e.branch_id' => $branch, 'e.id >' => $after, 'b.archived_at' => null])
            ->orderBy('e.id')->get(100)->getResultArray();
    }

    private function withBranches(BaseBuilder $query, ?array $branches, string $field, int $branch): BaseBuilder
    {
        if ($branches !== null) {
            $query->whereIn($field, $branches ?: [0]);
        }
        if ($branch > 0) {
            $query->where($field, $branch);
        }
        return $query;
    }
}
