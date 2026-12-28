<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddEmployeePolicies extends Migration
{
    public function up()
    {
        if (! $this->db->fieldExists('details', 'hr_org_catalog')) {
            $this->forge->addColumn('hr_org_catalog', ['details' => ['type' => 'TEXT', 'null' => true]]);
        }
        foreach (['hr_employees', 'hr_employee_onboarding'] as $table) {
            foreach (['shift_id', 'weekly_off_id', 'attendance_id', 'leave_id'] as $column) {
                if (! $this->db->fieldExists($column, $table)) {
                    $this->forge->addColumn($table, [$column => ['type' => 'INTEGER', 'null' => true]]);
                }
            }
        }
    }

    public function down()
    {
        throw new \RuntimeException('Retain employee assignments. Roll back application code or apply a forward migration.');
    }
}
