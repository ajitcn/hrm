<?php

namespace App\Modules\Platform\Models;

use CodeIgniter\Model;

final class StripeSubscriptionModel extends Model
{
    protected $table = 'hr_stripe_subscriptions';

    public function current(int $tenant, bool $live): ?array
    {
        return $this->db->table($this->table)->where(['tenant_id' => $tenant, 'live_mode' => (int) $live])->get()->getRowArray();
    }

    public function byProvider(string $subscription, bool $live): ?array
    {
        return $this->db->table($this->table)->where(['subscription_id' => $subscription, 'live_mode' => (int) $live])->get()->getRowArray();
    }

    public function link(array $values): void
    {
        $this->db->table($this->table)->insert($values);
    }

    public function hasEvent(int $tenant, bool $live, string $id): bool
    {
        return $this->db->table('hr_stripe_subscription_events')
            ->where(['tenant_id' => $tenant, 'live_mode' => (int) $live, 'event_id' => $id])->countAllResults() > 0;
    }

    public function appendEvent(array $event): void
    {
        $this->db->table('hr_stripe_subscription_events')->insert($event);
    }

    public function updateStatus(int $tenant, bool $live, array $values): void
    {
        $this->db->table($this->table)->where(['tenant_id' => $tenant, 'live_mode' => (int) $live])->update($values);
    }
}
