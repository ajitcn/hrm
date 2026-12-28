<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreatePerformanceReviews extends Migration
{
    public function up(): void
    {
        $integer = ['type' => 'INTEGER'];
        $nullable = ['null' => true];
        $money = ['type' => 'BIGINT'] + $nullable;
        $time = ['type' => 'VARCHAR', 'constraint' => 25];
        $note = ['type' => 'VARCHAR', 'constraint' => 250];
        $scope = ['tenant_id', 'company_id'];
        $tag = 'fk_performance_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $this->forge->addField([
            'id' => $integer + ['auto_increment' => true],
            'tenant_id' => $integer, 'company_id' => $integer, 'employee_id' => $integer, 'review_year' => $integer,
            'active_slot' => $integer + $nullable, 'state' => ['type' => 'VARCHAR', 'constraint' => 12],
            'previous_id' => $integer + $nullable, 'scores' => ['type' => 'TEXT'], 'total_marks' => $integer,
            'recommended_bps' => $integer, 'proposed_bps' => $integer, 'final_bps' => $integer + $nullable,
            'currency' => ['type' => 'CHAR', 'constraint' => 3], 'effective_month' => ['type' => 'DATE'],
            'base_salary_id' => $integer + $nullable, 'base_profile_id' => $integer + $nullable,
            'base_minor' => $money, 'increment_minor' => $money, 'revised_minor' => $money,
            'salary_id' => $integer + $nullable, 'rating_note' => $note, 'override_note' => $note + $nullable,
            'submitted_by' => $integer, 'submitted_at' => $time, 'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'decided_by' => $integer + $nullable, 'decided_at' => $time + $nullable, 'decision_note' => $note + $nullable,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$scope, 'employee_id', 'review_year', 'active_slot'], 'perf_review_active');
        $this->forge->addUniqueKey([...$scope, 'submitted_by', 'request_key'], 'perf_review_request');
        $this->forge->addKey([...$scope, 'review_year', 'state'], false, false, 'perf_review_queue');
        $this->forge->addForeignKey([...$scope, 'employee_id'], 'hr_employees', [...$scope, 'id'],
            fkName: $this->db->DBDriver === 'SQLite3' ? '' : $tag);
        if (! $this->forge->createTable('hr_performance_reviews', true)) {
            throw new RuntimeException('Could not create annual performance reviews.');
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain annual employee reviews and increment history when rolling back application code.');
    }
}
