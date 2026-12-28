<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddEmployeeDirectorySetup extends Migration
{
    public function up(): void
    {
        $id = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $id, 'company_id' => $id];
        if (! $this->db->fieldExists('employee_number_prefix', 'hr_companies')) {
            $this->forge->addColumn('hr_companies', [
                'employee_number_prefix' => ['type' => 'VARCHAR', 'constraint' => 12, 'default' => ''],
            ]);
        }

        $this->forge->addField($scope + [
            'id' => $id + ['auto_increment' => true],
            'number' => ['type' => 'VARCHAR', 'constraint' => 40],
            'employee_id' => $id + ['null' => true],
            'onboarding_id' => $id + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        foreach (['number', 'employee_id', 'onboarding_id'] as $field) {
            $this->forge->addUniqueKey(['tenant_id', 'company_id', $field]);
        }
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->addForeignKey('employee_id', 'hr_employees', 'id');
        $this->forge->addForeignKey('onboarding_id', 'hr_employee_onboarding', 'id');
        $this->forge->createTable('hr_employee_numbers', true);

        $this->forge->addField($scope + [
            'id' => $id + ['auto_increment' => true],
            'onboarding_id' => $id,
            'actor_id' => $id,
            'created_at' => ['type' => 'VARCHAR', 'constraint' => 25],
            'name' => ['type' => 'VARCHAR', 'constraint' => 120],
            'mime' => ['type' => 'VARCHAR', 'constraint' => 40],
            'contents' => ['type' => 'MEDIUMTEXT'],
            'archived_at' => ['type' => 'VARCHAR', 'constraint' => 25, 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'onboarding_id', 'id']);
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->addForeignKey('onboarding_id', 'hr_employee_onboarding', 'id');
        $this->forge->createTable('hr_onboarding_documents', true);

        $this->forge->addField($scope + [
            'onboarding_id' => $id,
            'effective_date' => ['type' => 'DATE'],
            'timezone' => ['type' => 'VARCHAR', 'constraint' => 64],
            'assignments' => ['type' => 'TEXT'],
        ]);
        $this->forge->addKey(['tenant_id', 'company_id', 'onboarding_id', 'effective_date'], true);
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->addForeignKey('onboarding_id', 'hr_employee_onboarding', 'id');
        $this->forge->createTable('hr_onboarding_schedules', true);
    }

    public function down(): void
    {
        throw new \RuntimeException('Retain employee numbers and onboarding records. Roll back application code or migrate forward.');
    }
}
