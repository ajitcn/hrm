<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class AddPayrollDeductions extends Migration
{
    public function up(): void
    {
        $link = ['advance_id' => ['type' => 'INTEGER', 'null' => true]];
        $inputs = 'hr_payroll_inputs';
        // MySQL commits DDL separately. Allow a rerun after a partially applied migration.
        foreach ([$inputs, 'hr_payroll_input_events'] as $table) {
            if (! $this->db->fieldExists('advance_id', $table) && ! $this->forge->addColumn($table, $link)) {
                throw new RuntimeException('Unable to add the advance link to ' . $table . '.');
            }
        }
        $index = 'payroll_advance_recoveries';
        if (! isset($this->db->getIndexData($inputs)[$index])) {
            $this->forge->addKey(['tenant_id', 'company_id', 'employee_id', 'advance_id', 'state'], keyName: $index);
            if (! $this->forge->processIndexes($inputs)) {
                throw new RuntimeException('Unable to index payroll advance recoveries.');
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain payroll recovery links and their audit history.');
    }
}
