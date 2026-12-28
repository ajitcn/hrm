<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateExpenseClaims extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $keys = array_keys($scope);
        $text = ['type' => 'VARCHAR', 'constraint' => 120];
        $state = ['type' => 'VARCHAR', 'constraint' => 20];
        $date = ['type' => 'DATE'];
        $hash = substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $key): string => $this->db->DBDriver === 'SQLite3' ? '' : "fk_expense_{$hash}_$key";

        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'employee_id' => $int, 'branch_id' => $int, 'duty_id' => $int + ['null' => true],
            'title' => $text, 'status' => $state, 'revision' => $int,
            'total_minor' => ['type' => 'BIGINT', 'default' => 0],
            'currency' => ['type' => 'CHAR', 'constraint' => 3],
            'timezone' => ['type' => 'VARCHAR', 'constraint' => 80],
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'reviewed_by' => $int + ['null' => true],
            'paid_on' => $date + ['null' => true], 'payment_reference' => $text + ['null' => true],
            'payroll_input_id' => $int + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$keys, 'id'], 'expense_claim_scope');
        $this->forge->addUniqueKey([...$keys, 'employee_id', 'request_key'], 'expense_claim_request');
        $this->forge->addUniqueKey([...$keys, 'payroll_input_id'], 'expense_claim_payroll');
        $this->forge->addUniqueKey([...$keys, 'payment_reference'], 'expense_claim_external_payment');
        $this->forge->addKey([...$keys, 'branch_id', 'status'], keyName: 'expense_claim_queue');
        foreach (['employee_id' => 'hr_employees', 'branch_id' => 'hr_branches', 'duty_id' => 'hr_field_duties',
            'payroll_input_id' => 'hr_payroll_inputs'] as $column => $target) {
            $this->forge->addForeignKey([...$keys, $column], $target, [...$keys, 'id'], fkName: $fk($column));
        }
        $this->forge->createTable('hr_expense_claims', true);

        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'claim_id' => $int, 'spent_on' => $date, 'category' => $state,
            'description' => $text, 'amount_minor' => ['type' => 'BIGINT'],
            'receipt' => ['type' => 'LONGTEXT', 'null' => true],
            'receipt_type' => ['type' => 'VARCHAR', 'constraint' => 20, 'null' => true],
            'removed_revision' => $int + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey([...$keys, 'claim_id'], keyName: 'expense_line_items');
        $this->forge->addForeignKey([...$keys, 'claim_id'], 'hr_expense_claims', [...$keys, 'id'], fkName: $fk('items'));
        $this->forge->createTable('hr_expense_items', true);

        $this->forge->addField($scope + [
            'claim_id' => $int, 'revision' => $int, 'actor_id' => $int, 'item_id' => $int + ['null' => true],
            'status' => $state, 'action' => $state, 'reason' => $text,
            'created_at' => ['type' => 'VARCHAR', 'constraint' => 25],
        ]);
        $this->forge->addKey(['claim_id', 'revision'], true);
        $this->forge->addForeignKey([...$keys, 'claim_id'], 'hr_expense_claims', [...$keys, 'id'], fkName: $fk('history'));
        $this->forge->createTable('hr_expense_events', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain expense claims and private receipts when rolling back the application.');
    }
}
