<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateSalaryLoans extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $keys = array_keys($scope);
        $minor = ['type' => 'BIGINT'];
        $date = ['type' => 'DATE'];
        $prefix = 'fk_loan_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $key): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $key;
        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'employee_id' => $int, 'branch_id' => $int, 'disbursed_on' => $date,
            'principal_minor' => $minor, 'recoverable_minor' => $minor, 'regular_minor' => $minor, 'starts_month' => $date,
            'currency' => ['type' => 'CHAR', 'constraint' => 3], 'reference' => ['type' => 'VARCHAR', 'constraint' => 60],
            'reason' => ['type' => 'VARCHAR', 'constraint' => 160], 'recorded_by' => $int,
            'recorded_at' => ['type' => 'VARCHAR', 'constraint' => 25],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$keys, 'id'], 'salary_loan_scope');
        $this->forge->addUniqueKey([...$keys, 'employee_id', 'reference'], 'salary_loan_terms_reference');
        $this->forge->addForeignKey([...$keys, 'employee_id'], 'hr_employees', [...$keys, 'id'], fkName: $fk('employee'));
        $this->forge->addForeignKey([...$keys, 'branch_id'], 'hr_branches', [...$keys, 'id'], fkName: $fk('branch'));
        $this->forge->createTable('hr_salary_loans', true);

        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'loan_id' => $int, 'due_month' => $date, 'amount_minor' => $minor, 'payroll_input_id' => $int + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$keys, 'loan_id', 'due_month'], 'salary_loan_installment_due');
        $this->forge->addUniqueKey([...$keys, 'payroll_input_id'], 'salary_loan_installment_source');
        $this->forge->addForeignKey([...$keys, 'loan_id'], 'hr_salary_loans', [...$keys, 'id'], fkName: $fk('contract'));
        $this->forge->addForeignKey([...$keys, 'payroll_input_id'], 'hr_payroll_inputs', [...$keys, 'id'], fkName: $fk('input'));
        $this->forge->createTable('hr_salary_loan_installments', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain loan terms and payroll recovery links when rolling back the application.');
    }
}
