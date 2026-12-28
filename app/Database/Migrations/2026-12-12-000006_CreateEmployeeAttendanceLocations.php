<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateEmployeeAttendanceLocations extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INTEGER', 'auto_increment' => true],
            'tenant_id' => ['type' => 'INTEGER'],
            'company_id' => ['type' => 'INTEGER'],
            'employee_id' => ['type' => 'INTEGER'],
            'location_key' => ['type' => 'CHAR', 'constraint' => 32],
            'revision' => ['type' => 'INTEGER'],
            'label' => ['type' => 'VARCHAR', 'constraint' => 80],
            'enabled' => ['type' => 'TINYINT'],
            'centre_ciphertext' => ['type' => 'TEXT'],
            'radius_m' => ['type' => 'INTEGER'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(
            ['tenant_id', 'company_id', 'employee_id', 'location_key', 'revision'],
            $this->db->getPrefix() . 'hr_employee_location_revision',
        );
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id');
        $this->forge->createTable('hr_employee_attendance_locations', true);

        $this->forge->addColumn('hr_attendance_sessions', [
            'in_employee_location_id' => ['type' => 'INTEGER', 'null' => true],
            'out_employee_location_id' => ['type' => 'INTEGER', 'null' => true],
        ]);
    }

    public function down(): void
    {
        throw new \RuntimeException('Retain private location rules and attendance evidence when rolling back.');
    }
}
