<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateSalaryCorrections extends Migration
{
    public function up(): void
    {
        $id = ['type' => 'BIGINT', 'unsigned' => true];
        $this->forge->addField([
            'id' => $id + ['auto_increment' => true],
            'tenant_id' => $id,
            'company_id' => $id,
            'employee_id' => $id,
            'profile_id' => $id,
            'revision' => $id,
            'actor_id' => $id,
            'changes' => ['type' => 'TEXT'],
            'reason' => ['type' => 'VARCHAR', 'constraint' => 200],
            'created_at' => ['type' => 'VARCHAR', 'constraint' => 25],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'employee_id', 'profile_id', 'revision'], 'salary_correction_revision');
        $this->forge->createTable('hr_salary_corrections');
    }

    public function down(): void
    {
        throw new RuntimeException('Retain salary history and use a forward migration.');
    }
}
