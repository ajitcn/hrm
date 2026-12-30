<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class StageStartingPayroll extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('starting_profile', 'hr_employee_onboarding_salary')) {
            $this->forge->addColumn('hr_employee_onboarding_salary', [
                'starting_profile' => ['type' => 'TEXT', 'null' => true],
            ]);
        }
    }

    public function down(): void
    {
        // Retain staged compensation when rolling back application code.
    }
}
