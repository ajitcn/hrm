<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddOnboardingSalary extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INTEGER', 'auto_increment' => true],
            'tenant_id' => ['type' => 'INTEGER'],
            'company_id' => ['type' => 'INTEGER'],
            'onboarding_id' => ['type' => 'INTEGER'],
            'effective_month' => ['type' => 'DATE'],
            'monthly_minor' => ['type' => 'BIGINT'],
            'currency' => ['type' => 'CHAR', 'constraint' => 3],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'onboarding_id'], 'hr_salary_onboarding_scope');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->addForeignKey('onboarding_id', 'hr_employee_onboarding', 'id', '', 'CASCADE');
        $this->forge->createTable('hr_employee_onboarding_salary', true);
    }

    public function down(): void
    {
        throw new \RuntimeException('Preserve pending salary details when rolling back application code.');
    }
}
