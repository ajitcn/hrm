<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddAttendanceReview extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $text = ['type' => 'VARCHAR', 'constraint' => 500];
        $instant = ['type' => 'VARCHAR', 'constraint' => 25];
        $nullable = ['null' => true];
        $scope = [
            'id' => $int + ['auto_increment' => true],
            'tenant_id' => $int, 'company_id' => $int, 'employee_id' => $int, 'branch_id' => $int,
            'work_date' => ['type' => 'DATE'],
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'created_at' => $instant,
        ];
        $prefix = 'fk_hr_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 12) . '_';
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . $name;

        $this->forge->addField($scope + [
            'session_id' => $int + $nullable,
            'original_out_utc' => $instant + $nullable,
            'timezone' => ['type' => 'VARCHAR', 'constraint' => 64],
            'in_utc' => $instant, 'out_utc' => $instant, 'reason' => $text,
            'status' => ['type' => 'VARCHAR', 'constraint' => 12],
            'pending_slot' => $int + $nullable, 'approved_slot' => $int + $nullable,
            'reviewer_id' => $int + $nullable, 'decided_at' => $instant + $nullable,
            'decision_reason' => $text + $nullable,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'status', 'branch_id'], keyName: 'attendance_correction_inbox');
        $this->forge->addUniqueKey(['employee_id', 'request_key'], 'attendance_correction_request');
        $this->forge->addUniqueKey(['employee_id', 'work_date', 'pending_slot'], 'attendance_correction_pending');
        $this->forge->addUniqueKey(['session_id', 'approved_slot'], 'attendance_correction_approved');
        $this->forge->addForeignKey('session_id', 'hr_attendance_sessions', 'id', fkName: $fk('correction_session'));
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'employee_id'], 'hr_employees', ['tenant_id', 'company_id', 'id'],
            fkName: $fk('correction_employee'));
        $this->forge->createTable('hr_attendance_corrections', true);

        $this->forge->addField($scope + [
            'portion' => ['type' => 'VARCHAR', 'constraint' => 12], 'reference' => $text,
            'actor_id' => $int, 'active_slot' => $int + $nullable,
            'revoked_at' => $instant + $nullable, 'revoked_by' => $int + $nullable,
            'revocation_reason' => $text + $nullable,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'work_date', 'branch_id'], keyName: 'attendance_leave_day');
        $this->forge->addUniqueKey(['employee_id', 'work_date', 'active_slot'], 'attendance_leave_active');
        $this->forge->addUniqueKey(['employee_id', 'request_key'], 'attendance_leave_request');
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'employee_id'], 'hr_employees', ['tenant_id', 'company_id', 'id'],
            fkName: $fk('attendance_leave_employee'));
        $this->forge->createTable('hr_attendance_leave_days', true);
    }

    public function down(): void
    {
        throw new \RuntimeException('Retain attendance review history and roll back only application code.');
    }
}
