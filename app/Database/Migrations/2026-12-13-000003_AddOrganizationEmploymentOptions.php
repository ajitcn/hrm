<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddOrganizationEmploymentOptions extends Migration
{
    public function up(): void
    {
        foreach (['contracted_hours_options', 'employment_type_options'] as $field) {
            if (! $this->db->fieldExists($field, 'hr_companies')) {
                $this->forge->addColumn('hr_companies', [$field => ['type' => 'TEXT', 'null' => true]]);
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain the configured employment options when rolling back application code.');
    }
}
