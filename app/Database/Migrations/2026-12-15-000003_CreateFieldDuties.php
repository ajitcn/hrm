<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateFieldDuties extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $short = ['type' => 'VARCHAR', 'constraint' => 120];
        $stamp = ['type' => 'VARCHAR', 'constraint' => 25];
        $state = ['type' => 'VARCHAR', 'constraint' => 20];
        $hash = substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $key): string => $this->db->DBDriver === 'SQLite3' ? '' : "fk_duty_{$hash}_$key";

        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'employee_id' => $int, 'home_branch_id' => $int, 'work_branch_id' => $int + ['null' => true],
            'kind' => $state, 'status' => $state, 'revision' => $int,
            'title' => $short, 'destination' => $short, 'case_reference' => $short,
            'cost_center' => $short, 'starts_on' => ['type' => 'DATE'], 'ends_on' => ['type' => 'DATE'],
            'timezone' => ['type' => 'VARCHAR', 'constraint' => 80],
            'created_by' => $int, 'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'request_hash' => ['type' => 'CHAR', 'constraint' => 64],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'id'], 'field_duty_scope');
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'created_by', 'request_key'], 'field_duty_request');
        $this->forge->addKey(['tenant_id', 'company_id', 'employee_id', 'starts_on'], keyName: 'field_duty_employee_dates');
        $this->forge->addKey(['tenant_id', 'company_id', 'home_branch_id', 'starts_on'], keyName: 'field_duty_branch_dates');
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'employee_id'], 'hr_employees',
            ['tenant_id', 'company_id', 'id'], fkName: $fk('employee'));
        foreach (['home_branch_id', 'work_branch_id'] as $column) {
            $this->forge->addForeignKey(['tenant_id', 'company_id', $column], 'hr_branches',
                ['tenant_id', 'company_id', 'id'], fkName: $fk($column));
        }
        $this->forge->createTable('hr_field_duties', true);

        $this->forge->addField($scope + [
            'duty_id' => $int, 'revision' => $int, 'actor_id' => $int,
            'action' => $state, 'status' => $state, 'reason' => $short, 'recorded_at' => $stamp,
        ]);
        $this->forge->addKey(['duty_id', 'revision'], true);
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'duty_id'], 'hr_field_duties',
            ['tenant_id', 'company_id', 'id'], fkName: $fk('event'));
        $this->forge->createTable('hr_field_duty_events', true);

        $this->forge->addField($scope + ['session_id' => $int, 'duty_id' => $int]);
        $this->forge->addKey('session_id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'duty_id'], keyName: 'field_duty_session');
        $this->forge->addForeignKey('session_id', 'hr_attendance_sessions', 'id', fkName: $fk('attendance'));
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'duty_id'], 'hr_field_duties',
            ['tenant_id', 'company_id', 'id'], fkName: $fk('attendance_duty'));
        $this->forge->createTable('hr_field_duty_attendance', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain field duty and status history when rolling back the application.');
    }
}
