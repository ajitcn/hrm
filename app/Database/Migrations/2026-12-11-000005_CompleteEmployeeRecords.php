<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CompleteEmployeeRecords extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INTEGER', 'auto_increment' => true],
            'tenant_id' => ['type' => 'INTEGER'],
            'company_id' => ['type' => 'INTEGER'],
            'owner_type' => ['type' => 'VARCHAR', 'constraint' => 16],
            'owner_id' => ['type' => 'INTEGER'],
            'kind' => ['type' => 'VARCHAR', 'constraint' => 16],
            'ciphertext' => ['type' => 'TEXT'],
            'revision' => ['type' => 'INTEGER'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'owner_type', 'owner_id', 'kind'], 'employee_private_owner_kind');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->createTable('hr_employee_sensitive_records', true);

        $this->forge->addField([
            'tenant_id' => ['type' => 'INTEGER'], 'company_id' => ['type' => 'INTEGER'], 'actor_id' => ['type' => 'INTEGER'],
            'token' => ['type' => 'CHAR', 'constraint' => 32],
            'action' => ['type' => 'VARCHAR', 'constraint' => 12],
            'completed_at' => ['type' => 'VARCHAR', 'constraint' => 25],
        ]);
        $this->forge->addKey(['tenant_id', 'company_id', 'token'], true);
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->createTable('hr_employee_bulk_actions', true);

        foreach (['hr_employee_documents', 'hr_onboarding_documents'] as $table) {
            $this->forge->addColumn($table, [
                'category_id' => ['type' => 'INTEGER', 'null' => true],
                'expires_on' => ['type' => 'DATE', 'null' => true],
                'encrypted' => ['type' => 'TINYINT', 'default' => 0],
            ]);
            $this->forge->addKey(['tenant_id', 'company_id', 'archived_at', 'expires_on'], keyName: $this->db->getPrefix() . $table . '_expiry');
            $this->forge->processIndexes($table);
        }
    }

    public function down(): void
    {
        throw new \RuntimeException('Retain employee records and document metadata when rolling back.');
    }
}
