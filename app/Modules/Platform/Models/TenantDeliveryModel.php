<?php

namespace App\Modules\Platform\Models;

use CodeIgniter\Model;
use DomainException;

final class TenantDeliveryModel extends Model
{
    protected $table = 'hr_tenant_delivery_profiles';

    public function current(int $tenant, bool $currentRead = false): ?array
    {
        $query = $this->db->table($this->table)->where('tenant_id', $tenant)->orderBy('revision', 'DESC')->limit(1);
        if ($currentRead && $this->db->DBDriver === 'MySQLi') {
            return $this->db->query($query->getCompiledSelect() . ' FOR UPDATE')->getRowArray();
        }
        return $query->get()->getRowArray();
    }

    public function activeSeats(int $tenant, bool $currentRead = false): int
    {
        $query = $this->db->table('hr_employees')->where(['tenant_id' => $tenant, 'active' => 1]);
        if ($currentRead && $this->db->DBDriver === 'MySQLi') {
            $row = $this->db->query($query->select('COUNT(*) AS seats')->getCompiledSelect() . ' FOR UPDATE')->getRowArray();
            return (int) $row['seats'];
        }
        return $query->countAllResults();
    }

    public function lockTenant(int $tenant): void
    {
        $tenants = $this->db->table('hr_tenants');
        $tenants->where('id', $tenant)->set('id', 'id', false)->update();
        if ($tenants->where('id', $tenant)->countAllResults() !== 1) {
            throw new DomainException('Choose an existing tenant.');
        }
    }

    public function append(array $record): void
    {
        $this->db->table($this->table)->insert($record);
    }
}
