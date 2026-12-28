<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateEmployeeOnboarding extends Migration
{
    public function up()
    {
        $id = ['type' => 'INTEGER'];
        $nullableId = $id + ['null' => true];
        $this->forge->addField([
            'id' => $id + ['auto_increment' => true],
            'tenant_id' => $id, 'company_id' => $id, 'branch_id' => $id,
            'name' => ['type' => 'VARCHAR', 'constraint' => 120],
            'email' => ['type' => 'VARCHAR', 'constraint' => 254],
            'department_id' => $nullableId, 'designation_id' => $nullableId,
            'invite_id' => $nullableId, 'employee_id' => $nullableId,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['company_id', 'email']);
        $fk = $this->db->DBDriver === 'SQLite3' ? '' : 'fk_onboard_branch_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 12);
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'branch_id'], 'hr_branches', ['tenant_id', 'company_id', 'id'], fkName: $fk);
        $this->forge->createTable('hr_employee_onboarding', true);
        if (! $this->db->fieldExists('onboarding_id', 'hr_invites')) {
            $this->forge->addColumn('hr_invites', ['onboarding_id' => $nullableId]);
        }
    }

    public function down()
    {
        $this->forge->dropColumn('hr_invites', 'onboarding_id');
        $this->forge->dropTable('hr_employee_onboarding', true);
    }
}
