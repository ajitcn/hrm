<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateLeaveModule extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $null = ['null' => true];
        $date = ['type' => 'DATE'];
        $time = ['type' => 'VARCHAR', 'constraint' => 25];
        $reason = ['type' => 'VARCHAR', 'constraint' => 500];
        $key = ['type' => 'CHAR', 'constraint' => 32];
        $scope = ['id' => $int + ['auto_increment' => true], 'tenant_id' => $int, 'company_id' => $int];
        $employee = $scope + ['employee_id' => $int];
        $prefix = substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 12);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : 'fk_' . $prefix . '_' . $name;

        $this->forge->addField($scope + [
            'name' => ['type' => 'VARCHAR', 'constraint' => 80], 'balance_required' => $int,
            'created_at' => $time, 'archived_at' => $time + $null,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'name'], 'leave_type_name');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id'], fkName: $fk('leave_type_company'));
        $this->forge->createTable('hr_leave_types', true);

        $this->forge->addField($employee + [
            'branch_id' => $int, 'type_id' => $int, 'start_date' => $date, 'end_date' => $date, 'units' => $int,
            'timezone' => ['type' => 'VARCHAR', 'constraint' => 64],
            'portion' => ['type' => 'VARCHAR', 'constraint' => 12], 'status' => ['type' => 'VARCHAR', 'constraint' => 22],
            'reason' => $reason, 'request_key' => $key, 'created_at' => $time, 'reviewer_id' => $int + $null,
            'reviewed_at' => $time + $null, 'review_reason' => $reason + $null,
            'cancel_reason' => $reason + $null, 'cancel_requested_at' => $time + $null,
            'cancel_reviewer_id' => $int + $null, 'cancel_reviewed_at' => $time + $null, 'cancel_review_reason' => $reason + $null,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['employee_id', 'request_key'], 'leave_request_replay');
        $this->forge->addKey(['tenant_id', 'company_id', 'status', 'branch_id'], keyName: 'leave_inbox');
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'employee_id'], 'hr_employees', ['tenant_id', 'company_id', 'id'], fkName: $fk('leave_request_employee'));
        $this->forge->addForeignKey('type_id', 'hr_leave_types', 'id', fkName: $fk('leave_request_type'));
        $this->forge->createTable('hr_leave_requests', true);

        $this->forge->addField($employee + [
            'request_id' => $int, 'work_date' => $date, 'units' => $int, 'active_slot' => $int + $null,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['employee_id', 'work_date', 'active_slot'], 'leave_day_reserved');
        $this->forge->addUniqueKey(['request_id', 'work_date'], 'leave_day_request');
        $this->forge->addForeignKey('request_id', 'hr_leave_requests', 'id', fkName: $fk('leave_day_request'));
        $this->forge->createTable('hr_leave_request_days', true);

        $this->forge->addField($employee + [
            'type_id' => $int, 'request_id' => $int + $null, 'balance_year' => $int, 'units' => $int,
            'kind' => ['type' => 'VARCHAR', 'constraint' => 12], 'reason' => $reason, 'request_key' => $key + $null,
            'actor_id' => $int, 'created_at' => $time,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['request_id', 'kind'], 'leave_ledger_request_kind');
        $this->forge->addUniqueKey(['employee_id', 'request_key'], 'leave_ledger_replay');
        $this->forge->addKey(['tenant_id', 'company_id', 'employee_id', 'balance_year', 'type_id'], keyName: 'leave_ledger_balance');
        $this->forge->addForeignKey('type_id', 'hr_leave_types', 'id', fkName: $fk('leave_ledger_type'));
        $this->forge->addForeignKey('request_id', 'hr_leave_requests', 'id', fkName: $fk('leave_ledger_request'));
        $this->forge->createTable('hr_leave_ledger', true);

        $this->forge->addField($scope + [
            'branch_key' => $int, 'work_date' => $date, 'name' => ['type' => 'VARCHAR', 'constraint' => 100],
            'active_slot' => $int + $null, 'created_at' => $time, 'archived_at' => $time + $null,
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'branch_key', 'work_date', 'active_slot'], 'leave_holiday_active');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id'], fkName: $fk('leave_holiday_company'));
        $this->forge->createTable('hr_leave_holidays', true);

        if (! $this->db->fieldExists('leave_request_id', 'hr_attendance_leave_days')) {
            $this->forge->addColumn('hr_attendance_leave_days', ['leave_request_id' => $int + $null]);
        }
    }

    public function down(): void
    {
        throw new \RuntimeException('Preserve leave requests and ledger history and roll back application code only.');
    }
}
