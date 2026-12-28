<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateAttendanceBreaks extends Migration
{
    public function up(): void
    {
        $integer = ['type' => 'INTEGER'];
        $timestamp = ['type' => 'VARCHAR', 'constraint' => 25];
        $key = ['type' => 'VARCHAR', 'constraint' => 32];
        $fkPrefix = 'fk_hr_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 12) . '_';
        $fkName = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $fkPrefix . $name;
        $this->forge->addField([
            'id' => $integer + ['auto_increment' => true],
            'tenant_id' => $integer,
            'company_id' => $integer,
            'employee_id' => $integer,
            'session_id' => $integer,
            'start_utc' => $timestamp,
            'end_utc' => $timestamp + ['null' => true],
            'start_key' => $key,
            'end_key' => $key + ['null' => true],
            'open_slot' => $integer + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'employee_id', 'session_id'], keyName: 'attendance_break_scope');
        $this->forge->addUniqueKey(['session_id', 'open_slot'], 'attendance_break_open');
        $this->forge->addUniqueKey(['employee_id', 'start_key'], 'attendance_break_start');
        $this->forge->addUniqueKey(['employee_id', 'end_key'], 'attendance_break_end');
        $this->forge->addForeignKey('session_id', 'hr_attendance_sessions', 'id', fkName: $fkName('break_session'));
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'employee_id'], 'hr_employees', ['tenant_id', 'company_id', 'id'],
            fkName: $fkName('break_employee'));
        $this->forge->createTable('hr_attendance_breaks', true);
    }

    public function down(): void
    {
        throw new \RuntimeException('Preserve recorded attendance breaks when rolling back application code.');
    }
}
