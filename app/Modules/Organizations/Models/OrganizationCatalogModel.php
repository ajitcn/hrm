<?php

declare(strict_types=1);

namespace App\Modules\Organizations\Models;

use App\Models\OrganizationScopedModel;
use DomainException;
use RuntimeException;

final class OrganizationCatalogModel extends OrganizationScopedModel
{
    protected $table = 'hr_org_catalog';

    public function storeEntry(array $scope, string $kind, ?int $id, array $fields): int
    {
        $query = $this->inOrganization($scope);
        $values = array_intersect_key($fields, array_flip(['name', 'permissions', 'details']));
        if ($id === null) {
            if (! $this->db->table($this->table)->insert([
                'tenant_id' => $scope['tenant_id'],
                'company_id' => $scope['company_id'],
                'kind' => $kind,
            ] + $values)) {
                throw new RuntimeException('Unable to create the catalog entry.');
            }
            return (int) $this->db->insertID();
        }

        $key = ['id' => $id, 'kind' => $kind];
        if (! $query->where($key)->update($values)) {
            throw new RuntimeException('Unable to update the catalog entry.');
        }

        // MySQL reports zero changes on an identical save as well as a missing record.
        if ($this->db->affectedRows() === 0 && ! $this->inOrganization($scope)->where($key)->countAllResults()) {
            throw new DomainException('Select a record from this organization.');
        }
        return $id;
    }
}
