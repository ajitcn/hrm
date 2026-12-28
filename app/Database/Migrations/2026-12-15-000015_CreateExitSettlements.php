<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateExitSettlements extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $keys = array_keys($scope);
        $minor = ['type' => 'BIGINT'];
        $reason = ['type' => 'VARCHAR', 'constraint' => 160];
        $time = ['type' => 'VARCHAR', 'constraint' => 25];
        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'employee_id' => $int, 'offboarding_id' => $int, 'branch_id' => $int, 'version' => $int,
            'currency' => ['type' => 'CHAR', 'constraint' => 3], 'components' => ['type' => 'TEXT'],
            'earnings_minor' => $minor, 'recoveries_minor' => $minor, 'balance_minor' => $minor,
            'basis_reference' => ['type' => 'VARCHAR', 'constraint' => 80], 'reason' => $reason,
            'state' => ['type' => 'VARCHAR', 'constraint' => 16], 'prepared_by' => $int, 'prepared_at' => $time,
            'reviewed_by' => $int + ['null' => true], 'reviewed_at' => $time + ['null' => true], 'review_reason' => $reason + ['null' => true],
            'settled_by' => $int + ['null' => true], 'settled_at' => $time + ['null' => true],
            'payment_reference' => ['type' => 'VARCHAR', 'constraint' => 80, 'null' => true], 'settlement_reason' => $reason + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$keys, 'offboarding_id', 'version'], 'exit_workpaper_version');
        $this->forge->addUniqueKey([...$keys, 'payment_reference'], 'exit_external_reference');
        $this->forge->addForeignKey('offboarding_id', 'hr_employee_offboarding', 'id');
        $this->forge->addForeignKey([...$keys, 'employee_id'], 'hr_employees', [...$keys, 'id']);
        $this->forge->addForeignKey([...$keys, 'branch_id'], 'hr_branches', [...$keys, 'id']);
        $this->forge->createTable('hr_exit_settlements', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain exit settlement workpapers and audit history when rolling back the application.');
    }
}
