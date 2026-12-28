<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateAttendanceFoundation extends Migration
{
    public function up()
    {
        $id = ['type' => 'INTEGER', 'auto_increment' => true];
        $integer = ['type' => 'INTEGER'];
        $label = ['type' => 'VARCHAR', 'constraint' => 120];
        // Use short, schema-unique names even when tables have a configured prefix.
        $fkPrefix = 'fk_hr_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 12) . '_';
        $fkName = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $fkPrefix . $name;

        // MySQL commits table creation separately. Keep the completed tables on retry.
        $this->forge->addField(['id' => $id, 'name' => $label]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('hr_tenants', true);

        $this->forge->addField([
            'id' => $id, 'tenant_id' => $integer, 'name' => $label,
            'country' => ['type' => 'CHAR', 'constraint' => 2, 'default' => 'IN'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'id']);
        $this->forge->addForeignKey('tenant_id', 'hr_tenants', 'id', fkName: $fkName('company_tenant'));
        $this->forge->createTable('hr_companies', true);

        $this->forge->addField([
            'id' => $id, 'tenant_id' => $integer, 'company_id' => $integer, 'name' => $label,
            'timezone' => ['type' => 'VARCHAR', 'constraint' => 64, 'default' => 'Asia/Kolkata'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'id']);
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id'], fkName: $fkName('branch_company'));
        $this->forge->createTable('hr_branches', true);

        $this->forge->addField([
            'id' => $id, 'tenant_id' => $integer, 'company_id' => $integer,
            'branch_id' => $integer, 'user_id' => $integer, 'name' => $label,
            'active' => ['type' => 'INTEGER', 'default' => 1],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('user_id');
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'id']);
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'branch_id'], 'hr_branches', ['tenant_id', 'company_id', 'id'], fkName: $fkName('employee_branch'));
        $this->forge->createTable('hr_employees', true);

        $timestamp = ['type' => 'VARCHAR', 'constraint' => 25];
        $key = ['type' => 'VARCHAR', 'constraint' => 32];
        $this->forge->addField([
            'id' => $id, 'tenant_id' => $integer, 'company_id' => $integer,
            'branch_id' => $integer, 'employee_id' => $integer,
            'work_date' => ['type' => 'DATE'],
            'timezone' => ['type' => 'VARCHAR', 'constraint' => 64],
            'in_utc' => $timestamp, 'out_utc' => $timestamp + ['null' => true],
            'in_key' => $key, 'out_key' => $key + ['null' => true],
            'open_slot' => $integer + ['null' => true],
            'work_report' => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'employee_id', 'work_date']);
        $this->forge->addUniqueKey(['employee_id', 'open_slot']);
        $this->forge->addUniqueKey(['employee_id', 'in_key']);
        $this->forge->addUniqueKey(['employee_id', 'out_key']);
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'branch_id'], 'hr_branches', ['tenant_id', 'company_id', 'id'], fkName: $fkName('session_branch'));
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'employee_id'], 'hr_employees', ['tenant_id', 'company_id', 'id'], fkName: $fkName('session_employee'));
        $this->forge->createTable('hr_attendance_sessions', true);
    }

    public function down()
    {
        $this->forge->dropTable('hr_attendance_sessions');
        $this->forge->dropTable('hr_employees');
        $this->forge->dropTable('hr_branches');
        $this->forge->dropTable('hr_companies');
        $this->forge->dropTable('hr_tenants');
    }
}
