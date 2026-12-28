<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddExitCalculationEvidence extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('calculation_evidence', 'hr_exit_settlements')) {
            $this->forge->addColumn('hr_exit_settlements', ['calculation_evidence' => ['type' => 'TEXT', 'null' => true]]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain exit settlement calculation evidence when rolling back the application.');
    }
}
