<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateOrganizationCatalog extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'id' => ['type' => 'INTEGER', 'auto_increment' => true],
            'tenant_id' => ['type' => 'INTEGER'],
            'company_id' => ['type' => 'INTEGER'],
            'kind' => ['type' => 'VARCHAR', 'constraint' => 16],
            'name' => ['type' => 'VARCHAR', 'constraint' => 120],
            'permissions' => ['type' => 'TEXT'],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['company_id', 'kind', 'name']);
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->createTable('hr_org_catalog', true);
        foreach (['department_id', 'designation_id'] as $column) {
            if (! $this->db->fieldExists($column, 'hr_employees')) {
                $this->forge->addColumn('hr_employees', [$column => ['type' => 'INTEGER', 'null' => true]]);
            }
        }
    }

    public function down()
    {
        $this->forge->dropColumn('hr_employees', 'department_id');
        $this->forge->dropColumn('hr_employees', 'designation_id');
        $this->forge->dropTable('hr_org_catalog', true);
    }
}
