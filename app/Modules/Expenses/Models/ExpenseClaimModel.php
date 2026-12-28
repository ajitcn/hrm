<?php

namespace App\Modules\Expenses\Models;

use App\Libraries\RecordQuery;
use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class ExpenseClaimModel extends OrganizationScopedModel
{
    public const PAGE_SIZE = 30;

    protected $table = 'hr_expense_claims';

    private function visible(array $scope, ?int $owner, ?array $branches = null): BaseBuilder
    {
        $table = $this->table;
        return $this->scopedRequests($scope, $owner, $branches)
            ->select("$table.*, e.name AS employee_name, e.user_id AS employee_user_id, b.name AS branch_name, "
                . 'd.title AS duty_title, p.state AS payroll_state, p.reference AS payroll_reference')
            ->join('hr_branches b', "b.id = $table.branch_id AND b.tenant_id = $table.tenant_id AND b.company_id = $table.company_id")
            ->join('hr_field_duties d', "d.id = $table.duty_id AND d.tenant_id = $table.tenant_id AND d.company_id = $table.company_id"
                . " AND d.employee_id = $table.employee_id", 'left')
            ->join('hr_payroll_inputs p', "p.id = $table.payroll_input_id AND p.tenant_id = $table.tenant_id AND p.company_id = $table.company_id"
                . " AND p.employee_id = $table.employee_id", 'left');
    }

    public function scopedRequests(array $scope, ?int $owner = null, ?array $branches = null): BaseBuilder
    {
        $table = $this->table;
        $query = $this->inOrganization($scope)
            ->join('hr_employees e', "e.id = $table.employee_id AND e.tenant_id = $table.tenant_id AND e.company_id = $table.company_id");
        if ($owner !== null) {
            $query->where("$table.employee_id", $owner);
        } else {
            $query->where("$table.status !=", 'draft');
        }
        return $this->inBranches($this->inBranches($query, $branches, "$table.branch_id"), $branches, 'e.branch_id');
    }

    public function record(array $scope, int $id, ?int $owner, ?array $branches = null): ?array
    {
        return $this->visible($scope, $owner, $branches)->where("$this->table.id", $id)->get()->getRowArray();
    }

    public function directory(array $scope, ?int $owner, array $filters, int $page, ?array $branches = null): array
    {
        $table = $this->table;
        $counts = array_column($this->filterDirectory($this->scopedRequests($scope, $owner, $branches), $scope, $filters)
            ->select("$table.status")->selectCount("$table.id", 'total')->groupBy("$table.status")->get()->getResultArray(), 'total', 'status');
        $query = $this->filterDirectory($this->visible($scope, $owner, $branches), $scope, $filters);
        if ($filters['status'] !== '') {
            $query->where("$table.status", $filters['status']);
        }
        $rows = $query->orderBy("$table.id", 'DESC')->get(self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE)->getResultArray();
        return [$rows, $counts];
    }

    private function filterDirectory(BaseBuilder $query, array $scope, array $filters): BaseBuilder
    {
        $table = $this->table;
        $search = $filters['q'];
        if (preg_match('/\A(?:EXP-?|#)([0-9]+)\z/i', $search, $reference) === 1
            && ($id = RecordQuery::positiveId($reference[1])) !== null) {
            $query->where("$table.id", $id);
        } elseif ($search !== '') {
            $query->groupStart()->like("$table.title", $search)->orLike('e.name', $search)->groupEnd();
        }
        if ($filters['branch'] !== '') {
            $query->where("$table.branch_id", (int) $filters['branch']);
        }
        if ($filters['spent_from'] !== '' || $filters['spent_to'] !== '') {
            // A single current item must fall within both date bounds.
            $items = $this->db->table('hr_expense_items')->select('claim_id')
                ->where(['tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'], 'removed_revision' => null]);
            if ($filters['spent_from'] !== '') {
                $items->where('spent_on >=', $filters['spent_from']);
            }
            if ($filters['spent_to'] !== '') {
                $items->where('spent_on <=', $filters['spent_to']);
            }
            $query->whereIn("$table.id", $items);
        }
        return $query;
    }

    public function byRequest(array $scope, int $employee, string $key): ?array
    {
        return $this->inOrganization($scope)->where(['employee_id' => $employee, 'request_key' => $key])->get()->getRowArray();
    }

    public function linkedInput(array $scope, int $input): ?array
    {
        return $this->inOrganization($scope)->where('payroll_input_id', $input)->get()->getRowArray();
    }

    public function paymentReferenceUsed(array $scope, string $reference): bool
    {
        return $this->inOrganization($scope)->where('payment_reference', $reference)->countAllResults() > 0;
    }

    public function add(array $claim): int
    {
        $this->db->table($this->table)->insert($claim);
        return (int) $this->db->insertID();
    }

    public function revise(array $scope, int $id, int $revision, array $changes): bool
    {
        $this->inOrganization($scope)->where(['id' => $id, 'revision' => $revision])->update($changes);
        return $this->db->affectedRows() === 1;
    }
}
