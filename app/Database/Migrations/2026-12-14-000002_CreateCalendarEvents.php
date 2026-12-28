<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateCalendarEvents extends Migration
{
    public function up(): void
    {
        $integer = ['type' => 'INTEGER'];
        $instant = ['type' => 'VARCHAR', 'constraint' => 25];
        $prefix = 'fk_calendar_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $name;
        $this->forge->addField([
            'id' => $integer + ['auto_increment' => true], 'tenant_id' => $integer, 'company_id' => $integer,
            'branch_id' => $integer + ['null' => true], 'event_date' => ['type' => 'DATE'],
            'name' => ['type' => 'VARCHAR', 'constraint' => 100], 'description' => ['type' => 'TEXT'],
            'revision' => $integer + ['default' => 1], 'created_by' => $integer, 'created_at' => $instant,
            'request_key' => ['type' => 'CHAR', 'constraint' => 32], 'archived_at' => $instant + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'archived_at', 'event_date'], keyName: 'calendar_event_dates');
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'created_by', 'request_key'], 'calendar_event_request');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id'], fkName: $fk('company'));
        $this->forge->addForeignKey(
            ['tenant_id', 'company_id', 'branch_id'], 'hr_branches', ['tenant_id', 'company_id', 'id'], fkName: $fk('branch'),
        );
        $this->forge->createTable('hr_leave_calendar_events', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain calendar event history when rolling back the application.');
    }
}
