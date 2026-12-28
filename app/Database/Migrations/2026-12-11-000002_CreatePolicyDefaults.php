<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreatePolicyDefaults extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $prefix = substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 12);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : 'fk_' . $prefix . '_' . $name;

        $this->forge->addField([
            'id' => $int + ['auto_increment' => true],
            'tenant_id' => $int,
            'company_id' => $int,
            'branch_id' => $int + ['null' => true],
            'kind' => ['type' => 'VARCHAR', 'constraint' => 12],
            'effective_date' => ['type' => 'DATE'],
            'settings' => ['type' => 'TEXT'],
            'created_by' => $int,
            'created_at' => ['type' => 'VARCHAR', 'constraint' => 25],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'branch_id', 'kind', 'effective_date', 'id'], keyName: 'policy_defaults_revision');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id'], fkName: $fk('policy_defaults_company'));
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'branch_id'], 'hr_branches', ['tenant_id', 'company_id', 'id'], fkName: $fk('policy_defaults_branch'));
        $this->forge->createTable('hr_policy_defaults', true);
    }

    public function down(): void
    {
        $this->forge->dropTable('hr_policy_defaults', true);
    }
}
