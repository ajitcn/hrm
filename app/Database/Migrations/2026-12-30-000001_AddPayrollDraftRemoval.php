<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddPayrollDraftRemoval extends Migration
{
    public function up(): void
    {
        $table = 'hr_payroll_draft_runs';
        foreach ([
            'removed_by' => ['type' => 'INTEGER'],
            'removal_reason' => ['type' => 'VARCHAR', 'constraint' => 250],
            'removed_at' => ['type' => 'CHAR', 'constraint' => 20],
        ] as $field => $definition) {
            if (! $this->db->fieldExists($field, $table)) {
                $this->forge->addColumn($table, [$field => $definition + ['null' => true]]);
            }
        }
        $this->db->resetDataCache();
    }

    public function down(): void
    {
        throw new RuntimeException('Retain payroll removal history. Use a forward migration.');
    }
}
