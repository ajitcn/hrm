<?php

namespace App\Modules\Payroll\Models;

use App\Models\OrganizationScopedModel;

final class PayrollStatutoryPolicyModel extends OrganizationScopedModel
{
    protected $table = 'hr_payroll_statutory_policies';
    protected $allowedFields = [
        'tenant_id', 'company_id', 'branch_id', 'scheme', 'jurisdiction', 'effective_month', 'coverage',
        'source_reference', 'terms', 'employee_rate_units', 'employer_rate_units', 'wage_limit_minor', 'formula',
        'replaces_id', 'preparer_id', 'request_key', 'prepared_at', 'state',
    ];

    public function ready(): bool
    {
        return $this->db->tableExists($this->table);
    }

    public function record(array $scope, int $id): ?array
    {
        return $this->inOrganization($scope)->where('id', $id)->get(1)->getRowArray();
    }

    public function request(array $scope, int $actor, string $key): ?array
    {
        return $this->inOrganization($scope)->where(['preparer_id' => $actor, 'request_key' => $key])->get(1)->getRowArray();
    }

    public function queue(array $scope, array $filters): array
    {
        $query = $this->inOrganization($scope);
        foreach (['scheme', 'state'] as $field) {
            if ($filters[$field] !== '') {
                $query->where($field, $filters[$field]);
            }
        }
        return $query->orderBy('id', 'DESC')->get(26, ($filters['page'] - 1) * 25)->getResultArray();
    }

    public function approvalAtStart(array $scope, array $terms): ?int
    {
        $query = $this->inOrganization($scope)->select('id')->where([
            'scheme' => $terms['scheme'], 'branch_id' => $terms['branch_id'], 'effective_month' => $terms['effective_month'],
            'state' => 'approved',
        ]);
        if ($terms['scheme'] === 'tds') {
            $query->where('jurisdiction', $terms['jurisdiction']);
        }
        $row = $query->orderBy('id', 'DESC')->get(1)->getRowArray();
        return $row === null ? null : (int) $row['id'];
    }

    public function decide(array $scope, int $id, array $decision): bool
    {
        $this->inOrganization($scope)->where(['id' => $id, 'state' => 'pending'])->update($decision);
        return $this->db->affectedRows() === 1;
    }

    public function effective(array $scope, string $month, array $branches, string $state = 'approved', string $country = 'IN'): array
    {
        $query = $this->inOrganization($scope)->select('id, scheme, branch_id, effective_month, jurisdiction, coverage, source_reference, formula')
            ->where('state', $state)->where('effective_month <=', $month);
        if ($country === 'BD') {
            $query->where(['scheme' => 'tds', 'jurisdiction' => 'Bangladesh']);
        } else {
            $query->where('jurisdiction !=', 'Bangladesh');
        }
        if ($branches === []) {
            $query->where('branch_id', null);
        } else {
            $query->groupStart()->where('branch_id', null)->orWhereIn('branch_id', $branches)->groupEnd();
        }
        $versions = [];
        foreach ($query->orderBy('effective_month', 'DESC')->orderBy('id', 'DESC')->get()->getResultArray() as $policy) {
            $key = $policy['scheme'] . ':' . ($policy['branch_id'] ?? 'company');
            if (! isset($versions[$key])) {
                $versions[$key] = [
                    'id' => (int) $policy['id'], 'coverage' => $policy['coverage'], 'jurisdiction' => $policy['jurisdiction'],
                    'effective' => $policy['effective_month'], 'reference' => $policy['source_reference'],
                ];
                if ($policy['formula'] !== null) {
                    $versions[$key]['formula'] = json_decode($policy['formula'], true, flags: JSON_THROW_ON_ERROR)['formula'];
                }
            }
        }
        ksort($versions);
        return $versions;
    }
}
