<?php

namespace App\Models;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Model;
use DomainException;

abstract class OrganizationScopedModel extends Model
{
    protected function inBranches(BaseBuilder $query, ?array $branches, string $field = 'branch_id'): BaseBuilder
    {
        if ($branches === null) {
            return $query;
        }
        return $branches === [] ? $query->where('1 = 0', null, false) : $query->whereIn($field, $branches);
    }

    protected function inOrganization(array $scope): BaseBuilder
    {
        if ((int) ($scope['tenant_id'] ?? 0) < 1 || (int) ($scope['company_id'] ?? 0) < 1) {
            throw new DomainException('An authorized organization is required.');
        }
        return $this->db->table($this->table)->where([
            $this->table . '.tenant_id' => $scope['tenant_id'],
            $this->table . '.company_id' => $scope['company_id'],
        ]);
    }
}
