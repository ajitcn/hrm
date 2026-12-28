<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddEmployeeDocumentControls extends Migration
{
    public function up(): void
    {
        foreach (['hr_employee_documents', 'hr_onboarding_documents'] as $table) {
            $this->forge->addColumn($table, [
                'employee_visible' => ['type' => 'TINYINT', 'default' => 0],
                'retention_review_on' => ['type' => 'DATE', 'null' => true],
                'legal_hold' => ['type' => 'TINYINT', 'default' => 0],
            ]);
        }
    }

    public function down(): void
    {
        throw new \RuntimeException('Retain staff visibility and retention decisions when rolling back.');
    }
}
