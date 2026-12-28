<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateEmergencyCheckouts extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $stamp = ['type' => 'VARCHAR', 'constraint' => 25];
        $name = 'fk_emergency_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $this->forge->addField([
            'session_id' => $int, 'tenant_id' => $int, 'company_id' => $int, 'branch_id' => $int, 'employee_id' => $int,
            'work_date' => ['type' => 'DATE'], 'reason' => ['type' => 'VARCHAR', 'constraint' => 200], 'open_break_id' => $int + ['null' => true],
            'checked_out_at' => $stamp, 'report_due_at' => $stamp, 'report_submitted_at' => $stamp + ['null' => true],
        ]);
        $this->forge->addKey('session_id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'branch_id', 'work_date'], keyName: 'emergency_attendance_month');
        $this->forge->addKey(['tenant_id', 'company_id', 'employee_id', 'report_submitted_at'], keyName: 'emergency_employee_pending');
        $this->forge->addForeignKey('session_id', 'hr_attendance_sessions', 'id', fkName: $this->db->DBDriver === 'SQLite3' ? '' : $name);
        $this->forge->createTable('hr_emergency_checkouts', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain emergency checkout evidence when rolling back the application.');
    }
}
