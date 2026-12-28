<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateEmployeeAdvanceRecords extends Migration
{
    public function up(): void
    {
        $id = ['type' => 'INTEGER'];
        $instant = ['type' => 'VARCHAR', 'constraint' => 25];
        $this->forge->addField([
            'id' => $id + ['auto_increment' => true],
            'tenant_id' => $id, 'company_id' => $id, 'employee_id' => $id,
            'reference' => ['type' => 'VARCHAR', 'constraint' => 80],
            'revision' => $id,
            'paid_on' => ['type' => 'DATE'],
            'amount_minor' => ['type' => 'BIGINT'],
            'currency' => ['type' => 'CHAR', 'constraint' => 3],
            'reason' => ['type' => 'VARCHAR', 'constraint' => 200],
            'recorded_by' => $id, 'created_at' => $instant,
            'voided_by' => $id + ['null' => true], 'voided_at' => $instant + ['null' => true],
            'void_reason' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'employee_id', 'reference', 'revision'], 'employee_advance_reference');
        $prefixKey = substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 12);
        $foreignKey = $this->db->DBDriver === 'SQLite3' ? '' : "fk_hr_{$prefixKey}_advance_employee";
        $this->forge->addForeignKey(
            ['tenant_id', 'company_id', 'employee_id'],
            'hr_employees',
            ['tenant_id', 'company_id', 'id'],
            fkName: $foreignKey,
        );
        $this->forge->createTable('hr_employee_advances', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain advance payment evidence and roll back the application code or migrate forward.');
    }
}
