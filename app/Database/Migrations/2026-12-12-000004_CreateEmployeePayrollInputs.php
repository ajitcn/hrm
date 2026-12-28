<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateEmployeePayrollInputs extends Migration
{
    public function up(): void
    {
        $owner = [
            'id' => ['type' => 'INTEGER', 'auto_increment' => true],
            'tenant_id' => ['type' => 'INTEGER'], 'company_id' => ['type' => 'INTEGER'],
            'employee_id' => ['type' => 'INTEGER'], 'effective_month' => ['type' => 'DATE'],
        ];
        $this->forge->addField($owner + [
            'salary_id' => ['type' => 'INTEGER'], 'components' => ['type' => 'TEXT'],
            'annual_ctc_minor' => ['type' => 'BIGINT', 'null' => true],
            'applicability' => ['type' => 'TEXT'],
            'created_at' => ['type' => 'VARCHAR', 'constraint' => 25],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'employee_id', 'effective_month'], 'employee_payroll_profile_month');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id');
        $this->forge->addForeignKey('salary_id', 'hr_employee_salary_details', 'id');
        $this->forge->createTable('hr_employee_payroll_profiles', true);

        $this->forge->addField($owner + [
            'ciphertext' => ['type' => 'LONGTEXT'], 'reference' => ['type' => 'VARCHAR', 'constraint' => 80],
            'version' => ['type' => 'INTEGER'], 'state' => ['type' => 'VARCHAR', 'constraint' => 16],
            'preparer_id' => ['type' => 'INTEGER'], 'reviewer_id' => ['type' => 'INTEGER', 'null' => true],
            'created_at' => ['type' => 'VARCHAR', 'constraint' => 25],
            'reviewed_at' => ['type' => 'VARCHAR', 'constraint' => 25, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'employee_id', 'effective_month', 'version'], 'employee_payslip_version');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id');
        $this->forge->createTable('hr_employee_payslips', true);
    }

    public function down(): void
    {
        throw new \RuntimeException('Retain employee payroll and payslip evidence when rolling back.');
    }
}
