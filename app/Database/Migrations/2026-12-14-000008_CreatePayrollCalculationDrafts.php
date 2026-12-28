<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreatePayrollCalculationDrafts extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $prefix = 'fk_pcd_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $name;

        $this->forge->addField([
            'id' => $int + ['auto_increment' => true],
            'tenant_id' => $int,
            'company_id' => $int,
            'draft_id' => $int,
            'attendance_event_id' => $int,
            'formula_version' => ['type' => 'VARCHAR', 'constraint' => 32],
            'source_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'snapshot' => ['type' => 'LONGTEXT'],
            'prepared_by' => $int,
            'reason' => ['type' => 'VARCHAR', 'constraint' => 250],
            'recorded_at' => ['type' => 'CHAR', 'constraint' => 20],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'draft_id', 'attendance_event_id', 'formula_version'], 'payroll_draft_calculation_source');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id'], fkName: $fk('company'));
        $this->forge->addForeignKey('draft_id', 'hr_payroll_draft_runs', 'id', fkName: $fk('draft'));
        $this->forge->addForeignKey('attendance_event_id', 'hr_payroll_attendance_events', 'id', fkName: $fk('attendance'));
        $this->forge->createTable('hr_payroll_calculation_drafts', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain payroll calculation drafts when rolling back the application.');
    }
}
