<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateDailyWork extends Migration
{
    public function up(): void
    {
        $integer = ['type' => 'INTEGER'];
        $id = $integer + ['auto_increment' => true];
        $scope = ['tenant_id' => $integer, 'company_id' => $integer];
        $branchScope = [...array_keys($scope), 'branch_id'];
        $instant = ['type' => 'VARCHAR', 'constraint' => 25];
        $name = ['type' => 'VARCHAR', 'constraint' => 120];
        $state = ['type' => 'VARCHAR', 'constraint' => 16];
        $prefix = 'fk_work_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $name;

        $this->forge->addField(['id' => $id] + $scope + [
            'branch_id' => $integer, 'name' => $name, 'archived_at' => $instant + ['null' => true],
            'revision' => $integer + ['default' => 1],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$branchScope, 'id'], 'work_project_scope');
        $this->forge->addUniqueKey([...$branchScope, 'name'], 'work_project_name');
        $this->forge->addForeignKey($branchScope, 'hr_branches', ['tenant_id', 'company_id', 'id'], fkName: $fk('project_branch'));
        $this->forge->createTable('hr_work_projects', true);

        $this->forge->addField(['id' => $id] + $scope + [
            'branch_id' => $integer, 'employee_id' => $integer, 'project_id' => $integer + ['null' => true],
            'title' => $name, 'instructions' => ['type' => 'TEXT'],
            'due_on' => ['type' => 'DATE'], 'timezone' => ['type' => 'VARCHAR', 'constraint' => 80],
            'status' => $state, 'revision' => $integer, 'assigned_by' => $integer,
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'id'], 'work_task_scope');
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'assigned_by', 'request_key'], 'work_task_request');
        $this->forge->addKey(['tenant_id', 'company_id', 'employee_id', 'due_on'], keyName: 'work_task_owner_due');
        $this->forge->addKey([...$branchScope, 'due_on'], keyName: 'work_task_branch_due');
        $this->forge->addForeignKey($branchScope, 'hr_branches', ['tenant_id', 'company_id', 'id'], fkName: $fk('task_branch'));
        $this->forge->addForeignKey([...$branchScope, 'project_id'], 'hr_work_projects', [...$branchScope, 'id'], fkName: $fk('task_project'));
        $this->forge->addForeignKey(
            ['tenant_id', 'company_id', 'employee_id'], 'hr_employees', ['tenant_id', 'company_id', 'id'], fkName: $fk('task_employee'),
        );
        $this->forge->createTable('hr_work_tasks', true);

        $this->forge->addField(['id' => $id] + $scope + [
            'task_id' => $integer, 'actor_id' => $integer, 'revision' => $integer,
            'kind' => $state, 'status' => $state, 'title' => $name,
            'note' => ['type' => 'TEXT'], 'recorded_at' => $instant,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'id'], 'work_update_scope');
        $this->forge->addUniqueKey(['task_id', 'revision'], 'work_update_revision');
        $this->forge->addKey(['tenant_id', 'company_id', 'actor_id', 'recorded_at'], keyName: 'work_update_actor_date');
        $this->forge->addForeignKey(
            ['tenant_id', 'company_id', 'task_id'], 'hr_work_tasks', ['tenant_id', 'company_id', 'id'], fkName: $fk('update_task'),
        );
        $this->forge->createTable('hr_work_task_updates', true);

        $this->forge->addField($scope + ['session_id' => $integer, 'update_id' => $integer]);
        $this->forge->addKey(['session_id', 'update_id'], true);
        $this->forge->addUniqueKey('update_id', 'work_report_update_once');
        $this->forge->addForeignKey('session_id', 'hr_attendance_sessions', 'id', fkName: $fk('report_session'));
        $this->forge->addForeignKey(
            ['tenant_id', 'company_id', 'update_id'], 'hr_work_task_updates', ['tenant_id', 'company_id', 'id'], fkName: $fk('report_update'),
        );
        $this->forge->createTable('hr_work_report_updates', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain task, review, and work report history when rolling back the application.');
    }
}
