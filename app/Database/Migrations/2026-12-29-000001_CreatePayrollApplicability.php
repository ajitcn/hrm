<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreatePayrollApplicability extends Migration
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
            'effective_month' => ['type' => 'DATE', 'null' => true],
            'applicability' => ['type' => 'TEXT'],
            'actor_id' => $id,
            'reason' => ['type' => 'VARCHAR', 'constraint' => 200],
            'created_at' => ['type' => 'VARCHAR', 'constraint' => 25],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'employee_id', 'profile_id', 'revision'], 'payroll_app_revision');
        $this->forge->addKey(['tenant_id', 'company_id', 'profile_id', 'effective_month'], false, false, 'payroll_app_month');
        $this->forge->createTable('hr_payroll_applicability');
    }

    public function down(): void
    {
        throw new RuntimeException('Retain statutory history. Use a forward migration for corrections.');
    }
}
