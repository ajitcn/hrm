<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class LinkPayrollAdjustments extends Migration
{
    public function up(): void
    {
        foreach (['hr_payroll_inputs', 'hr_payroll_input_events'] as $table) {
            if (! $this->db->fieldExists('adjusted_run_id', $table)
                && ! $this->forge->addColumn($table, ['adjusted_run_id' => ['type' => 'INTEGER', 'null' => true]])) {
                throw new RuntimeException('Could not add the payroll adjustment source link.');
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain payroll adjustment links and audit evidence during application rollback.');
    }
}
