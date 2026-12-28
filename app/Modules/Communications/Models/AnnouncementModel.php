<?php

namespace App\Modules\Communications\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class AnnouncementModel extends OrganizationScopedModel
{
    public const PAGE_SIZE = 25;

    protected $table = 'hr_announcements';

    public function audience(array $employee, string $now): BaseBuilder
    {
        $table = $this->table;
        return $this->inOrganization($employee)
            ->where(["$table.publish_at <=" => $now, "$table.archive_at" => null])
            ->groupStart()->where("$table.branch_id", null)->orWhere("$table.branch_id", $employee['branch_id'])->groupEnd()
            ->groupStart()->where("$table.department_id", null)->orWhere("$table.department_id", $employee['department_id'] ?? 0)->groupEnd();
    }

    public function inbox(array $employee, string $now): BaseBuilder
    {
        $table = $this->table;
        return $this->audience($employee, $now)->select("$table.*, r.read_at")
            ->join('hr_announcement_reads r', "r.announcement_id = $table.id AND r.tenant_id = $table.tenant_id"
                . " AND r.company_id = $table.company_id AND r.employee_id = " . (int) $employee['id'], 'left');
    }

    public function published(array $scope, ?array $branches = null): BaseBuilder
    {
        $table = $this->table;
        return $this->inBranches($this->inOrganization($scope), $branches, "$table.branch_id")->select("$table.*, b.name AS branch, d.name AS department")
            ->join('hr_branches b', "b.id = $table.branch_id AND b.tenant_id = $table.tenant_id AND b.company_id = $table.company_id", 'left')
            ->join('hr_org_catalog d', "d.id = $table.department_id AND d.tenant_id = $table.tenant_id AND d.company_id = $table.company_id", 'left');
    }

    public function register(array $scope, array $filters, string $now, int $page, ?array $branches = null): array
    {
        $table = $this->table;
        $qualified = $this->db->escapeIdentifiers($this->db->prefixTable($table));
        $status = "CASE WHEN $qualified.archive_at IS NOT NULL THEN 'Archived' WHEN $qualified.publish_at > "
            . $this->db->escape($now) . " THEN 'Scheduled' ELSE 'Published' END";
        $totals = $this->applyRegisterFilters($this->inBranches($this->inOrganization($scope), $branches, "$table.branch_id"), $filters)
            ->select("$status AS state, COUNT(*) AS total", false)
            ->groupBy('state')
            ->get()->getResultArray();
        $query = $this->applyRegisterFilters($this->published($scope, $branches), $filters);
        match ($filters['status']) {
            'Archived' => $query->where("$table.archive_at !=", null),
            'Published' => $query->where(["$table.archive_at" => null, "$table.publish_at <=" => $now]),
            'Scheduled' => $query->where(["$table.archive_at" => null, "$table.publish_at >" => $now]),
            default => null,
        };
        $rows = $query->orderBy("$table.id", 'DESC')->get(self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE)->getResultArray();
        return [$rows, array_column($totals, 'total', 'state')];
    }

    private function applyRegisterFilters(BaseBuilder $query, array $filters): BaseBuilder
    {
        $table = $this->table;
        if ($filters['q'] !== '') {
            $query->like("$table.title", $filters['q']);
        }
        foreach (['branch', 'department'] as $field) {
            if ($filters[$field] !== '') {
                $query->where("$table.{$field}_id", (int) $filters[$field]);
            }
        }
        if ($filters['type'] !== '') {
            $query->where("$table.requires_ack", $filters['type'] === 'policy' ? 1 : 0);
        }
        return $query;
    }

    public function add(array $record): int
    {
        $this->db->table($this->table)->insert($record);
        return (int) $this->db->insertID();
    }

    public function existing(array $scope, int $actor, string $key): ?array
    {
        return $this->inOrganization($scope)->where(['actor_id' => $actor, 'request_key' => $key])->get()->getRowArray();
    }

    public function acknowledgmentCounts(array $scope, array $ids, ?array $branches = null): array
    {
        if ($ids === []) {
            return [];
        }
        $rows = $this->acknowledgmentScope($scope, $branches)
            ->select('r.announcement_id, COUNT(*) AS acknowledgments')
            ->whereIn('r.announcement_id', $ids)->groupBy('r.announcement_id')->get()->getResultArray();
        return array_column($rows, 'acknowledgments', 'announcement_id');
    }

    public function acknowledgments(array $scope, int $id, int $page, string $employee = '', ?array $branches = null): array
    {
        return $this->acknowledgmentQuery($scope, $id, $employee, $branches)->select('e.name, r.read_at')
            ->orderBy('r.read_at', 'DESC')->orderBy('r.employee_id')->get(self::PAGE_SIZE + 1, ($page - 1) * self::PAGE_SIZE)->getResultArray();
    }

    public function acknowledgmentTotal(array $scope, int $id, string $employee, ?array $branches = null): int
    {
        return $this->acknowledgmentQuery($scope, $id, $employee, $branches)->countAllResults();
    }

    private function acknowledgmentQuery(array $scope, int $id, string $employee, ?array $branches): BaseBuilder
    {
        $query = $this->acknowledgmentScope($scope, $branches)->where('r.announcement_id', $id);
        if ($employee !== '') {
            $query->like('e.name', $employee);
        }
        return $query;
    }

    private function acknowledgmentScope(array $scope, ?array $branches): BaseBuilder
    {
        $query = $this->db->table('hr_announcement_reads r')
            ->join('hr_employees e', 'e.id = r.employee_id AND e.company_id = r.company_id AND e.tenant_id = r.tenant_id')
            ->where(['r.tenant_id' => $scope['tenant_id'], 'r.company_id' => $scope['company_id']]);
        return $this->inBranches($query, $branches, 'e.branch_id');
    }

    public function archive(array $scope, int $id, string $time, ?array $branches = null): bool
    {
        $this->inBranches($this->inOrganization($scope), $branches)->where(['id' => $id, 'archive_at' => null])->update(['archive_at' => $time]);
        return $this->db->affectedRows() === 1;
    }

    public function acknowledge(array $employee, int $id, string $now): void
    {
        $this->db->table('hr_announcement_reads')->ignore(true)->insert([
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'],
            'employee_id' => $employee['id'], 'announcement_id' => $id, 'read_at' => $now,
        ]);
    }
}
