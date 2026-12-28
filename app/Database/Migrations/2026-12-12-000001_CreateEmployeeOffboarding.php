<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateEmployeeOffboarding extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INTEGER', 'auto_increment' => true],
            'tenant_id' => ['type' => 'INTEGER'],
            'company_id' => ['type' => 'INTEGER'],
            'employee_id' => ['type' => 'INTEGER'],
            'resigned_on' => ['type' => 'DATE'],
            'last_working_day' => ['type' => 'DATE'],
            'clearance' => ['type' => 'SMALLINT', 'default' => 0],
            'state' => ['type' => 'VARCHAR', 'constraint' => 16],
            'settlement' => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'pending'],
            'settlement_reference' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true],
            'revision' => ['type' => 'INTEGER', 'default' => 1],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'employee_id', 'id'], keyName: $this->db->getPrefix() . 'hr_offboarding_employee');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id');
        $this->forge->createTable('hr_employee_offboarding', true);
    }

    public function down(): void
    {
        throw new \RuntimeException('Retain offboarding records when rolling back application code.');
    }
}
