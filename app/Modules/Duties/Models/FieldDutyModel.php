<?php

namespace App\Modules\Duties\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;

final class FieldDutyModel extends OrganizationScopedModel
{
    public const SCHEDULED = ['approved', 'started', 'arrived', 'completed', 'returned'];

    protected $table = 'hr_field_duties';

    public function visible(array $scope, ?array $branches, ?int $owner = null): BaseBuilder
    {
        return $this->scopedRequests($scope, $branches, $owner)
            ->select("$this->table.*, e.name AS employee_name, e.user_id AS employee_user_id, h.name AS home_branch, w.name AS work_branch");
    }

    public function scopedRequests(array $scope, ?array $branches, ?int $owner = null): BaseBuilder
    {
        $table = $this->table;
        $query = $this->inOrganization($scope)
            ->join('hr_employees e', "e.id = $table.employee_id AND e.tenant_id = $table.tenant_id AND e.company_id = $table.company_id")
            ->join('hr_branches h', "h.id = $table.home_branch_id AND h.tenant_id = $table.tenant_id AND h.company_id = $table.company_id")
            ->join('hr_branches w', "w.id = $table.work_branch_id AND w.tenant_id = $table.tenant_id AND w.company_id = $table.company_id", 'left');
        if ($branches !== null) {
            // A home or destination grant alone cannot expose a record spanning both branches.
            $branches = $branches ?: [0];
            $query->whereIn("$table.home_branch_id", $branches)->whereIn('e.branch_id', $branches)
                ->groupStart()->where("$table.work_branch_id", null)->orWhereIn("$table.work_branch_id", $branches)->groupEnd();
        }
        if ($owner !== null) {
            $query->where("$table.employee_id", $owner);
        }
        return $query;
    }

    public function record(array $scope, int $id, ?array $branches, ?int $owner = null): ?array
    {
        return $this->visible($scope, $branches, $owner)->where("$this->table.id", $id)->get()->getRowArray();
    }

    public function directory(array $scope, ?array $branches, ?int $owner, array $filters, int $page): array
    {
        $query = $this->visible($scope, $branches, $owner);
        if ($filters['q'] !== '') {
            $query->groupStart()->like("$this->table.title", $filters['q'])->orLike('e.name', $filters['q'])->groupEnd();
        }
        if ($filters['status'] !== '') {
            $query->where("$this->table.status", $filters['status']);
        }
        $count = $query->countAllResults(false);
        $rows = $query->orderBy("$this->table.starts_on", 'DESC')->orderBy("$this->table.id", 'DESC')
            ->get(30, ($page - 1) * 30)->getResultArray();
        return [$rows, $count];
    }

    public function plannerDates(array $scope, array $branches, string $from, string $to): array
    {
        return $this->scopedRequests($scope, $branches)
            ->select("$this->table.employee_id, $this->table.starts_on, $this->table.ends_on")
            ->whereIn("$this->table.status", self::SCHEDULED)
            ->where(["$this->table.starts_on <=" => $to, "$this->table.ends_on >=" => $from])
            ->get()->getResultArray();
    }

    public function onDate(array $scope, ?array $branches, string $date, int $branch = 0): array
    {
        $query = $this->visible($scope, $branches)->whereIn("$this->table.status", self::SCHEDULED)
            ->where(["$this->table.starts_on <=" => $date, "$this->table.ends_on >=" => $date]);
        if ($branch > 0) {
            $query->groupStart()->where("$this->table.work_branch_id", $branch)->orGroupStart()
                ->where(["$this->table.work_branch_id" => null, "$this->table.home_branch_id" => $branch])->groupEnd()->groupEnd();
        }
        return $query->orderBy('e.name')->get(100)->getResultArray();
    }

    public function attendanceBranches(array $employee, string $date): array
    {
        $rows = $this->eligibleForAttendance($employee, $date)->select('w.id AS eligible_branch, w.name AS eligible_name')
            ->where('w.id !=', null)->get()->getResultArray();
        return array_column($rows, 'eligible_name', 'eligible_branch');
    }

    public function expenseOptions(array $employee): array
    {
        return $this->visible($employee, null, (int) $employee['id'])->whereIn("$this->table.status", ['completed', 'returned'])
            ->orderBy("$this->table.ends_on", 'DESC')->get(100)->getResultArray();
    }

    public function forAttendance(array $employee, string $date, int $branch): ?array
    {
        $query = $this->eligibleForAttendance($employee, $date);
        $query->groupStart()->where('w.id', $branch);
        if ($branch === (int) $employee['branch_id']) {
            $query->orWhere("$this->table.work_branch_id", null);
        }
        return $query->groupEnd()->get(1)->getRowArray();
    }

    public function linkAttendance(array $employee, int $session, int $duty): void
    {
        $this->db->table('hr_field_duty_attendance')->insert([
            'tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id'],
            'session_id' => $session, 'duty_id' => $duty,
        ]);
    }

    private function eligibleForAttendance(array $employee, string $date): BaseBuilder
    {
        return $this->visible($employee, null, (int) $employee['id'])
            ->whereIn("$this->table.status", ['approved', 'started', 'arrived', 'completed'])
            ->where([
                "$this->table.home_branch_id" => $employee['branch_id'], "$this->table.starts_on <=" => $date,
                "$this->table.ends_on >=" => $date, 'w.archived_at' => null,
            ]);
    }

    public function branches(array $scope, ?array $allowed): array
    {
        $query = $this->db->table('hr_branches')->where([
            'tenant_id' => $scope['tenant_id'], 'company_id' => $scope['company_id'], 'archived_at' => null,
        ]);
        if ($allowed !== null) {
            $query->whereIn('id', $allowed ?: [0]);
        }
        return $query->orderBy('name')->get()->getResultArray();
    }

    public function overlaps(array $employee, string $start, string $end, ?int $except = null): bool
    {
        $query = $this->inOrganization($employee)->where([
            'employee_id' => $employee['id'], 'starts_on <=' => $end, 'ends_on >=' => $start,
        ])->whereIn('status', self::SCHEDULED);
        if ($except !== null) {
            $query->where('id !=', $except);
        }
        return $query->countAllResults() > 0;
    }

    public function byRequest(array $scope, int $actor, string $key): ?array
    {
        return $this->inOrganization($scope)->where(['created_by' => $actor, 'request_key' => $key])->get()->getRowArray();
    }

    public function add(array $record): int
    {
        $this->db->table($this->table)->insert($record);
        return (int) $this->db->insertID();
    }

    public function change(array $scope, int $id, int $revision, array $changes): bool
    {
        $this->inOrganization($scope)->where(['id' => $id, 'revision' => $revision])->update($changes);
        return $this->db->affectedRows() === 1;
    }
}
