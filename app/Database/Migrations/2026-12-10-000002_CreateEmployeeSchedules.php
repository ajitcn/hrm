<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateEmployeeSchedules extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'tenant_id' => ['type' => 'INTEGER'],
            'company_id' => ['type' => 'INTEGER'],
            'employee_id' => ['type' => 'INTEGER'],
            'effective_date' => ['type' => 'DATE'],
            'timezone' => ['type' => 'VARCHAR', 'constraint' => 64],
            'assignments' => ['type' => 'TEXT'],
        ]);
        $this->forge->addKey(['tenant_id', 'company_id', 'employee_id', 'effective_date'], true);
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id');
        $this->forge->createTable('hr_employee_schedules', true);
    }

    public function down()
    {
        throw new \RuntimeException('Retain schedule history and roll back application code or migrate forward.');
    }
}
