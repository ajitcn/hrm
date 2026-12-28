<?php

namespace App\Modules\Cases\Models;

use App\Models\OrganizationScopedModel;

final class CaseEventModel extends OrganizationScopedModel
{
    protected $table = 'hr_confidential_case_events';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'case_id', 'actor_id', 'occurred_at', 'kind', 'previous_status', 'next_status',
        'previous_assignee', 'next_assignee', 'evidence_id', 'shared', 'note',
    ];

    public function history(array $case, string $audience): array
    {
        $query = $this->inOrganization($case)->where('case_id', $case['id'])->orderBy('id', 'ASC');
        return match ($audience) {
            'employee' => $query->select('kind, occurred_at, next_status')->select('CASE WHEN shared = 1 THEN note ELSE NULL END AS note', false)
                ->groupStart()->where('shared', 1)->orWhere('kind', 'routed')->groupEnd()->get()->getResultArray(),
            'routing' => $query->select('kind, occurred_at, actor_id, previous_assignee, next_assignee')
                ->where('kind', 'routed')->get()->getResultArray(),
            'review' => $query->get()->getResultArray(),
            default => [],
        };
    }

    public function append(array $case, array $event): void
    {
        $this->insert(['tenant_id' => $case['tenant_id'], 'company_id' => $case['company_id'], 'case_id' => $case['id']] + $event);
    }
}
