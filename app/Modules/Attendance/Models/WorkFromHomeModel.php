<?php

namespace App\Modules\Attendance\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;
use DateTimeImmutable;

final class WorkFromHomeModel extends OrganizationScopedModel
{
    protected $table = 'hr_wfh_requests';
    public const PAGE_SIZE = 25;

    public function directory(array $scope, ?array $branches, ?int $owner, array $filters, int $page, ?int $requestId): array
    {
        $query = $this->visible($scope, $branches, $owner);
        if ($requestId !== null) {
            $query->where('hr_wfh_requests.id', $requestId);
        }
        if ($filters['q'] !== '') {
            $query->groupStart()->like('e.name', $filters['q'])->orLike('hr_wfh_requests.work_date', $filters['q'])->groupEnd();
        }
        if ($filters['status'] !== '') {
            $query->where('hr_wfh_requests.status', $filters['status']);
        }
        $total = $query->countAllResults(false);
        $rows = $query->orderBy('hr_wfh_requests.work_date', 'DESC')->orderBy('hr_wfh_requests.id', 'DESC')
            ->get(self::PAGE_SIZE, ($page - 1) * self::PAGE_SIZE)->getResultArray();
        return [$rows, $total];
    }

    public function visible(array $scope, ?array $branches, ?int $owner): BaseBuilder
    {
        return $this->scopedRequests($scope, $branches, $owner)
            ->select('hr_wfh_requests.*, e.name AS employee_name, b.name AS branch_name');
    }

    public function scopedRequests(array $scope, ?array $branches, ?int $owner = null): BaseBuilder
    {
        $query = $this->inOrganization($scope)
            ->join('hr_employees e', 'e.id = hr_wfh_requests.employee_id AND e.tenant_id = hr_wfh_requests.tenant_id AND e.company_id = hr_wfh_requests.company_id')
            ->join('hr_branches b', 'b.id = hr_wfh_requests.branch_id AND b.tenant_id = hr_wfh_requests.tenant_id AND b.company_id = hr_wfh_requests.company_id');
        if ($branches !== null) {
            $query->whereIn('hr_wfh_requests.branch_id', $branches ?: [0])->whereIn('e.branch_id', $branches ?: [0]);
        }
        if ($owner !== null) {
            $query->where('hr_wfh_requests.employee_id', $owner);
        }
        return $query;
    }

    public function activeDay(array $employee, string $date): ?array
    {
        return $this->inOrganization($employee)->where([
            'employee_id' => $employee['id'], 'work_date' => $date, 'active_slot' => 1,
        ])->get()->getRowArray();
    }

    public function byKey(array $employee, string $key): ?array
    {
        return $this->inOrganization($employee)->where(['employee_id' => $employee['id'], 'request_key' => $key])->get()->getRowArray();
    }

    public function reservedUnits(array $employee, string $month): int
    {
        $next = (new DateTimeImmutable("$month-01"))->modify('+1 month')->format('Y-m-d');
        $row = $this->inOrganization($employee)->selectSum('units')->where([
            'employee_id' => $employee['id'], 'work_date >=' => "$month-01", 'work_date <' => $next, 'active_slot' => 1,
        ])->get()->getRowArray();
        return (int) ($row['units'] ?? 0);
    }

    public function add(array $record): int
    {
        $this->db->table($this->table)->insert($record);
        return (int) $this->db->insertID();
    }

    public function decide(array $scope, int $id, array $changes): bool
    {
        $this->inOrganization($scope)->where(['id' => $id, 'status' => 'pending'])->update($changes);
        return $this->db->affectedRows() === 1;
    }
}
