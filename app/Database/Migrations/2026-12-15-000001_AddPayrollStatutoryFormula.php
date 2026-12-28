<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddPayrollStatutoryFormula extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('formula', 'hr_payroll_statutory_policies')) {
            $this->forge->addColumn('hr_payroll_statutory_policies', ['formula' => ['type' => 'TEXT', 'null' => true]]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain approved payroll formulas for historical reconciliation.');
    }
}
