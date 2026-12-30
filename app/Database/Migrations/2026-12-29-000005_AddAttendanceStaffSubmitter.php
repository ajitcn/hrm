<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddAttendanceStaffSubmitter extends Migration
{
    public function up(): void
    {
        $table = 'hr_attendance_corrections';
        if (! $this->db->fieldExists('staff_submitted_by', $table) && ! $this->forge->addColumn($table, [
            'staff_submitted_by' => ['type' => 'INTEGER', 'null' => true],
        ])) {
            throw new RuntimeException('Could not add the attendance correction submitter.');
        }
        $this->db->resetDataCache();
    }

    public function down(): void
    {
        throw new RuntimeException('Retain the submitter for correction history and independent approval.');
    }
}
