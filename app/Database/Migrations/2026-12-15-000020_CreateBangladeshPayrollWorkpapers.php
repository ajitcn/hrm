<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateBangladeshPayrollWorkpapers extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $money = ['type' => 'BIGINT'];
        $time = ['type' => 'VARCHAR', 'constraint' => 25];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $keys = array_keys($scope);
        $prefix = 'fk_bdwork_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $name;
        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'calculation_id' => $int, 'employee_id' => $int, 'revision' => $int,
            'state' => ['type' => 'VARCHAR', 'constraint' => 12],
            'taxable_minor' => $money, 'withholding_minor' => $money, 'projected_net_minor' => $money,
            'calculation_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'policy_reference' => ['type' => 'VARCHAR', 'constraint' => 100],
            'evidence_reference' => ['type' => 'VARCHAR', 'constraint' => 100],
            'prepared_by' => $int, 'prepared_at' => $time,
            'reviewed_by' => $int + ['null' => true], 'reviewed_at' => $time + ['null' => true],
            'review_reason' => ['type' => 'VARCHAR', 'constraint' => 160, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$keys, 'calculation_id', 'employee_id', 'revision'], 'bd_workpaper_revision');
        $this->forge->addUniqueKey([...$keys, 'prepared_by', 'request_key'], 'bd_workpaper_request');
        $this->forge->addForeignKey('calculation_id', 'hr_payroll_calculation_drafts', 'id', fkName: $fk('calculation'));
        $this->forge->addForeignKey([...$keys, 'employee_id'], 'hr_employees', [...$keys, 'id'], fkName: $fk('employee'));
        $this->forge->createTable('hr_payroll_bd_workpapers', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain Bangladesh payroll review history.');
    }
}
