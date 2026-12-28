<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreatePayrollStatutoryReconciliation extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $time = ['type' => 'VARCHAR', 'constraint' => 25];
        $reason = ['type' => 'VARCHAR', 'constraint' => 250];
        $tag = 'fk_psr_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $tag . '_' . $name;
        $this->forge->addField([
            'id' => $int + ['auto_increment' => true],
            'tenant_id' => $int,
            'company_id' => $int,
            'employee_id' => $int,
            'calculation_id' => $int,
            'revision' => $int,
            'state' => ['type' => 'VARCHAR', 'constraint' => 12],
            'amounts' => ['type' => 'TEXT'],
            'source_reference' => $reason,
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'preparer_id' => $int,
            'prepared_at' => $time,
            'decision_by' => $int + ['null' => true],
            'decision_at' => $time + ['null' => true],
            'decision_reason' => $reason + ['null' => true],
            'voided_by' => $int + ['null' => true],
            'voided_at' => $time + ['null' => true],
            'void_reason' => $reason + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'calculation_id', 'employee_id', 'revision'], 'statutory_review_revision');
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'calculation_id', 'preparer_id', 'request_key'], 'statutory_review_request');
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'employee_id'], 'hr_employees', ['tenant_id', 'company_id', 'id'], fkName: $fk('employee'));
        $this->forge->addForeignKey('calculation_id', 'hr_payroll_calculation_drafts', 'id', fkName: $fk('calculation'));
        $this->forge->createTable('hr_payroll_statutory_reconciliations', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain statutory reconciliation evidence and decisions during application rollback.');
    }
}
