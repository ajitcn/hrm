<?php

namespace App\Modules\Work\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class WorkProjectModel extends OrganizationScopedModel
{
    protected $table = 'hr_work_projects';

    public function branches(array $scope, ?array $branches): array
    {
        $query = $this->db->table('hr_branches')->select('id, name')->where($scope + ['archived_at' => null]);
        if ($branches !== null) {
            $query->whereIn('id', $branches ?: [0]);
        }
        return $query->orderBy('name')->get()->getResultArray();
    }

    public function visible(array $scope, ?array $branches): BaseBuilder
    {
        $projects = $this->table;
        $query = $this->inOrganization($scope)->select("$projects.*, b.name AS branch_name, b.archived_at AS branch_archived_at")
            ->join('hr_branches b', "b.id = $projects.branch_id AND b.tenant_id = $projects.tenant_id AND b.company_id = $projects.company_id");
        if ($branches !== null) {
            $query->whereIn("$projects.branch_id", $branches ?: [0]);
        }
        return $query;
    }

    public function options(array $scope, ?array $branches): array
    {
        return $this->visible($scope, $branches)->where('hr_work_projects.archived_at', null)
            ->where('b.archived_at', null)->orderBy('b.name')->orderBy('hr_work_projects.name')->get()->getResultArray();
    }

    public function forBranch(array $scope, int $branch, int $id, bool $lock = false): ?array
    {
        $query = $this->inOrganization($scope)->where(['id' => $id, 'branch_id' => $branch]);
        if ($lock && $this->db->DBDriver === 'MySQLi') {
            return $this->db->query($query->getCompiledSelect() . ' FOR UPDATE')->getRowArray();
        }
        if ($lock) {
            $query->set('id', 'id', false)->update();
            $query = $this->inOrganization($scope)->where(['id' => $id, 'branch_id' => $branch]);
        }
        return $query->get(1)->getRowArray();
    }

    public function addProject(array $values): int
    {
        $this->db->table($this->table)->insert($values);
        return (int) $this->db->insertID();
    }

    public function revise(array $scope, int $id, int $branch, int $revision, array $values): bool
    {
        $this->inOrganization($scope)->where(['id' => $id, 'branch_id' => $branch, 'revision' => $revision])->update($values);
        return $this->db->affectedRows() === 1;
    }
}
