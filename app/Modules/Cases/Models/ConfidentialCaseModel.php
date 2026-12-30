<?php

namespace App\Modules\Cases\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;
use DomainException;

final class ConfidentialCaseModel extends OrganizationScopedModel
{
    protected $table = 'hr_confidential_cases';
    public const REVIEW_ASSIGNED = 'assigned';
    public const REVIEW_SHARED = 'shared';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'branch_id', 'assignee_id', 'status', 'revision',
        'request_key', 'payload', 'submitted_at', 'updated_at', 'review_mode',
    ];

    public function inbox(array $scope, string $field, int $actor, array $reviewBranches = []): array
    {
        $table = $this->table;
        return $this->inboxQuery($scope, $field, $actor, $reviewBranches)
            ->select("$table.id, $table.status, $table.assignee_id, $table.branch_id, $table.submitted_at, $table.updated_at, b.name AS branch_name, b.timezone")
            ->orderBy("$table.updated_at", 'DESC')->orderBy("$table.id", 'DESC')->get()->getResultArray();
    }

    public function hasInboxCases(array $scope, string $field, int $actor, array $reviewBranches = []): bool
    {
        return $this->inboxQuery($scope, $field, $actor, $reviewBranches)
            ->select("$this->table.id")->get(1)->getRowArray() !== null;
    }

    private function inboxQuery(array $scope, string $field, int $actor, array $reviewBranches): BaseBuilder
    {
        $table = $this->table;
        $query = $this->inOrganization($scope)
            ->join('hr_branches b', "b.id = $table.branch_id AND b.tenant_id = $table.tenant_id AND b.company_id = $table.company_id");
        match ($field) {
            'employee' => $query->where("$table.employee_id", $actor),
            'review' => $query->where(["$table.assignee_id" => $actor, "$table.review_mode" => self::REVIEW_ASSIGNED]),
            'shared', 'routing' => $query->join('hr_employees e', "e.id = $table.employee_id AND e.tenant_id = $table.tenant_id AND e.company_id = $table.company_id")
                ->where('e.user_id !=', $actor)
                ->where("$table.review_mode", $field === 'shared' ? self::REVIEW_SHARED : self::REVIEW_ASSIGNED),
            default => throw new DomainException('A case inbox scope is required.'),
        };
        if (in_array($field, ['review', 'shared'], true) && ! in_array(null, $reviewBranches, true)) {
            $query->whereIn("$table.branch_id", $reviewBranches ?: [0]);
        }
        return $query;
    }

    public function metadata(array $scope, int $id): ?array
    {
        return $this->case($scope, $id)->select('id, tenant_id, company_id, employee_id, branch_id, assignee_id, status, revision, submitted_at, updated_at, review_mode')
            ->get()->getRowArray();
    }

    public function payload(array $case): string
    {
        return $this->case($case, (int) $case['id'])->select('payload')->get()->getRowArray()['payload']
            ?? throw new DomainException('The case contents could not be read.');
    }

    public function previousSubmission(array $employee, string $key): ?array
    {
        return $this->inOrganization($employee)->select('id, payload')
            ->where(['employee_id' => $employee['id'], 'request_key' => $key])->get()->getRowArray();
    }

    public function lock(array $scope, int $id): ?array
    {
        // Serialize reassignment, status transitions and evidence downloads on the same case.
        $this->case($scope, $id)->set('id', 'id', false)->update();
        return $this->metadata($scope, $id);
    }

    public function revise(array $case, array $changes): void
    {
        $this->case($case, (int) $case['id'])->where('revision', $case['revision'])
            ->update($changes + ['revision' => (int) $case['revision'] + 1]);
        if ($this->db->affectedRows() !== 1) {
            throw new DomainException('This case changed. Reload it before submitting an update.');
        }
    }

    private function case(array $scope, int $id): BaseBuilder
    {
        return $this->inOrganization($scope)->where('id', $id);
    }
}
