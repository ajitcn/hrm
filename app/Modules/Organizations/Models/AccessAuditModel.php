<?php

namespace App\Modules\Organizations\Models;

use App\Models\OrganizationScopedModel;
use App\Modules\Employees\Services\EmployeeSensitiveRecords;
use CodeIgniter\Database\BaseBuilder;

final class AccessAuditModel extends OrganizationScopedModel
{
    protected $table = 'hr_admin_audit';

    public const PAGE_SIZE = 25;

    public function hasBlockedCheckout(array $scope, int $sessionId, int $actorId, string $attempt): bool
    {
        return $this->inOrganization($scope)->where([
            'action' => 'attendance.tap_out_blocked', 'subject_id' => $sessionId, 'actor_id' => $actorId,
        ])->like('after_json', '"attempt":"' . $attempt . '"')->countAllResults() > 0;
    }

    public function accessHistory(array $scope, int $page, array $actions, array $filters): array
    {
        $table = $this->table;
        $audit = $this->db->protectIdentifiers($table, true);
        $reveal = $this->db->escape(EmployeeSensitiveRecords::REVEAL_EVENT);
        $query = $this->events($scope)
            ->select("CASE WHEN $audit.action = $reveal THEN $audit.after_json ELSE NULL END AS reveal_details", false)
            ->select("CASE WHEN $audit.action IN ('grant.role_changed', 'grant.revoked', 'grant.restored') THEN $audit.after_json ELSE NULL END AS grant_details", false)
            ->whereIn("$table.action", $actions);
        return $this->filteredPage($query, $page, $filters);
    }

    public function changeReasons(array $scope, int $page, array $areas, array $filters): array
    {
        if ($areas === []) {
            return [];
        }

        $table = $this->table;
        $reason = $this->reasonExpression();
        $query = $this->events($scope)->select("$reason AS reason", false)->where("($reason) IS NOT NULL", null, false);
        $query->groupStart();
        foreach ($areas as $prefix => $area) {
            $query->orGroupStart()->like("$table.action", "$prefix.", 'after');
            $this->inBranches($query, $area['branches'], "$table.branch_id")->groupEnd();
        }
        $query->groupEnd();
        return $this->filteredPage($query, $page, $filters);
    }

    public function offboardingCheckoutReasons(array $employee, ?array $branches): array
    {
        $table = $this->table;
        $reason = $this->reasonExpression();
        $query = $this->inOrganization($employee)
            ->select("$table.occurred_at")->select("$reason AS reason", false)
            ->join('hr_attendance_sessions s', "s.id = $table.subject_id AND s.tenant_id = $table.tenant_id AND s.company_id = $table.company_id")
            ->where(["$table.action" => 'attendance.offboarding_checkout', 's.employee_id' => $employee['id']])
            ->where("($reason) IS NOT NULL", null, false);
        return $this->inBranches($query, $branches, "$table.branch_id")->orderBy("$table.id", 'DESC')->get(10)->getResultArray();
    }

    public function reasonsForSubjects(array $scope, array $ids, array $actions, ?array $branches = null): array
    {
        if ($ids === []) {
            return [];
        }
        $table = $this->table;
        $reason = $this->reasonExpression();
        $query = $this->inOrganization($scope)->select('subject_id, action')->select("$reason AS reason", false)
            ->whereIn('subject_id', $ids)->whereIn('action', $actions)->where("($reason) IS NOT NULL", null, false);
        $rows = $this->inBranches($query, $branches, "$table.branch_id")->orderBy('id', 'DESC')->get()->getResultArray();
        $reasons = [];
        foreach ($rows as $row) {
            $reasons[$row['subject_id']][$row['action']] ??= $row['reason'];
        }
        return $reasons;
    }

    private function reasonExpression(): string
    {
        $payload = $this->db->protectIdentifiers("{$this->table}.after_json", true);
        // Read the top-level reason without returning any of the raw audit payload.
        $value = "JSON_EXTRACT($payload, '$.reason')";
        $sqlite = $this->db->DBDriver === 'SQLite3';
        $type = $sqlite ? "JSON_TYPE($payload, '$.reason') = 'text'" : "JSON_TYPE($value) = 'STRING'";
        $value = $sqlite ? $value : "JSON_UNQUOTE($value)";
        return "CASE WHEN JSON_VALID($payload) THEN CASE WHEN $type THEN NULLIF(TRIM($value), '') END END";
    }

    private function events(array $scope): BaseBuilder
    {
        $table = $this->table;
        return $this->inOrganization($scope)
            ->select("$table.actor_id, $table.action, $table.subject_id, $table.occurred_at, $table.branch_id, e.name AS actor_name, b.name AS branch_name")
            // Employee names and branch names come only from the organization on the audit record.
            ->join('hr_employees e', "e.user_id = $table.actor_id AND e.tenant_id = $table.tenant_id AND e.company_id = $table.company_id", 'left')
            ->join('hr_branches b', "b.id = $table.branch_id AND b.tenant_id = $table.tenant_id AND b.company_id = $table.company_id", 'left');
    }

    private function filteredPage(BaseBuilder $query, int $page, array $filters): array
    {
        $table = $this->table;
        if ($filters['actorId'] !== null) {
            $query->where("$table.actor_id", $filters['actorId']);
        } elseif ($filters['actor'] !== '') {
            $query->like('e.name', $filters['actor'], 'both', null, true);
        }
        if ($filters['branch'] !== '') {
            $query->where("$table.branch_id", $filters['branch'] === 'organization' ? null : (int) $filters['branch']);
        }
        if ($filters['startUtc'] !== null) {
            $query->where("$table.occurred_at >=", $filters['startUtc']);
        }
        if ($filters['endUtc'] !== null) {
            $query->where("$table.occurred_at <", $filters['endUtc']);
        }
        return $query->orderBy("$table.id", 'DESC')->get(self::PAGE_SIZE + 1, ($page - 1) * self::PAGE_SIZE)->getResultArray();
    }
}
