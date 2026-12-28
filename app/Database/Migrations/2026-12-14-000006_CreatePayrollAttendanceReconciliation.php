<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreatePayrollAttendanceReconciliation extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $scopeKey = array_keys($scope);
        $note = ['type' => 'VARCHAR', 'constraint' => 250];
        $date = ['type' => 'DATE'];
        $time = ['type' => 'CHAR', 'constraint' => 20];
        $prefix = 'fk_par_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $name;

        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'draft_id' => $int, 'month_start' => $date, 'cycle' => $int, 'version' => $int,
            'active_slot' => $int + ['null' => true],
            'evidence_json' => ['type' => 'LONGTEXT'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$scopeKey, 'id'], 'payroll_attendance_sheet_scope');
        $this->forge->addUniqueKey([...$scopeKey, 'draft_id'], 'payroll_attendance_draft');
        $this->forge->addUniqueKey([...$scopeKey, 'month_start', 'active_slot'], 'payroll_attendance_month_lock');
        $this->forge->addForeignKey('draft_id', 'hr_payroll_draft_runs', 'id', fkName: $fk('draft'));
        $this->forge->addForeignKey($scopeKey, 'hr_companies', ['tenant_id', 'id'], fkName: $fk('company'));
        $this->forge->createTable('hr_payroll_attendance_sheets', true);

        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'sheet_id' => $int, 'cycle' => $int, 'candidate_key' => ['type' => 'VARCHAR', 'constraint' => 32],
            'revision' => $int, 'state' => ['type' => 'VARCHAR', 'constraint' => 16],
            'day_codes' => ['type' => 'TEXT', 'null' => true],
            'eligible_units' => $int, 'leave_units' => $int, 'absence_units' => $int, 'payable_units' => $int,
            'prepared_by' => $int, 'actor_id' => $int, 'reason' => $note, 'recorded_at' => $time,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$scopeKey, 'sheet_id', 'cycle', 'candidate_key', 'revision'], 'payroll_attendance_line_revision');
        $this->forge->addForeignKey([...$scopeKey, 'sheet_id'], 'hr_payroll_attendance_sheets', [...$scopeKey, 'id'], fkName: $fk('line'));
        $this->forge->createTable('hr_payroll_attendance_lines', true);

        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'sheet_id' => $int, 'version' => $int, 'cycle' => $int, 'actor_id' => $int, 'reason' => $note, 'recorded_at' => $time,
            'action' => ['type' => 'VARCHAR', 'constraint' => 16],
            'payload' => ['type' => 'LONGTEXT', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$scopeKey, 'sheet_id', 'version'], 'payroll_attendance_event_version');
        $this->forge->addForeignKey([...$scopeKey, 'sheet_id'], 'hr_payroll_attendance_sheets', [...$scopeKey, 'id'], fkName: $fk('event'));
        $this->forge->createTable('hr_payroll_attendance_events', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain payroll attendance evidence and roll back the application code.');
    }
}
