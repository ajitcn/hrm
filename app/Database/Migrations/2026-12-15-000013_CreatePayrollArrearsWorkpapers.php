<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreatePayrollArrearsWorkpapers extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $keys = array_keys($scope);
        $prefix = 'fk_arrears_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $key): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $key;
        $this->forge->addField($scope + [
            'input_id' => $int, 'run_id' => $int, 'employee_id' => $int, 'payload' => ['type' => 'TEXT'],
            'approved_reference' => ['type' => 'VARCHAR', 'constraint' => 80],
            'currency' => ['type' => 'CHAR', 'constraint' => 3], 'amount_minor' => ['type' => 'BIGINT'],
            'actor_id' => $int, 'recorded_at' => ['type' => 'VARCHAR', 'constraint' => 25],
        ]);
        $this->forge->addKey('input_id', true);
        $this->forge->addUniqueKey([...$keys, 'run_id', 'employee_id'], 'arrears_employee_run');
        foreach (['input_id' => 'hr_payroll_inputs', 'run_id' => 'hr_payroll_final_runs', 'employee_id' => 'hr_employees'] as $column => $target) {
            $this->forge->addForeignKey([...$keys, $column], $target, [...$keys, 'id'], fkName: $fk($column));
        }
        $this->forge->createTable('hr_payroll_arrears_workpapers', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain payroll arrears and the linked approval evidence when rolling back the application.');
    }
}
