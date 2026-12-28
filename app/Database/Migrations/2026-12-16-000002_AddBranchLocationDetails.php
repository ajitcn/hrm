<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddBranchLocationDetails extends Migration
{
    public function up(): void
    {
        $fields = [
            'address' => ['type' => 'VARCHAR', 'constraint' => 500, 'null' => true],
            'google_maps_url' => ['type' => 'TEXT', 'null' => true],
        ];
        foreach ($fields as $column => $definition) {
            if (! $this->db->fieldExists($column, 'hr_branches')) {
                $this->forge->addColumn('hr_branches', [$column => $definition]);
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain branch location details when rolling back the application.');
    }
}
