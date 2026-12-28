<?php

namespace App\Modules\Helpdesk\Models;

use App\Libraries\RecordQuery;
use App\Modules\Helpdesk\Services\Helpdesk;
use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class SupportTicketModel extends OrganizationScopedModel
{
    public const PAGE_SIZE = 25;

    protected $table = 'hr_support_tickets';

    public function visible(array $scope, ?int $owner, ?array $branches = null): BaseBuilder
    {
        return $this->display($this->scoped($scope, $owner, $branches));
    }

    private function scoped(array $scope, ?int $owner, ?array $branches): BaseBuilder
    {
        $table = $this->table;
        $query = $this->inOrganization($scope)
            ->join('hr_employees e', "e.id = $table.employee_id AND e.tenant_id = $table.tenant_id AND e.company_id = $table.company_id")
            ->join('hr_branches b', "b.id = $table.branch_id AND b.tenant_id = $table.tenant_id AND b.company_id = $table.company_id");
        if ($owner !== null) {
            $query->where("$table.employee_id", $owner);
        }
        return $this->inBranches($this->inBranches($query, $branches, "$table.branch_id"), $branches, 'e.branch_id');
    }

    private function display(BaseBuilder $query): BaseBuilder
    {
        return $query->select("$this->table.*, e.name AS employee, e.user_id AS employee_user_id, b.name AS branch");
    }

    public function add(array $ticket): int
    {
        $this->db->table($this->table)->insert($ticket);
        return (int) $this->db->insertID();
    }

    public function directory(array $scope, ?int $owner, array $filters, int $page, ?array $branches = null): array
    {
        $table = $this->table;
        // Count from the same scope and filters as the queue, before applying its selected status.
        $totals = $this->filtered($scope, $owner, $filters, $branches);
        $counts = [];
        foreach ($totals->select("$table.status")->selectCount("$table.id", 'total')->groupBy("$table.status")->get()->getResultArray() as $row) {
            $counts[Helpdesk::STATES[$row['status']]] = (int) $row['total'];
        }

        $query = $this->filtered($scope, $owner, $filters, $branches);
        if ($filters['status'] !== '') {
            $query->where("$table.status", array_search($filters['status'], Helpdesk::STATES, true));
        }
        $rows = $this->display($query)->orderBy("$table.updated_at", 'DESC')->orderBy("$table.id", 'DESC')
            ->get(self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE)->getResultArray();
        return [$rows, $counts];
    }

    private function filtered(array $scope, ?int $owner, array $filters, ?array $branches): BaseBuilder
    {
        $table = $this->table;
        $query = $this->scoped($scope, $owner, $branches);
        $search = $filters['q'];
        if (preg_match('/\A(?:HR-?|#)([0-9]+)\z/i', $search, $reference) === 1
            && ($id = RecordQuery::positiveId($reference[1])) !== null) {
            $query->where("$table.id", $id);
        } elseif ($search !== '') {
            $query->groupStart()->like('e.name', $search)->orLike('b.name', $search)->groupEnd();
        }
        if ($filters['category'] !== '') {
            $query->where("$table.category", $filters['category']);
        }
        if ($filters['branch'] !== '') {
            $query->where("$table.branch_id", $filters['branch']);
        }

        return $query;
    }

    public function replay(array $employee, string $key): ?array
    {
        return $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'request_key' => $key])->get()->getRowArray();
    }

    public function revise(array $ticket, array $data): bool
    {
        $this->inOrganization($ticket)->where(['id' => $ticket['id'], 'revision' => $ticket['revision']])->update($data);
        return $this->db->affectedRows() === 1;
    }
}
