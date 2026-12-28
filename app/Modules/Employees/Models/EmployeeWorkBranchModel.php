<?php

namespace App\Modules\Employees\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class EmployeeWorkBranchModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_work_branches';

    public function history(array $employee, bool $draft, ?array $branches = null): array
    {
        return $this->inBranches($this->withBranch($employee, $draft), $branches, 'b.id')->select($this->table . '.*, b.name AS branch_name')
            ->orderBy($this->table . '.id', 'DESC')->get()->getResultArray();
    }

    public function usable(array $employee, string $date): array
    {
        $rows = $this->withBranch($employee, false)->select('b.id, b.name')->distinct()
            ->where(['b.archived_at' => null, $this->table . '.revoked_at' => null, $this->table . '.starts_on <=' => $date])
            ->groupStart()->where($this->table . '.ends_on', null)->orWhere($this->table . '.ends_on >=', $date)->groupEnd()
            ->orderBy('b.name')->get()->getResultArray();
        return array_column($rows, 'name', 'id');
    }

    public function openAssignments(array $employee, bool $draft): array
    {
        return $this->withBranch($employee, $draft)->select('b.name AS branch_name, starts_on, ends_on')
            ->where(['b.archived_at' => null, $this->table . '.revoked_at' => null])
            ->orderBy('starts_on')->orderBy('b.name')->get()->getResultArray();
    }

    public function overlaps(array $employee, bool $draft, int $branch, string $start, ?string $end): bool
    {
        $query = $this->owner($employee, $draft)->where(['branch_id' => $branch, 'revoked_at' => null])
            ->groupStart()->where('ends_on', null)->orWhere('ends_on >=', $start)->groupEnd();
        if ($end !== null) {
            $query->where('starts_on <=', $end);
        }
        return $query->countAllResults() > 0;
    }

    public function add(array $employee, bool $draft, array $data): int
    {
        $this->db->table($this->table)->insert([
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'],
            'owner_type' => $draft ? 'draft' : 'employee', 'owner_id' => $employee['id'],
        ] + $data);
        return (int) $this->db->insertID();
    }

    public function revoke(array $employee, bool $draft, int $id, string $time, ?array $branches = null): bool
    {
        $this->inBranches($this->owner($employee, $draft), $branches)->where(['id' => $id, 'revoked_at' => null])->update(['revoked_at' => $time]);
        return $this->db->affectedRows() === 1;
    }

    public function transfer(array $scope, int $draftId, int $employeeId): void
    {
        $this->owner($scope + ['id' => $draftId], true)->update(['owner_type' => 'employee', 'owner_id' => $employeeId]);
    }

    public function revokeAtExit(array $employee, string $date, string $instant): int
    {
        $this->owner($employee, false)->where('revoked_at', null)
            ->groupStart()->where('ends_on', null)->orWhere('ends_on >=', $date)->groupEnd()
            ->update(['revoked_at' => $instant]);
        return $this->db->affectedRows();
    }

    private function owner(array $employee, bool $draft): BaseBuilder
    {
        return $this->inOrganization($employee)->where([
            $this->table . '.owner_type' => $draft ? 'draft' : 'employee', $this->table . '.owner_id' => $employee['id'],
        ]);
    }

    private function withBranch(array $employee, bool $draft): BaseBuilder
    {
        return $this->owner($employee, $draft)->join('hr_branches b',
            "b.id = {$this->table}.branch_id AND b.tenant_id = {$this->table}.tenant_id AND b.company_id = {$this->table}.company_id");
    }
}
