<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddConfidentialCaseReviewMode extends Migration
{
    public function up(): void
    {
        $table = 'hr_confidential_cases';
        if (! $this->db->fieldExists('review_mode', $table) && ! $this->forge->addColumn($table, [
            'review_mode' => ['type' => 'VARCHAR', 'constraint' => 12, 'null' => false, 'default' => 'assigned'],
        ])) {
            throw new RuntimeException('Could not add the confidential case review mode.');
        }
        $this->db->resetDataCache();
        if (! isset($this->db->getIndexData($table)['conf_case_mode_feed'])) {
            $this->forge->addKey(['tenant_id', 'company_id', 'review_mode', 'updated_at', 'id'], keyName: 'conf_case_mode_feed');
            if (! $this->forge->processIndexes($table)) {
                throw new RuntimeException('Could not index the confidential case queues.');
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain confidential case review modes when rolling back application code.');
    }
}
