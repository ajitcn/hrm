<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddPerformanceReviewAssignee extends Migration
{
    public function up(): void
    {
        $table = 'hr_performance_reviews';
        if (! $this->db->fieldExists('assigned_reviewer_id', $table) && ! $this->forge->addColumn($table, [
            'assigned_reviewer_id' => ['type' => 'INTEGER', 'null' => true],
        ])) {
            throw new RuntimeException('Could not add performance review assignments.');
        }
        $this->db->resetDataCache();
    }

    public function down(): void
    {
        throw new RuntimeException('Retain performance review assignments when rolling back application code.');
    }
}
