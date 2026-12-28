<?php

namespace App\Modules\Cases\Models;

use App\Models\OrganizationScopedModel;

final class CaseEvidenceModel extends OrganizationScopedModel
{
    protected $table = 'hr_confidential_case_files';
    protected $allowedFields = ['tenant_id', 'company_id', 'case_id', 'uploaded_by', 'uploaded_at', 'contents'];

    public function metadata(array $case): array
    {
        return $this->inOrganization($case)->select('id, uploaded_at')->where('case_id', $case['id'])->orderBy('id')->get()->getResultArray();
    }

    public function contents(array $case, int $id): ?string
    {
        return $this->inOrganization($case)->select('contents')->where(['id' => $id, 'case_id' => $case['id']])->get()->getRowArray()['contents'] ?? null;
    }

    public function add(array $case, array $file): int
    {
        return (int) $this->insert(['tenant_id' => $case['tenant_id'], 'company_id' => $case['company_id'], 'case_id' => $case['id']] + $file);
    }
}
