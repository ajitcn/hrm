<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddLeaveStaffSubmitter extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('staff_submitted_by', 'hr_leave_requests')
            && ! $this->forge->addColumn('hr_leave_requests', ['staff_submitted_by' => ['type' => 'INTEGER', 'null' => true]])) {
            throw new RuntimeException('Unable to record the submitting HR account.');
        }
        $this->db->resetDataCache();
    }

    public function down(): void
    {
        throw new RuntimeException('Keep the submitter for independent leave review and audit history.');
    }
}
