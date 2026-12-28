<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddLeaveRules extends Migration
{
    private const ROUTE = ['route_primary', 'route_secondary', 'route_stage', 'first_reviewed_at', 'first_review_reason'];

    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $null = ['null' => true];
        $time = ['type' => 'VARCHAR', 'constraint' => 25];
        $prefix = substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 12);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : 'fk_' . $prefix . '_' . $name;
        $this->forge->addField([
            'id' => $int + ['auto_increment' => true],
            'tenant_id' => $int, 'company_id' => $int, 'branch_id' => $int + $null, 'type_id' => $int,
            'kind' => ['type' => 'VARCHAR', 'constraint' => 12],
            'effective_date' => ['type' => 'DATE'], 'settings' => ['type' => 'TEXT'],
            'actor_id' => $int, 'created_at' => $time,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addKey(['tenant_id', 'company_id', 'type_id', 'kind', 'branch_id', 'effective_date', 'id'], keyName: 'leave_rule_scope');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id'], fkName: $fk('leave_rules_company'));
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'branch_id'], 'hr_branches', ['tenant_id', 'company_id', 'id'], fkName: $fk('leave_rules_branch'));
        $this->forge->addForeignKey('type_id', 'hr_leave_types', 'id', fkName: $fk('leave_rules_type'));
        $this->forge->createTable('hr_leave_rules', true);
        $this->forge->addColumn('hr_leave_requests', [
            'route_primary' => $int + $null, 'route_secondary' => $int + $null, 'route_stage' => $int + ['default' => 0],
            'first_reviewed_at' => $time + $null, 'first_review_reason' => ['type' => 'VARCHAR', 'constraint' => 500] + $null,
        ]);
    }

    public function down(): void
    {
        $this->forge->dropColumn('hr_leave_requests', self::ROUTE);
        $this->forge->dropTable('hr_leave_rules', true);
    }
}
