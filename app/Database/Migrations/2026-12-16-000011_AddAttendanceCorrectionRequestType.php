<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddAttendanceCorrectionRequestType extends Migration
{
    public function up(): void
    {
        $table = 'hr_attendance_corrections';
        if (! $this->db->fieldExists('request_type', $table) && ! $this->forge->addColumn($table, [
            'request_type' => ['type' => 'VARCHAR', 'constraint' => 24, 'null' => true],
        ])) {
            throw new RuntimeException('Could not add the attendance correction request type.');
        }
        $this->db->resetDataCache();
    }

    public function down(): void
    {
        throw new RuntimeException('Retain recorded attendance correction types for review history.');
    }
}
