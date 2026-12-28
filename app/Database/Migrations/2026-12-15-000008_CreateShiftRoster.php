<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateShiftRoster extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $keys = array_keys($scope);
        $date = ['type' => 'DATE'];
        $prefix = 'fk_roster_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $key): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $key;
        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'employee_id' => $int, 'branch_id' => $int, 'work_date' => $date,
            'shift_snapshot' => ['type' => 'TEXT', 'null' => true], 'revision' => $int,
            'actor_id' => $int, 'recorded_at' => ['type' => 'VARCHAR', 'constraint' => 25],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$keys, 'employee_id', 'branch_id', 'work_date', 'revision'], 'roster_day_revision');
        $this->forge->addKey([...$keys, 'branch_id', 'work_date'], keyName: 'roster_week');
        foreach (['employee_id' => 'hr_employees', 'branch_id' => 'hr_branches'] as $column => $target) {
            $this->forge->addForeignKey([...$keys, $column], $target, [...$keys, 'id'], fkName: $fk($column));
        }
        $this->forge->createTable('hr_shift_roster', true);

        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'employee_id' => $int, 'partner_id' => $int, 'branch_id' => $int, 'work_date' => $date,
            'from_shift' => ['type' => 'TEXT'], 'to_shift' => ['type' => 'TEXT'], 'forward_revision' => $int, 'partner_revision' => $int,
            'reason' => ['type' => 'VARCHAR', 'constraint' => 160], 'decision_reason' => ['type' => 'VARCHAR', 'constraint' => 160, 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 16], 'opened_at' => ['type' => 'VARCHAR', 'constraint' => 25],
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$keys, 'employee_id', 'request_key'], 'shift_swap_request');
        $this->forge->addKey([...$keys, 'branch_id', 'status', 'work_date'], keyName: 'shift_swap_queue');
        foreach (['employee_id' => 'hr_employees', 'partner_id' => 'hr_employees', 'branch_id' => 'hr_branches'] as $column => $target) {
            $this->forge->addForeignKey([...$keys, $column], $target, [...$keys, 'id'], fkName: $fk('swap_' . $column));
        }
        $this->forge->createTable('hr_shift_swap_requests', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain roster and swap history when rolling back the application.');
    }
}
