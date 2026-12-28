<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateWorkFromHomeRequests extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $keys = array_keys($scope);
        $note = ['type' => 'VARCHAR', 'constraint' => 200];
        $instant = ['type' => 'VARCHAR', 'constraint' => 25];
        $prefix = 'fk_wfh_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $name;
        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'branch_id' => $int, 'employee_id' => $int, 'work_date' => ['type' => 'DATE'],
            'portion' => ['type' => 'VARCHAR', 'constraint' => 12], 'units' => $int, 'policy_limit' => $int,
            'status' => ['type' => 'VARCHAR', 'constraint' => 12], 'active_slot' => $int + ['null' => true],
            'reason' => $note, 'decision_reason' => $note + ['null' => true], 'reviewer_id' => $int + ['null' => true],
            'request_key' => ['type' => 'CHAR', 'constraint' => 32], 'requested_at' => $instant, 'decided_at' => $instant + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$keys, 'employee_id', 'work_date', 'active_slot'], 'wfh_employee_date');
        $this->forge->addUniqueKey([...$keys, 'employee_id', 'request_key'], 'wfh_employee_request');
        $this->forge->addKey([...$keys, 'branch_id', 'status', 'work_date'], keyName: 'wfh_branch_queue');
        foreach (['employee_id' => 'hr_employees', 'branch_id' => 'hr_branches'] as $column => $target) {
            $this->forge->addForeignKey([...$keys, $column], $target, [...$keys, 'id'], fkName: $fk($column));
        }
        $this->forge->createTable('hr_wfh_requests', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain work-from-home requests and approval history when rolling back the application.');
    }
}
