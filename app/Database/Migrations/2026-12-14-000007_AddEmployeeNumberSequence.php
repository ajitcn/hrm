<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddEmployeeNumberSequence extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('employee_number_sequence', 'hr_companies')) {
            $this->forge->addColumn('hr_companies', [
                'employee_number_sequence' => ['type' => 'BIGINT', 'default' => 0],
            ]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain the employee number sequence when rolling back application code.');
    }
}
