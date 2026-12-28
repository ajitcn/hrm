<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateHelpdesk extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $keys = array_keys($scope);
        $state = ['type' => 'VARCHAR', 'constraint' => 20];
        $time = ['type' => 'VARCHAR', 'constraint' => 25];
        $prefix = 'fk_support_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $name;
        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'branch_id' => $int, 'employee_id' => $int, 'category' => $state, 'status' => $state, 'revision' => $int,
            'subject' => ['type' => 'TEXT'], 'request_key' => ['type' => 'CHAR', 'constraint' => 32], 'updated_at' => $time,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$keys, 'id'], 'support_ticket_scope');
        $this->forge->addUniqueKey([...$keys, 'employee_id', 'request_key'], 'support_ticket_request');
        $this->forge->addKey([...$keys, 'status', 'updated_at'], keyName: 'support_ticket_queue');
        foreach (['employee_id' => 'hr_employees', 'branch_id' => 'hr_branches'] as $column => $target) {
            $this->forge->addForeignKey([...$keys, $column], $target, [...$keys, 'id'], fkName: $fk($column));
        }
        $this->forge->createTable('hr_support_tickets', true);

        $this->forge->addField($scope + [
            'ticket_id' => $int, 'revision' => $int, 'actor_id' => $int, 'sender' => $state,
            'status' => $state, 'message' => ['type' => 'TEXT'], 'recorded_at' => $time,
        ]);
        $this->forge->addKey(['ticket_id', 'revision'], true);
        $this->forge->addForeignKey([...$keys, 'ticket_id'], 'hr_support_tickets', [...$keys, 'id'], fkName: $fk('message'));
        $this->forge->createTable('hr_support_messages', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain HR helpdesk requests and replies when rolling back the application.');
    }
}
