<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateOvertimeRequests extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $keys = array_keys($scope);
        $text = ['type' => 'VARCHAR', 'constraint' => 200];
        $instant = ['type' => 'VARCHAR', 'constraint' => 25];
        $prefix = 'fk_ot_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $name;
        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'branch_id' => $int, 'employee_id' => $int, 'work_date' => ['type' => 'DATE'], 'minutes' => $int,
            'recorded_minutes' => $int, 'status' => ['type' => 'VARCHAR', 'constraint' => 16], 'revision' => $int,
            'request_key' => ['type' => 'CHAR', 'constraint' => 32], 'reason' => $text, 'decided_by' => $int + ['null' => true],
            'decision_reason' => $text + ['null' => true], 'submitted_at' => $instant, 'decided_at' => $instant + ['null' => true],
            'payroll_input_id' => $int + ['null' => true], 'rate_minor' => $int + ['null' => true],
            'amount_minor' => ['type' => 'BIGINT', 'null' => true], 'currency' => ['type' => 'CHAR', 'constraint' => 3, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$keys, 'employee_id', 'work_date'], 'overtime_employee_day');
        $this->forge->addUniqueKey([...$keys, 'employee_id', 'request_key'], 'overtime_employee_request');
        $this->forge->addUniqueKey([...$keys, 'payroll_input_id'], 'overtime_payroll_source');
        $this->forge->addKey([...$keys, 'branch_id', 'status', 'work_date'], keyName: 'overtime_branch_queue');
        foreach (['employee_id' => 'hr_employees', 'branch_id' => 'hr_branches', 'payroll_input_id' => 'hr_payroll_inputs'] as $column => $target) {
            $this->forge->addForeignKey([...$keys, $column], $target, [...$keys, 'id'], fkName: $fk($column));
        }
        $this->forge->createTable('hr_overtime_requests', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain approved overtime and payroll linkage when rolling back the application.');
    }
}
