<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddAttendanceLocationRequests extends Migration
{
    public function up(): void
    {
        $instant = ['type' => 'CHAR', 'constraint' => 20, 'null' => true];
        $locationColumns = [
            'starts_at' => $instant,
            'expires_at' => $instant,
            'period_timezone' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
        ];
        // MySQL can commit added columns before request table creation. Skip existing columns on retry.
        $missing = array_filter($locationColumns, fn (string $name): bool =>
            ! $this->db->fieldExists($name, 'hr_employee_attendance_locations'), ARRAY_FILTER_USE_KEY);
        if ($missing !== []) {
            $this->forge->addColumn('hr_employee_attendance_locations', $missing);
        }
        $fkPrefix = 'fk_hr_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 12) . '_';
        $fkName = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $fkPrefix . $name;

        $this->forge->addField([
            'id' => ['type' => 'INTEGER', 'auto_increment' => true],
            'tenant_id' => ['type' => 'INTEGER'],
            'company_id' => ['type' => 'INTEGER'],
            'employee_id' => ['type' => 'INTEGER'],
            'branch_id' => ['type' => 'INTEGER'],
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'label' => ['type' => 'VARCHAR', 'constraint' => 80],
            'centre_ciphertext' => ['type' => 'TEXT'],
            'starts_on' => ['type' => 'DATE', 'null' => true],
            'ends_on' => ['type' => 'DATE', 'null' => true],
            'status' => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => 'pending'],
            'submitted_at' => ['type' => 'CHAR', 'constraint' => 20],
            'reviewed_at' => $instant,
            'reviewed_by' => ['type' => 'INTEGER', 'null' => true],
            'review_ciphertext' => ['type' => 'TEXT', 'null' => true],
            'location_id' => ['type' => 'INTEGER', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'status', 'branch_id'], false, false, 'hr_location_request_review');
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'employee_id', 'request_key'], 'hr_location_request_key');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id'], fkName: $fkName('att_loc_request_company'));
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'branch_id'], 'hr_branches', ['tenant_id', 'company_id', 'id'], fkName: $fkName('att_loc_request_branch'));
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id', fkName: $fkName('att_loc_request_employee'));
        $this->forge->addForeignKey('location_id', 'hr_employee_attendance_locations', 'id', fkName: $fkName('att_loc_request_location'));
        $this->forge->createTable('hr_attendance_location_requests', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain submitted locations, validity windows and attendance evidence when rolling back.');
    }
}
