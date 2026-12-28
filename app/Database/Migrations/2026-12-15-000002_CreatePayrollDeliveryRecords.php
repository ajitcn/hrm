<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreatePayrollDeliveryRecords extends Migration
{
    public function up(): void
    {
        $id = ['type' => 'INTEGER'];
        $when = ['type' => 'VARCHAR', 'constraint' => 25];
        $text = ['type' => 'VARCHAR', 'constraint' => 200];
        $scope = ['id' => $id + ['auto_increment' => true], 'tenant_id' => $id, 'company_id' => $id];
        $this->forge->addField($scope + [
            'name' => $text, 'reference' => $text, 'layout' => ['type' => 'MEDIUMTEXT'],
            'state' => ['type' => 'VARCHAR', 'constraint' => 12], 'prepared_by' => $id, 'prepared_at' => $when,
            'reviewed_by' => $id + ['null' => true], 'reviewed_at' => $when + ['null' => true], 'decision_reason' => $text + ['null' => true],
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'prepared_by', 'request_key'], 'payroll_bank_layout_request');
        $this->forge->createTable('hr_payroll_bank_layouts', true);

        $this->forge->addField($scope + [
            'run_id' => $id, 'layout_id' => $id, 'generated_by' => $id, 'generated_at' => $when,
            'filename' => $text, 'ciphertext' => ['type' => 'LONGTEXT'],
            'active_slot' => $id + ['null' => true], 'revision' => $id,
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'voided_by' => $id + ['null' => true], 'voided_at' => $when + ['null' => true], 'void_reason' => $text + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'run_id', 'active_slot'], 'payroll_bank_file_run');
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'run_id', 'revision'], 'payroll_bank_file_revision');
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'run_id', 'request_key'], 'payroll_bank_file_request');
        $this->forge->createTable('hr_payroll_bank_files', true);

        $this->forge->addField($scope + [
            'report_key' => ['type' => 'VARCHAR', 'constraint' => 50],
            'report_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'state' => ['type' => 'VARCHAR', 'constraint' => 12],
            'reference' => $text, 'note' => $text, 'actor_id' => $id, 'recorded_at' => $when,
            'previous_id' => $id + ['default' => 0],
            'ciphertext' => ['type' => 'LONGTEXT', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'report_key', 'previous_id'], 'payroll_filing_revision');
        $this->forge->createTable('hr_payroll_filing_events', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain payroll delivery evidence during rollback.');
    }
}
