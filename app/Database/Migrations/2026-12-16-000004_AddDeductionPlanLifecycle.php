<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddDeductionPlanLifecycle extends Migration
{
    public function up(): void
    {
        $table = 'hr_employee_deduction_plans';
        $fields = [
            'approved_at' => ['type' => 'CHAR', 'constraint' => 20, 'null' => true],
            'closed_at' => ['type' => 'CHAR', 'constraint' => 20, 'null' => true],
            'final_month' => ['type' => 'DATE', 'null' => true],
        ];
        foreach ($fields as $field => $definition) {
            if (! $this->db->fieldExists($field, $table) && ! $this->forge->addColumn($table, [$field => $definition])) {
                throw new RuntimeException('Could not add the deduction plan lifecycle.');
            }
        }
        $this->db->resetDataCache();
    }

    public function down(): void
    {
        throw new RuntimeException('Retain approved and closed deduction plans when rolling back the application.');
    }
}
