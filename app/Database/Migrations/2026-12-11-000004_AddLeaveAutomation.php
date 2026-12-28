<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddLeaveAutomation extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $date = ['type' => 'DATE', 'null' => true];
        $nullable = $int + ['null' => true];
        $this->forge->addColumn('hr_leave_ledger', [
            'earned_on' => $date, 'expires_on' => $date,
            'expiry_timezone' => ['type' => 'VARCHAR', 'constraint' => 64, 'null' => true],
            'source_credit_id' => $nullable,
        ]);
        $this->forge->addColumn('hr_leave_requests', [
            'escalation_user_id' => $nullable, 'escalation_hours' => $nullable,
            'escalation_due_at' => ['type' => 'VARCHAR', 'constraint' => 25, 'null' => true],
        ]);
        $this->forge->addKey(['tenant_id', 'company_id', 'expires_on', 'id'], keyName: 'leave_coverage_expiry');
        $this->forge->addKey(['tenant_id', 'company_id', 'source_credit_id'], keyName: 'leave_coverage_source');
        $this->forge->processIndexes('hr_leave_ledger');
        $this->forge->addKey(['tenant_id', 'company_id', 'status', 'escalation_due_at'], keyName: 'leave_route_deadline');
        $this->forge->processIndexes('hr_leave_requests');

        $this->forge->addField([
            'id' => $int + ['auto_increment' => true],
            'tenant_id' => $int, 'company_id' => $int, 'employee_id' => $int,
            'request_id' => $int, 'credit_id' => $int, 'units' => $int,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['request_id', 'credit_id'], 'leave_credit_reservation');
        $this->forge->addKey(['tenant_id', 'company_id', 'credit_id']);
        $prefix = substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 12);
        $name = fn (string $key): string => $this->db->DBDriver === 'SQLite3' ? '' : "fk_{$prefix}_{$key}";
        $this->forge->addForeignKey('request_id', 'hr_leave_requests', 'id', fkName: $name('leave_reservation_req'));
        $this->forge->addForeignKey('credit_id', 'hr_leave_ledger', 'id', fkName: $name('leave_reservation_credit'));
        $this->forge->createTable('hr_leave_credit_reservations', true);
    }

    public function down(): void
    {
        // Dropping metadata after a live run would change how recorded credits are allocated.
        if ($this->db->table('hr_leave_ledger')->where('expires_on !=', null)->countAllResults() > 0
            || $this->db->table('hr_leave_requests')->where('escalation_user_id !=', null)->countAllResults() > 0) {
            throw new \RuntimeException('Keep the leave automation schema after scheduling a request or issuing a rolling credit.');
        }
        $this->forge->dropTable('hr_leave_credit_reservations', true);
        $this->forge->dropKey('hr_leave_ledger', 'leave_coverage_expiry');
        $this->forge->dropKey('hr_leave_ledger', 'leave_coverage_source');
        $this->forge->dropKey('hr_leave_requests', 'leave_route_deadline');
        $this->forge->dropColumn('hr_leave_ledger', ['earned_on', 'expires_on', 'expiry_timezone', 'source_credit_id']);
        $this->forge->dropColumn('hr_leave_requests', ['escalation_user_id', 'escalation_hours', 'escalation_due_at']);
    }
}
