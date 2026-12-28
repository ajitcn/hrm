<?php

namespace App\Modules\Platform\Services;

use App\Modules\Platform\Models\TenantDeliveryModel;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class TenantEntitlements
{
    public const MODULES = ['work' => 'Tasks, projects and timesheets', 'duties' => 'Field duties',
        'expenses' => 'Expense claims', 'training' => 'Training and qualifications'];

    public function __construct(private BaseConnection $db)
    {
    }

    public function ready(): bool
    {
        return $this->db->tableExists('hr_tenant_delivery_profiles')
            && $this->db->fieldExists('enforce_plan', 'hr_tenant_delivery_profiles');
    }

    public function modules(?array $profile): array
    {
        if (empty($profile['enforce_plan'])) {
            return array_keys(self::MODULES);
        }
        $modules = json_decode($profile['plan_modules'] ?? '[]', true);
        return is_array($modules) ? array_values(array_intersect(array_keys(self::MODULES), $modules)) : [];
    }

    public function availableModules(int $tenant): array
    {
        return $this->modules($this->ready() ? (new TenantDeliveryModel($this->db))->current($tenant) : null);
    }

    public function requireSeat(int $tenant): void
    {
        if (! $this->ready()) {
            return;
        }
        // All seat-increasing writes acquire the tenant lock before company and employee locks.
        $model = new TenantDeliveryModel($this->db);
        $model->lockTenant($tenant);
        $profile = $model->current($tenant, true);
        $limit = (int) ($profile['seat_limit'] ?? 0);
        if (! empty($profile['enforce_plan']) && $limit > 0 && $model->activeSeats($tenant, true) >= $limit) {
            throw new DomainException('This tenant has reached its active employee limit. Contact your platform administrator.');
        }
    }
}
