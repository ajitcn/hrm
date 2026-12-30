<?php

namespace App\Modules\Performance\Models;

use App\Models\OrganizationScopedModel;

final class PerformanceReviewModel extends OrganizationScopedModel
{
    protected $table = 'hr_performance_reviews';

    public function protectsSalary(array $employee, int $salaryId): bool
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id'])
            ->groupStart()->where('salary_id', $salaryId)->orWhere('base_salary_id', $salaryId)->groupEnd()
            ->whereIn('state', ['approved', 'pending'])->countAllResults() > 0;
    }

    public const PAGE_SIZE = 25;

    public function reviewerSelectionAvailable(): bool
    {
        return $this->db->fieldExists('assigned_reviewer_id', $this->table);
    }

    public function directory(array $scope, int $year, string $status, string $search, int $page, string $employeeNumber = '', ?array $branches = null): array
    {
        $table = $this->table;
        $query = $this->inOrganization($scope)
            ->select("$table.*, e.name AS employee, e.user_id AS employee_account, e.active AS employee_active, b.name AS branch, n.number AS employee_number")
            ->join('hr_employees e', "e.id = $table.employee_id AND e.tenant_id = $table.tenant_id AND e.company_id = $table.company_id")
            ->join('hr_branches b', 'b.id = e.branch_id AND b.tenant_id = e.tenant_id AND b.company_id = e.company_id')
            ->join('hr_employee_numbers n', 'n.employee_id = e.id AND n.tenant_id = e.tenant_id AND n.company_id = e.company_id', 'left')
            ->where("$table.review_year", $year);
        $this->inBranches($query, $branches, 'e.branch_id');
        if ($status !== '') {
            $query->where("$table.state", $status);
        }
        if ($search !== '') {
            $query->groupStart()->like('e.name', $search)->orLike('b.name', $search)->groupEnd();
        }
        if ($employeeNumber !== '') {
            $query->like('n.number', $employeeNumber);
        }
        $total = $query->countAllResults(false);
        $rows = $query->orderBy("$table.id", 'DESC')->get(self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE)->getResultArray();
        return [$rows, $total];
    }

    public function employees(array $scope, int $actor, ?array $branches = null): array
    {
        return $this->inBranches($this->db->table('hr_employees e'), $branches, 'e.branch_id')->select('e.id, e.name, n.number AS employee_number, b.name AS branch')
            ->join('hr_branches b', 'b.id = e.branch_id AND b.tenant_id = e.tenant_id AND b.company_id = e.company_id')
            ->join('hr_employee_numbers n', 'n.employee_id = e.id AND n.tenant_id = e.tenant_id AND n.company_id = e.company_id', 'left')
            ->where(['e.tenant_id' => $scope['tenant_id'], 'e.company_id' => $scope['company_id'], 'e.active' => 1])
            ->groupStart()->where('e.user_id !=', $actor)->orWhere('e.user_id', null)->groupEnd()
            ->orderBy('e.name')->orderBy('e.id')->get()->getResultArray();
    }

    public function history(array $scope, int $employee): array
    {
        return $this->inOrganization($scope)->where('employee_id', $employee)->orderBy('review_year', 'DESC')
            ->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function latest(array $scope, int $employee, int $year): ?array
    {
        return $this->inOrganization($scope)->where(['employee_id' => $employee, 'review_year' => $year])
            ->orderBy('id', 'DESC')->get(1)->getRowArray();
    }

    public function request(array $scope, int $actor, string $key): ?array
    {
        return $this->inOrganization($scope)->where(['submitted_by' => $actor, 'request_key' => $key])->get(1)->getRowArray();
    }

    public function pending(array $scope, int $employee, int $id): ?array
    {
        return $this->inOrganization($scope)->where(['employee_id' => $employee, 'id' => $id, 'state' => 'pending'])->get(1)->getRowArray();
    }

    public function add(array $row): int
    {
        $this->db->table($this->table)->insert($row);
        return (int) $this->db->insertID();
    }

    public function updatePending(array $review, array $changes): bool
    {
        $this->inOrganization($review)->where([
            'employee_id' => $review['employee_id'], 'id' => $review['id'], 'state' => 'pending', 'request_key' => $review['request_key'],
        ])->update($changes);
        return $this->db->affectedRows() === 1;
    }
}
