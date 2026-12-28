<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateLoanCorrections extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $keys = array_keys($scope);
        $money = ['type' => 'BIGINT'];
        $timestamp = ['type' => 'VARCHAR', 'constraint' => 25];
        $prefix = 'fk_loanc_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $name;

        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'loan_id' => $int, 'successor_loan_id' => $int + ['null' => true],
            'open_slot' => $int + ['null' => true], 'version' => $int,
            'action' => ['type' => 'VARCHAR', 'constraint' => 16],
            'state' => ['type' => 'VARCHAR', 'constraint' => 16],
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'source_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'outstanding_minor' => $money, 'installment_minor' => $money + ['null' => true],
            'effective_on' => ['type' => 'DATE'],
            'reference' => ['type' => 'VARCHAR', 'constraint' => 60],
            'reason' => ['type' => 'VARCHAR', 'constraint' => 160],
            'prepared_by' => $int, 'prepared_at' => $timestamp,
            'reviewed_by' => $int + ['null' => true], 'reviewed_at' => $timestamp + ['null' => true],
            'review_reason' => ['type' => 'VARCHAR', 'constraint' => 160, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$keys, 'loan_id', 'version'], 'loan_correction_version');
        $this->forge->addUniqueKey([...$keys, 'loan_id', 'open_slot'], 'loan_correction_active');
        $this->forge->addUniqueKey([...$keys, 'loan_id', 'request_key'], 'loan_correction_replay');
        $this->forge->addUniqueKey([...$keys, 'successor_loan_id'], 'loan_correction_successor');
        $this->forge->addUniqueKey([...$keys, 'reference'], 'loan_correction_reference');
        $this->forge->addForeignKey([...$keys, 'loan_id'], 'hr_salary_loans', [...$keys, 'id'], fkName: $fk('source'));
        $this->forge->addForeignKey([...$keys, 'successor_loan_id'], 'hr_salary_loans', [...$keys, 'id'], fkName: $fk('successor'));
        $this->forge->createTable('hr_salary_loan_corrections', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain loan correction history when rolling back the application.');
    }
}
