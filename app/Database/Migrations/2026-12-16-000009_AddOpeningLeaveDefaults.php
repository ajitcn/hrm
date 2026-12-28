<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddOpeningLeaveDefaults extends Migration
{
    public function up(): void
    {
        foreach ([
            'hr_leave_types' => ['opening_units', 'INTEGER'],
            'hr_employee_onboarding' => ['opening_leave_snapshot', 'TEXT'],
        ] as $table => [$column, $type]) {
            if (! $this->db->fieldExists($column, $table)
                && ! $this->forge->addColumn($table, [$column => ['type' => $type, 'null' => true]])) {
                throw new RuntimeException('Could not add opening leave defaults.');
            }
        }
        $this->db->resetDataCache();
    }

    public function down(): void
    {
        throw new RuntimeException('Retain opening leave defaults and saved onboarding choices when rolling back.');
    }
}
