<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddDeductionPercentage extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('percentage_basis_points', 'hr_employee_deduction_plans')) {
            $this->forge->addColumn('hr_employee_deduction_plans', [
                'percentage_basis_points' => ['type' => 'INTEGER', 'null' => true],
            ]);
        }
    }

    public function down(): void
    {
        throw new \RuntimeException('Retain deduction drafts and roll back application code or migrate forward.');
    }
}
