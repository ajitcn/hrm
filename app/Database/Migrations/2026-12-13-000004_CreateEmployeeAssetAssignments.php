<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateEmployeeAssetAssignments extends Migration
{
    public function up(): void
    {
        $id = ['type' => 'INTEGER'];
        $tag = ['type' => 'VARCHAR', 'constraint' => 40];
        $instant = ['type' => 'VARCHAR', 'constraint' => 25];
        $reason = ['type' => 'VARCHAR', 'constraint' => 200];
        $this->forge->addField([
            'id' => $id + ['auto_increment' => true],
            'tenant_id' => $id, 'company_id' => $id, 'employee_id' => $id,
            'asset_tag' => $tag, 'active_tag' => $tag + ['null' => true],
            'asset_name' => ['type' => 'VARCHAR', 'constraint' => 100],
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'assigned_by' => $id, 'assigned_at' => $instant, 'assigned_on' => ['type' => 'DATE'],
            'assignment_reason' => $reason,
            'returned_by' => $id + ['null' => true], 'returned_at' => $instant + ['null' => true],
            'returned_on' => ['type' => 'DATE', 'null' => true], 'return_reason' => $reason + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'employee_id', 'returned_at'], keyName: 'employee_assets_custody');
        // NULL releases the unique custody slot while retaining every previous assignment.
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'active_tag'], 'employee_assets_current_tag');
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'employee_id', 'request_key'], 'employee_assets_request');
        $prefixKey = substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 12);
        $this->forge->addForeignKey(
            ['tenant_id', 'company_id', 'employee_id'], 'hr_employees', ['tenant_id', 'company_id', 'id'],
            fkName: $this->db->DBDriver === 'SQLite3' ? '' : "fk_hr_{$prefixKey}_asset_employee",
        );
        $this->forge->createTable('hr_employee_assets', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain employee asset custody history and roll back application code or migrate forward.');
    }
}
