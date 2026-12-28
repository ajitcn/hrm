<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateOneTimePayrollInputs extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $scopeKey = array_keys($scope);
        $instant = ['type' => 'CHAR', 'constraint' => 20];
        $text = ['type' => 'VARCHAR', 'constraint' => 250];
        $snapshot = [
            'revision' => $int,
            'month_start' => ['type' => 'DATE'],
            'category' => ['type' => 'VARCHAR', 'constraint' => 20],
            'amount_minor' => ['type' => 'BIGINT'],
            'currency' => ['type' => 'CHAR', 'constraint' => 3],
            'state' => ['type' => 'VARCHAR', 'constraint' => 16],
            'input_reason' => $text,
        ];
        $prefix = 'fk_pi_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $name;

        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + $snapshot + [
            'employee_id' => $int,
            'branch_id' => $int,
            'reference' => ['type' => 'VARCHAR', 'constraint' => 60],
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'preparer_id' => $int,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$scopeKey, 'id'], 'payroll_input_scope');
        $this->forge->addUniqueKey([...$scopeKey, 'employee_id', 'reference'], 'payroll_input_reference');
        $this->forge->addUniqueKey([...$scopeKey, 'preparer_id', 'request_key'], 'payroll_input_request');
        $this->forge->addKey([...$scopeKey, 'month_start', 'state', 'branch_id'], keyName: 'payroll_input_queue');
        $this->forge->addForeignKey([...$scopeKey, 'employee_id'], 'hr_employees', [...$scopeKey, 'id'], fkName: $fk('employee'));
        $this->forge->addForeignKey([...$scopeKey, 'branch_id'], 'hr_branches', [...$scopeKey, 'id'], fkName: $fk('branch'));
        $this->forge->createTable('hr_payroll_inputs', true);

        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + $snapshot + [
            'input_id' => $int,
            'action' => ['type' => 'VARCHAR', 'constraint' => 16],
            'actor_id' => $int,
            'action_reason' => $text + ['null' => true],
            'recorded_at' => $instant,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$scopeKey, 'input_id', 'revision'], 'payroll_input_event_revision');
        $this->forge->addForeignKey([...$scopeKey, 'input_id'], 'hr_payroll_inputs', [...$scopeKey, 'id'], fkName: $fk('event'));
        $this->forge->createTable('hr_payroll_input_events', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain payroll input evidence and roll back the application code.');
    }
}
