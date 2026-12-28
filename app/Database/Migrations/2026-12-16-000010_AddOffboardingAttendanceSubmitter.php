<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddOffboardingAttendanceSubmitter extends Migration
{
    public function up(): void
    {
        $table = 'hr_attendance_corrections';
        if (! $this->db->fieldExists('offboarding_submitted_by', $table) && ! $this->forge->addColumn($table, [
            'offboarding_submitted_by' => ['type' => 'INTEGER', 'null' => true],
        ])) {
            throw new RuntimeException('Could not add the offboarding attendance submitter.');
        }
        $this->db->resetDataCache();
    }

    public function down(): void
    {
        throw new RuntimeException('Retain the submitter for attendance correction audit and approval checks.');
    }
}
