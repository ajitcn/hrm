<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddBangladeshPayrollPolicyEvidence extends Migration
{
    public function up(): void
    {
        foreach ([
            'policy_id' => ['type' => 'INTEGER', 'null' => true],
            'withholding_evidence' => ['type' => 'TEXT', 'null' => true],
        ] as $name => $definition) {
            if (! $this->db->fieldExists($name, 'hr_payroll_bd_workpapers')) {
                $this->forge->addColumn('hr_payroll_bd_workpapers', [$name => $definition]);
            }
        }
        $this->db->resetDataCache();
    }

    public function down(): void
    {
        throw new RuntimeException('Retain reviewed Bangladesh payroll policy evidence.');
    }
}
