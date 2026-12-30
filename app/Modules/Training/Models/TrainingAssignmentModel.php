<?php

namespace App\Modules\Training\Models;

use App\Models\OrganizationScopedModel;
use CodeIgniter\Database\BaseBuilder;
use DomainException;

final class TrainingAssignmentModel extends OrganizationScopedModel
{
    private const FIELDS = 'id, employee_id, course_id, course_code, course_name, validity_months, timezone, assigned_on, '
        . 'due_on, initial_due_on, assigned_by, status, revision, completed_on, completed_by, certificate_expires_on, '
        . 'evidence_note, has_evidence_pdf, cancelled_at, cancel_reason';

    protected $table = 'hr_training_assignments';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'employee_id', 'course_id', 'assignment_branch_id', 'course_code', 'course_name',
        'validity_months', 'timezone', 'assigned_on', 'assigned_at', 'assigned_by', 'due_on', 'initial_due_on', 'request_key',
        'status', 'open_slot', 'revision', 'completed_on', 'completed_at', 'completed_by', 'certificate_expires_on',
        'evidence_note', 'has_evidence_pdf', 'evidence_pdf', 'cancelled_at', 'cancel_reason',
    ];

    public function forOrganization(array $scope, ?array $branches = null): array
    {
        $training = $this->table;
        $query = $this->inOrganization($scope)->select("$training.id, $training.employee_id, $training.course_id, course_code, course_name, $training.timezone,
                assigned_on, due_on, $training.status, revision, validity_months, completed_on, certificate_expires_on")
            ->select('e.name AS employee_name, e.user_id AS employee_user_id, n.number AS employee_number, b.id AS branch_id, b.name AS branch_name')
            ->join('hr_employees e', "e.id = $training.employee_id AND e.company_id = $training.company_id AND e.tenant_id = $training.tenant_id")
            ->join('hr_branches b', 'b.id = e.branch_id AND b.company_id = e.company_id AND b.tenant_id = e.tenant_id')
            ->join('hr_employee_numbers n', 'n.employee_id = e.id AND n.tenant_id = e.tenant_id AND n.company_id = e.company_id', 'left');
        return $this->inBranches($query, $branches, 'e.branch_id')->orderBy("$training.id", 'DESC')->get()->getResultArray();
    }

    public function eligibleEmployees(array $scope, int $actor, ?array $branches = null): array
    {
        return $this->inBranches($this->db->table('hr_employees e'), $branches, 'e.branch_id')->select('e.id, e.name, n.number AS employee_number, b.name AS branch_name')
            ->join('hr_branches b', 'b.id = e.branch_id AND b.company_id = e.company_id AND b.tenant_id = e.tenant_id')
            ->join('hr_employee_numbers n', 'n.employee_id = e.id AND n.tenant_id = e.tenant_id AND n.company_id = e.company_id', 'left')
            ->where([
                'e.tenant_id' => $scope['tenant_id'], 'e.company_id' => $scope['company_id'], 'e.active' => 1,
                'b.archived_at' => null,
            ])->groupStart()->where('e.user_id !=', $actor)->orWhere('e.user_id', null)->groupEnd()
            ->orderBy('e.name')->orderBy('e.id')->get()->getResultArray();
    }

    public function forEmployee(array $employee): array
    {
        return $this->forOwner($employee)->select(self::FIELDS)->orderBy('id', 'DESC')->get()->getResultArray();
    }

    public function byRequest(array $employee, string $key): ?array
    {
        return $this->forOwner($employee)->select(self::FIELDS)->where('request_key', $key)->get()->getRowArray();
    }

    public function openForCourse(array $employee, int $course): bool
    {
        return $this->forOwner($employee)->select('id')->where(['course_id' => $course, 'open_slot' => 1])->get()->getRowArray() !== null;
    }

    public function requireForEmployee(array $employee, int $id): array
    {
        return $this->forOwner($employee)->select(self::FIELDS)->where('id', $id)->get()->getRowArray()
            ?? throw new DomainException('Select a training assignment for this employee.');
    }

    public function evidence(array $employee, int $id): ?string
    {
        $row = $this->forOwner($employee)->select('evidence_pdf')
            ->where(['id' => $id, 'has_evidence_pdf' => 1, 'status' => 'completed'])->get()->getRowArray();
        return $row['evidence_pdf'] ?? null;
    }

    public function revise(array $employee, array $row, array $changes): void
    {
        $this->forOwner($employee)->where(['id' => $row['id'], 'revision' => $row['revision']])
            ->update($changes + ['revision' => (int) $row['revision'] + 1]);
        if ($this->db->affectedRows() !== 1) {
            throw new DomainException('This assignment changed. Reload it before saving.');
        }
    }

    private function forOwner(array $employee): BaseBuilder
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id']);
    }
}
