<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateFinalPayrollRuns extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $time = ['type' => 'VARCHAR', 'constraint' => 25];
        $note = ['type' => 'VARCHAR', 'constraint' => 250];
        $tag = 'fk_fpr_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $tag . '_' . $name;
        $this->forge->addField([
            'id' => $int + ['auto_increment' => true],
            'tenant_id' => $int, 'company_id' => $int, 'calculation_id' => $int, 'draft_id' => $int,
            'month_start' => ['type' => 'DATE'],
            'active_slot' => $int + ['null' => true],
            'state' => ['type' => 'VARCHAR', 'constraint' => 12],
            'source_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'snapshot' => ['type' => 'LONGTEXT'],
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'prepared_by' => $int, 'prepared_at' => $time, 'prepare_reason' => $note,
            'decided_by' => $int + ['null' => true], 'decided_at' => $time + ['null' => true], 'decision_reason' => $note + ['null' => true],
            'published_by' => $int + ['null' => true], 'published_at' => $time + ['null' => true], 'publish_reason' => $note + ['null' => true],
            'settled_by' => $int + ['null' => true], 'settled_at' => $time + ['null' => true],
            'paid_on' => ['type' => 'DATE', 'null' => true],
            'payment_reference' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'settle_reason' => $note + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'id']);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'month_start', 'active_slot'], 'final_payroll_month');
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'prepared_by', 'request_key'], 'final_payroll_request');
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'payment_reference'], 'final_payroll_payment');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id'], fkName: $fk('company'));
        $this->forge->addForeignKey('calculation_id', 'hr_payroll_calculation_drafts', 'id', fkName: $fk('calculation'));
        $this->forge->createTable('hr_payroll_final_runs', true);

        $this->forge->addField(['tenant_id' => $int, 'company_id' => $int, 'run_id' => $int, 'employee_id' => $int]);
        $this->forge->addKey(['tenant_id', 'company_id', 'run_id', 'employee_id'], true);
        $this->forge->addKey(['tenant_id', 'company_id', 'employee_id', 'run_id'], keyName: 'final_payroll_employee');
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'run_id'], 'hr_payroll_final_runs', ['tenant_id', 'company_id', 'id'], fkName: $fk('run'));
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'employee_id'], 'hr_employees', ['tenant_id', 'company_id', 'id'], fkName: $fk('employee'));
        $this->forge->createTable('hr_payroll_final_employees', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain locked payroll runs, employee links and settlement history during application rollback.');
    }
}
