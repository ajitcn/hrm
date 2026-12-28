<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateAnnouncements extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $keys = array_keys($scope);
        $instant = ['type' => 'VARCHAR', 'constraint' => 25];
        $prefix = 'fk_notice_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $name;
        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'branch_id' => $int + ['null' => true], 'department_id' => $int + ['null' => true],
            'title' => ['type' => 'VARCHAR', 'constraint' => 120], 'message' => ['type' => 'TEXT'],
            'publish_at' => $instant, 'archive_at' => $instant + ['null' => true],
            'actor_id' => $int, 'request_key' => ['type' => 'CHAR', 'constraint' => 32],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$keys, 'id'], 'notice_scope');
        $this->forge->addUniqueKey([...$keys, 'actor_id', 'request_key'], 'notice_request');
        $this->forge->addKey([...$keys, 'publish_at'], keyName: 'notice_schedule');
        $this->forge->addForeignKey([...$keys, 'branch_id'], 'hr_branches', [...$keys, 'id'], fkName: $fk('branch'));
        $this->forge->createTable('hr_announcements', true);

        $this->forge->addField($scope + ['announcement_id' => $int, 'employee_id' => $int, 'read_at' => $instant]);
        $this->forge->addKey(['announcement_id', 'employee_id'], true);
        $this->forge->addKey([...$keys, 'employee_id'], keyName: 'notice_employee_reads');
        $this->forge->addForeignKey([...$keys, 'announcement_id'], 'hr_announcements', [...$keys, 'id'], fkName: $fk('announcement'));
        $this->forge->addForeignKey([...$keys, 'employee_id'], 'hr_employees', [...$keys, 'id'], fkName: $fk('employee'));
        $this->forge->createTable('hr_announcement_reads', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain announcements and acknowledgement history when rolling back the application.');
    }
}
