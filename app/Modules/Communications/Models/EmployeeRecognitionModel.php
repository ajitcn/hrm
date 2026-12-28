<?php

namespace App\Modules\Communications\Models;

use App\Models\OrganizationScopedModel;

final class EmployeeRecognitionModel extends OrganizationScopedModel
{
    protected $table = 'hr_employee_milestone_preferences';

    public function preferences(array $employee): array
    {
        return $this->inOrganization($employee)->where('employee_id', $employee['id'])->get()->getRowArray()
            ?? ['birthday' => 0, 'anniversary' => 0];
    }

    public function setPreferences(array $employee, array $settings): void
    {
        $this->db->table($this->table)->upsert($this->scope($employee) + ['employee_id' => $employee['id']] + $settings);
    }

    public function colleagues(array $employee, ?int $recipient = null): array
    {
        $table = $this->table;
        $query = $this->db->table('hr_employees e')->select('e.id, e.name, p.birthday, p.anniversary')
            ->select('CASE WHEN p.birthday = 1 OR p.anniversary = 1 THEN e.onboarding_profile ELSE NULL END AS onboarding_profile', false)
            ->join("$table p", 'p.employee_id = e.id AND p.company_id = e.company_id AND p.tenant_id = e.tenant_id', 'left')
            ->where(['e.tenant_id' => $employee['tenant_id'], 'e.company_id' => $employee['company_id'],
                'e.branch_id' => $employee['branch_id'], 'e.active' => 1, 'e.id !=' => $employee['id']])
            ->orderBy('e.name')->orderBy('e.id');
        if ($recipient !== null) {
            $query->where('e.id', $recipient);
        }
        return $query->get()->getResultArray();
    }

    public function received(array $employee): array
    {
        return $this->db->table('hr_employee_thanks t')->select('t.kind, t.posted_on, e.name')
            ->join('hr_employees e', 'e.id = t.sender_id AND e.company_id = t.company_id AND e.tenant_id = t.tenant_id')
            ->where(['t.tenant_id' => $employee['tenant_id'], 't.company_id' => $employee['company_id'], 't.recipient_id' => $employee['id']])
            ->orderBy('t.id', 'DESC')->get(25)->getResultArray();
    }

    public function send(array $employee, int $recipient, string $kind, string $date, string $utc): void
    {
        $this->db->table('hr_employee_thanks')->ignore(true)->insert($this->scope($employee) + [
            'sender_id' => $employee['id'], 'recipient_id' => $recipient, 'kind' => $kind, 'posted_on' => $date, 'posted_at' => $utc,
        ]);
    }

    private function scope(array $employee): array
    {
        return ['tenant_id' => $employee['tenant_id'], 'company_id' => $employee['company_id']];
    }
}
