<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddEmployeeSalaryDetails extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INTEGER', 'auto_increment' => true],
            'tenant_id' => ['type' => 'INTEGER'],
            'company_id' => ['type' => 'INTEGER'],
            'employee_id' => ['type' => 'INTEGER'],
            'effective_month' => ['type' => 'DATE'],
            'monthly_minor' => ['type' => 'BIGINT'],
            'currency' => ['type' => 'CHAR', 'constraint' => 3],
            'created_at' => ['type' => 'VARCHAR', 'constraint' => 30],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'employee_id', 'effective_month'], 'hr_salary_employee_month');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id');
        $this->forge->createTable('hr_employee_salary_details', true);

        if (! $this->db->fieldExists('salary_basis_minor', 'hr_employee_deduction_plans')) {
            $this->forge->addColumn('hr_employee_deduction_plans', [
                'salary_basis_minor' => ['type' => 'BIGINT', 'null' => true],
            ]);
        }
    }

    public function down(): void
    {
        throw new \RuntimeException('Keep salary history and deduction snapshots when rolling back application code.');
    }
}
