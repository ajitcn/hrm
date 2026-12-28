<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddOrganizationContractedHours extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('default_contracted_hours_hundredths', 'hr_companies')) {
            $this->forge->addColumn('hr_companies', [
                'default_contracted_hours_hundredths' => ['type' => 'INTEGER', 'null' => true],
            ]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain configured contracted hours when rolling back application code.');
    }
}
