<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateTenantDeliveryProfiles extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $this->forge->addField([
            'tenant_id' => $int, 'revision' => $int, 'actor_id' => $int,
            'plan_code' => ['type' => 'VARCHAR', 'constraint' => 40], 'billing_cycle' => ['type' => 'VARCHAR', 'constraint' => 12],
            'seat_limit' => $int, 'channels' => ['type' => 'TEXT'], 'reason' => ['type' => 'VARCHAR', 'constraint' => 160],
            'recorded_at' => ['type' => 'VARCHAR', 'constraint' => 25],
        ]);
        $this->forge->addKey(['tenant_id', 'revision'], true);
        $this->forge->addForeignKey('tenant_id', 'hr_tenants', 'id');
        $this->forge->createTable('hr_tenant_delivery_profiles', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain tenant delivery profiles and their revisions when rolling back the application.');
    }
}
