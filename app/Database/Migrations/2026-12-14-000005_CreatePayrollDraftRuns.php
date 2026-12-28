<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreatePayrollDraftRuns extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $prefix = 'fk_pdr_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);

        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'month_start' => ['type' => 'DATE'],
            'revision' => $int,
            'prepared_by' => $int,
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'source_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'snapshot' => ['type' => 'LONGTEXT'],
            'reason' => ['type' => 'VARCHAR', 'constraint' => 250],
            'recorded_at' => ['type' => 'CHAR', 'constraint' => 20],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'month_start', 'revision'], 'payroll_draft_revision');
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'prepared_by', 'request_key'], 'payroll_draft_request');
        $this->forge->addForeignKey(
            array_keys($scope), 'hr_companies', ['tenant_id', 'id'], fkName: $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_company',
        );
        $this->forge->createTable('hr_payroll_draft_runs', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain captured payroll drafts and roll back the application code.');
    }
}
