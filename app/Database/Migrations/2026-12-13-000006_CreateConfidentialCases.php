<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateConfidentialCases extends Migration
{
    public function up(): void
    {
        $id = ['type' => 'INTEGER'];
        $instant = ['type' => 'VARCHAR', 'constraint' => 25];
        $status = ['type' => 'VARCHAR', 'constraint' => 24];
        $key = 'fk_hr_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 12);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : "{$key}_{$name}";

        $this->forge->addField([
            'id' => $id + ['auto_increment' => true], 'tenant_id' => $id, 'company_id' => $id,
            'employee_id' => $id, 'branch_id' => $id, 'assignee_id' => $id + ['null' => true],
            'status' => $status + ['default' => 'submitted'], 'revision' => $id + ['default' => 1],
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'payload' => ['type' => 'TEXT'], 'submitted_at' => $instant, 'updated_at' => $instant,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'id'], 'conf_case_scope');
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'employee_id', 'request_key'], 'conf_case_submission');
        $this->forge->addKey(['tenant_id', 'company_id', 'assignee_id', 'id'], keyName: 'conf_case_reviewer');
        $this->forge->addForeignKey(
            ['tenant_id', 'company_id', 'employee_id'], 'hr_employees', ['tenant_id', 'company_id', 'id'], fkName: $fk('case_owner'),
        );
        $this->forge->createTable('hr_confidential_cases', true);

        $this->forge->addField([
            'id' => $id + ['auto_increment' => true], 'tenant_id' => $id, 'company_id' => $id, 'case_id' => $id,
            'uploaded_by' => $id, 'uploaded_at' => $instant, 'contents' => ['type' => 'MEDIUMTEXT'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'case_id', 'id'], keyName: 'conf_case_evidence');
        $this->forge->addForeignKey(
            ['tenant_id', 'company_id', 'case_id'], 'hr_confidential_cases', ['tenant_id', 'company_id', 'id'], fkName: $fk('case_evidence'),
        );
        $this->forge->createTable('hr_confidential_case_files', true);

        $this->forge->addField([
            'id' => $id + ['auto_increment' => true], 'tenant_id' => $id, 'company_id' => $id, 'case_id' => $id,
            'actor_id' => $id, 'occurred_at' => $instant, 'kind' => ['type' => 'VARCHAR', 'constraint' => 24],
            'previous_status' => $status + ['null' => true], 'next_status' => $status + ['null' => true],
            'previous_assignee' => $id + ['null' => true], 'next_assignee' => $id + ['null' => true],
            'evidence_id' => $id + ['null' => true],
            'shared' => $id + ['default' => 0], 'note' => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'case_id', 'id'], keyName: 'conf_case_events');
        $this->forge->addForeignKey(
            ['tenant_id', 'company_id', 'case_id'], 'hr_confidential_cases', ['tenant_id', 'company_id', 'id'], fkName: $fk('case_event'),
        );
        $this->forge->createTable('hr_confidential_case_events', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain confidential case evidence and audit history when rolling back the application.');
    }
}
