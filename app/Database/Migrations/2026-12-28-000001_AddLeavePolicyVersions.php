<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddLeavePolicyVersions extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $this->forge->addField([
            'id' => $int + ['auto_increment' => true],
            'tenant_id' => $int, 'company_id' => $int, 'policy_id' => $int,
            'effective_date' => ['type' => 'DATE'],
            'settings' => ['type' => 'TEXT'], 'actor_id' => $int,
            'created_at' => ['type' => 'VARCHAR', 'constraint' => 25],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'policy_id', 'effective_date', 'id']);
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->addForeignKey('policy_id', 'hr_org_catalog', 'id');
        $this->forge->createTable('hr_leave_policy_versions', true);
        $this->db->resetDataCache();
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve assigned leave policies and their dated history. Roll back application code only.');
    }
}
