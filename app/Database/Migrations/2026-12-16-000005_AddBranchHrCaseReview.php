<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddBranchHrCaseReview extends Migration
{
    public function up(): void
    {
        $table = 'hr_access_grants';
        if (! $this->db->fieldExists('case_review_enabled', $table) && ! $this->forge->addColumn($table, [
            'case_review_enabled' => ['type' => 'TINYINT', 'constraint' => 1, 'null' => false, 'default' => 0],
        ])) {
            throw new RuntimeException('Could not add branch HR case review access.');
        }
        $this->db->resetDataCache();
    }

    public function down(): void
    {
        throw new RuntimeException('Retain branch HR case review grants when rolling back application code.');
    }
}
