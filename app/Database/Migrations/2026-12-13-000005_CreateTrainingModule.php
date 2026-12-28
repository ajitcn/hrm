<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateTrainingModule extends Migration
{
    public function up(): void
    {
        $id = ['type' => 'INTEGER'];
        $date = ['type' => 'DATE'];
        $instant = ['type' => 'VARCHAR', 'constraint' => 25];
        $keyPrefix = 'fk_hr_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 12);
        $fk = fn (string $suffix): string => $this->db->DBDriver === 'SQLite3' ? '' : $keyPrefix . '_' . $suffix;

        $this->forge->addField([
            'id' => $id + ['auto_increment' => true], 'tenant_id' => $id, 'company_id' => $id,
            'code' => ['type' => 'VARCHAR', 'constraint' => 32],
            'name' => ['type' => 'VARCHAR', 'constraint' => 120],
            'description' => ['type' => 'VARCHAR', 'constraint' => 500, 'default' => ''],
            'validity_months' => $id + ['default' => 0],
            'revision' => $id + ['default' => 1],
            'archived_at' => $instant + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'id'], 'training_course_scope');
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'code'], 'training_course_code');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id'], fkName: $fk('training_company'));
        $this->forge->createTable('hr_training_courses', true);

        $this->forge->addField([
            'id' => $id + ['auto_increment' => true], 'tenant_id' => $id, 'company_id' => $id,
            'employee_id' => $id, 'course_id' => $id, 'assignment_branch_id' => $id,
            'course_code' => ['type' => 'VARCHAR', 'constraint' => 32],
            'course_name' => ['type' => 'VARCHAR', 'constraint' => 120],
            'validity_months' => $id + ['default' => 0],
            'timezone' => ['type' => 'VARCHAR', 'constraint' => 80],
            'assigned_on' => $date, 'assigned_at' => $instant, 'assigned_by' => $id,
            'due_on' => $date, 'initial_due_on' => $date,
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'status' => ['type' => 'VARCHAR', 'constraint' => 16, 'default' => 'assigned'],
            'open_slot' => $id + ['null' => true, 'default' => 1],
            'revision' => $id + ['default' => 1],
            'completed_on' => $date + ['null' => true], 'completed_at' => $instant + ['null' => true],
            'completed_by' => $id + ['null' => true],
            'certificate_expires_on' => $date + ['null' => true],
            'evidence_note' => ['type' => 'VARCHAR', 'constraint' => 240, 'null' => true],
            'has_evidence_pdf' => $id + ['default' => 0],
            'evidence_pdf' => ['type' => 'MEDIUMTEXT', 'null' => true],
            'cancelled_at' => $instant + ['null' => true],
            'cancel_reason' => ['type' => 'VARCHAR', 'constraint' => 200, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'employee_id', 'id'], keyName: 'training_employee_history');
        // A NULL slot releases the active assignment while preserving completion and renewal history.
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'employee_id', 'course_id', 'open_slot'], 'training_open_assignment');
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'employee_id', 'request_key'], 'training_assignment_request');
        $this->forge->addForeignKey(
            ['tenant_id', 'company_id', 'employee_id'], 'hr_employees', ['tenant_id', 'company_id', 'id'], fkName: $fk('training_employee'),
        );
        $this->forge->addForeignKey(
            ['tenant_id', 'company_id', 'course_id'], 'hr_training_courses', ['tenant_id', 'company_id', 'id'], fkName: $fk('training_course'),
        );
        $this->forge->createTable('hr_training_assignments', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain training and certificate history when rolling back the application.');
    }
}
