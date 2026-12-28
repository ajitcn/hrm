<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreatePayrollDeductionPlanInputs extends Migration
{
    public function up(): void
    {
        $integer = ['type' => 'INTEGER'];
        $scope = ['tenant_id', 'company_id'];
        $prefix = 'fk_plan_input_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $name;
        $this->forge->addField([
            'input_id' => $integer, 'plan_id' => $integer, 'tenant_id' => $integer,
            'company_id' => $integer, 'employee_id' => $integer,
            'month_start' => ['type' => 'DATE'],
            'authorization_reference' => ['type' => 'VARCHAR', 'constraint' => 80],
        ]);
        $this->forge->addKey('input_id', true);
        $this->forge->addUniqueKey([...$scope, 'plan_id', 'month_start'], 'payroll_plan_input_month');
        $this->forge->addKey([...$scope, 'employee_id'], keyName: 'payroll_plan_input_employee');
        $this->forge->addForeignKey([...$scope, 'input_id'], 'hr_payroll_inputs', [...$scope, 'id'], fkName: $fk('input'));
        $this->forge->addForeignKey([...$scope, 'employee_id'], 'hr_employees', [...$scope, 'id'], fkName: $fk('employee'));
        $this->forge->addForeignKey('plan_id', 'hr_employee_deduction_plans', 'id', fkName: $fk('plan'));
        if (! $this->forge->createTable('hr_payroll_deduction_plan_inputs', true)) {
            throw new RuntimeException('Could not create payroll deduction plan links.');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain payroll deduction plan links and approval history during application rollback.');
    }
}
