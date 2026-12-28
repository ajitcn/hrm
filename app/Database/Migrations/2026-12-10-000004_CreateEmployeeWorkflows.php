<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateEmployeeWorkflows extends Migration
{
    public function up(): void
    {
        $id = ['type' => 'INTEGER'];
        $dateTime = ['type' => 'VARCHAR', 'constraint' => 25];
        $optionalTime = $dateTime + ['null' => true];
        $tables = [
            'hr_employee_history' => [
                'kind' => ['type' => 'VARCHAR', 'constraint' => 24],
                'details' => ['type' => 'TEXT'],
                'effective_date' => ['type' => 'DATE'],
            ],
            'hr_employee_profile_requests' => [
                'status' => ['type' => 'VARCHAR', 'constraint' => 20],
                'changes' => ['type' => 'TEXT'],
                'previous_values' => ['type' => 'TEXT'],
                'reviewer_id' => $id + ['null' => true],
                'reviewed_at' => $optionalTime,
            ],
            'hr_employee_documents' => [
                'name' => ['type' => 'VARCHAR', 'constraint' => 120],
                'mime' => ['type' => 'VARCHAR', 'constraint' => 40],
                'contents' => ['type' => 'MEDIUMTEXT'],
                'archived_at' => $optionalTime,
            ],
        ];
        foreach ($tables as $table => $fields) {
            $this->forge->addField([
                'id' => $id + ['auto_increment' => true],
                'tenant_id' => $id, 'company_id' => $id, 'employee_id' => $id,
                'actor_id' => $id, 'created_at' => $dateTime,
            ] + $fields);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['tenant_id', 'company_id', 'employee_id', 'id']);
            $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
            $this->forge->addForeignKey('employee_id', 'hr_employees', 'id');
            $this->forge->createTable($table, true);
        }
    }

    public function down(): void
    {
        throw new \RuntimeException('Retain employee records and history when rolling back the application.');
    }
}
