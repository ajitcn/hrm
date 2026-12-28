<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreatePayrollStatutoryPolicies extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $time = ['type' => 'VARCHAR', 'constraint' => 25];
        $tag = 'fk_psp_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $tag . '_' . $name;
        $this->forge->addField([
            'id' => $int + ['auto_increment' => true],
            'tenant_id' => $int,
            'company_id' => $int,
            'branch_id' => $int + ['null' => true],
            'scheme' => ['type' => 'VARCHAR', 'constraint' => 8],
            'jurisdiction' => ['type' => 'VARCHAR', 'constraint' => 80],
            'effective_month' => ['type' => 'DATE'],
            'coverage' => ['type' => 'VARCHAR', 'constraint' => 16],
            'source_reference' => ['type' => 'VARCHAR', 'constraint' => 250],
            'terms' => ['type' => 'TEXT'],
            'employee_rate_units' => $int + ['null' => true],
            'employer_rate_units' => $int + ['null' => true],
            'wage_limit_minor' => ['type' => 'BIGINT', 'null' => true],
            'replaces_id' => $int + ['null' => true],
            'preparer_id' => $int,
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'prepared_at' => $time,
            'state' => ['type' => 'VARCHAR', 'constraint' => 12],
            'decision_by' => $int + ['null' => true],
            'decision_at' => $time + ['null' => true],
            'decision_reason' => ['type' => 'VARCHAR', 'constraint' => 250, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'preparer_id', 'request_key'], 'statutory_request');
        $this->forge->addKey(['tenant_id', 'company_id', 'state', 'scheme', 'branch_id', 'effective_month', 'id'], keyName: 'statutory_effective');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id'], fkName: $fk('company'));
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'branch_id'], 'hr_branches', ['tenant_id', 'company_id', 'id'], fkName: $fk('branch'));
        $this->forge->createTable('hr_payroll_statutory_policies', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain statutory policy versions and decisions when rolling back application code.');
    }
}
