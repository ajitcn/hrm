<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class ExtendEmployeeRecords extends Migration
{
    public function up()
    {
        foreach (['hr_employees', 'hr_employee_onboarding'] as $table) {
            if (! $this->db->fieldExists('manager_id', $table)) {
                $this->forge->addColumn($table, ['manager_id' => ['type' => 'INTEGER', 'null' => true]]);
            }
        }
        $this->forge->addField([
            'id' => ['type' => 'INTEGER', 'auto_increment' => true],
            'tenant_id' => ['type' => 'INTEGER'],
            'company_id' => ['type' => 'INTEGER'],
            'employee_id' => ['type' => 'INTEGER'],
            'label' => ['type' => 'VARCHAR', 'constraint' => 120],
            'first_month' => ['type' => 'DATE'],
            'months' => ['type' => 'SMALLINT'],
            'amount_minor' => ['type' => 'BIGINT'],
            'currency' => ['type' => 'CHAR', 'constraint' => 3],
            'created_at' => ['type' => 'VARCHAR', 'constraint' => 30],
            'cancelled_at' => ['type' => 'VARCHAR', 'constraint' => 30, 'null' => true],
            'cancellation_reason' => ['type' => 'VARCHAR', 'constraint' => 120, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'employee_id', 'label', 'first_month']);
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id');
        $this->forge->createTable('hr_employee_deduction_plans', true);
    }

    public function down()
    {
        throw new \RuntimeException('Retain reporting assignments and deduction history when rolling back application code.');
    }
}
