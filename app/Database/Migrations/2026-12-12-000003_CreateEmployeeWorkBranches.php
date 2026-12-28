<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateEmployeeWorkBranches extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INTEGER', 'auto_increment' => true],
            'tenant_id' => ['type' => 'INTEGER'],
            'company_id' => ['type' => 'INTEGER'],
            'owner_type' => ['type' => 'VARCHAR', 'constraint' => 16],
            'owner_id' => ['type' => 'INTEGER'],
            'branch_id' => ['type' => 'INTEGER'],
            'starts_on' => ['type' => 'DATE'],
            'ends_on' => ['type' => 'DATE', 'null' => true],
            'revoked_at' => ['type' => 'VARCHAR', 'constraint' => 25, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'owner_type', 'owner_id', 'branch_id'], keyName: $this->db->getPrefix() . 'hr_work_branch_owner');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->addForeignKey('branch_id', 'hr_branches', 'id');
        $this->forge->createTable('hr_employee_work_branches', true);

        $this->forge->addColumn('hr_attendance_sessions', [
            'work_branch_id' => ['type' => 'INTEGER', 'null' => true],
        ]);
    }

    public function down(): void
    {
        throw new \RuntimeException('Retain branch assignments and reported attendance locations when rolling back.');
    }
}
