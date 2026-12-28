<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateAdministration extends Migration
{
    public function up()
    {
        $this->addColumn('hr_companies', 'currency', ['type' => 'CHAR', 'constraint' => 3, 'default' => 'INR']);
        $this->addColumn('hr_companies', 'timezone', ['type' => 'VARCHAR', 'constraint' => 64, 'default' => 'Asia/Kolkata']);
        foreach (['hr_companies', 'hr_branches'] as $table) {
            $this->addColumn($table, 'archived_at', ['type' => 'VARCHAR', 'constraint' => 25, 'null' => true]);
        }

        $int = ['type' => 'INTEGER'];
        $date = ['type' => 'VARCHAR', 'constraint' => 25];
        $role = ['type' => 'VARCHAR', 'constraint' => 24];
        $scope = ['tenant_id' => $int, 'company_id' => $int, 'branch_id' => $int + ['null' => true]];
        $prefix = 'fk_hr_admin_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 12);

        foreach (['hr_invites', 'hr_access_grants'] as $table) {
            $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + ['role' => $role]);
            $this->forge->addKey('id', true);
            foreach (['company' => ['hr_companies', ['tenant_id', 'company_id'], ['tenant_id', 'id']],
                'branch' => ['hr_branches', ['tenant_id', 'company_id', 'branch_id'], ['tenant_id', 'company_id', 'id']]] as $suffix => [$target, $columns, $references]) {
                $name = $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $table . '_' . $suffix;
                $this->forge->addForeignKey($columns, $target, $references, fkName: $name);
            }
            if ($table === 'hr_invites') {
                $this->forge->addField([
                    'email' => ['type' => 'VARCHAR', 'constraint' => 254],
                    'token_hash' => ['type' => 'CHAR', 'constraint' => 64],
                    'expires_at' => $date, 'accepted_at' => $date + ['null' => true],
                    'revoked_at' => $date + ['null' => true], 'created_by' => $int,
                ]);
                $this->forge->addUniqueKey('token_hash');
                $this->forge->addKey(['revoked_at', 'accepted_at', 'expires_at']);
            } else {
                $this->forge->addField([
                    'user_id' => $int, 'branch_key' => $int,
                    'granted_at' => $date, 'revoked_at' => $date + ['null' => true],
                ]);
                $this->forge->addUniqueKey(['user_id', 'company_id', 'branch_key', 'role']);
            }
            $this->forge->createTable($table, true);
        }

        $this->forge->addField([
            'id' => $int + ['auto_increment' => true],
            'actor_id' => $int,
            'tenant_id' => $int + ['null' => true], 'company_id' => $int + ['null' => true],
            'branch_id' => $int + ['null' => true],
            'action' => ['type' => 'VARCHAR', 'constraint' => 48],
            'subject_id' => $int,
            'before_json' => ['type' => 'TEXT', 'null' => true],
            'after_json' => ['type' => 'TEXT', 'null' => true],
            'occurred_at' => $date,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['company_id', 'id']);
        $this->forge->createTable('hr_admin_audit', true);
    }

    private function addColumn(string $table, string $name, array $definition): void
    {
        if (! $this->db->fieldExists($name, $table)) {
            $this->forge->addColumn($table, [$name => $definition]);
        }
    }

    public function down()
    {
        foreach (['hr_admin_audit', 'hr_access_grants', 'hr_invites'] as $table) {
            $this->forge->dropTable($table, true);
        }
        $this->forge->dropColumn('hr_branches', 'archived_at');
        $this->forge->dropColumn('hr_companies', ['archived_at', 'timezone', 'currency']);
    }
}
