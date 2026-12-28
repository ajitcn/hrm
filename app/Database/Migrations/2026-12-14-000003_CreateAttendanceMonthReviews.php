<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateAttendanceMonthReviews extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $branch = ['tenant_id', 'company_id', 'branch_id'];
        $prefix = 'fk_amr_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);

        $this->forge->addField([
            'id' => $int + ['auto_increment' => true],
            'tenant_id' => $int,
            'company_id' => $int,
            'branch_id' => $int,
            'month_start' => ['type' => 'DATE'],
            'revision' => $int,
            'state' => ['type' => 'VARCHAR', 'constraint' => 16],
            'timezone' => ['type' => 'VARCHAR', 'constraint' => 80],
            'source_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'totals' => ['type' => 'TEXT'],
            'actor_id' => $int,
            'reason' => ['type' => 'VARCHAR', 'constraint' => 250],
            'recorded_at' => ['type' => 'CHAR', 'constraint' => 20],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$branch, 'month_start', 'revision'], 'attendance_month_revision');
        $this->forge->addForeignKey(
            $branch, 'hr_branches', ['tenant_id', 'company_id', 'id'],
            fkName: $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_branch',
        );
        $this->forge->createTable('hr_attendance_month_reviews', true);

        $this->forge->addKey([...$branch, 'work_date'], keyName: 'attendance_month_sessions');
        $this->forge->processIndexes('hr_attendance_sessions');
        $this->forge->addKey([...$branch, 'work_date'], keyName: 'attendance_month_corrections');
        $this->forge->processIndexes('hr_attendance_corrections');
    }

    public function down(): void
    {
        throw new RuntimeException('Retain attendance review history when rolling back application code.');
    }
}
