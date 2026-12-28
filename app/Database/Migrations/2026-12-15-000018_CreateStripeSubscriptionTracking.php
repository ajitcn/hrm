<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateStripeSubscriptionTracking extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $time = ['type' => 'VARCHAR', 'constraint' => 25];
        $identifier = ['type' => 'VARCHAR', 'constraint' => 100];
        $status = ['type' => 'VARCHAR', 'constraint' => 24];
        $this->forge->addField([
            'tenant_id' => $int, 'live_mode' => $int, 'subscription_id' => $identifier,
            'status' => $status, 'provider_created' => ['type' => 'BIGINT', 'default' => 0],
            'linked_at' => $time, 'updated_at' => $time,
        ]);
        $this->forge->addKey(['tenant_id', 'live_mode'], true);
        $this->forge->addUniqueKey(['live_mode', 'subscription_id'], 'stripe_binding');
        $this->forge->addForeignKey('tenant_id', 'hr_tenants', 'id');
        $this->forge->createTable('hr_stripe_subscriptions', true);

        $this->forge->addField([
            'event_id' => $identifier, 'live_mode' => $int, 'tenant_id' => $int,
            'provider_created' => ['type' => 'BIGINT'], 'status' => $status, 'received_at' => $time,
        ]);
        $this->forge->addKey(['event_id', 'live_mode'], true);
        $this->forge->addKey(['tenant_id', 'live_mode', 'provider_created']);
        $this->forge->addForeignKey(['tenant_id', 'live_mode'], 'hr_stripe_subscriptions', ['tenant_id', 'live_mode']);
        $this->forge->createTable('hr_stripe_subscription_events', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain subscription tracking when rolling back the application.');
    }
}
