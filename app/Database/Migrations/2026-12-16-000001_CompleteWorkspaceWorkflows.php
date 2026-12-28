<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CompleteWorkspaceWorkflows extends Migration
{
    public function up(): void
    {
        $id = ['type' => 'INTEGER'];
        $time = ['type' => 'VARCHAR', 'constraint' => 25];
        $date = ['type' => 'DATE'];
        $status = ['type' => 'VARCHAR', 'constraint' => 18];
        $text = ['type' => 'TEXT'];
        $this->create('hr_timesheets', [
            'employee_id' => $id, 'branch_id' => $id, 'project_id' => $id + ['null' => true],
            'work_date' => $date, 'minutes' => $id, 'description' => $text, 'status' => $status,
            'timezone' => ['type' => 'VARCHAR', 'constraint' => 64],
            'request_key' => ['type' => 'CHAR', 'constraint' => 32],
            'submitted_at' => $time, 'reviewer_id' => $id + ['null' => true],
            'reviewed_at' => $time + ['null' => true], 'review_reason' => $text + ['null' => true],
        ], ['timesheet_request' => ['tenant_id', 'company_id', 'employee_id', 'request_key']], [
            'timesheet_branch_queue' => ['tenant_id', 'company_id', 'branch_id', 'status', 'work_date'],
            'timesheet_employee_day' => ['tenant_id', 'company_id', 'employee_id', 'work_date'],
        ]);
        $this->create('hr_employee_milestone_preferences', [
            'employee_id' => $id, 'birthday' => ['type' => 'SMALLINT', 'default' => 0],
            'anniversary' => ['type' => 'SMALLINT', 'default' => 0],
        ], ['milestone_employee' => ['tenant_id', 'company_id', 'employee_id']]);
        $this->create('hr_employee_thanks', [
            'sender_id' => $id, 'recipient_id' => $id, 'kind' => $status,
            'posted_on' => $date, 'posted_at' => $time,
        ], ['thanks_sender_recipient_day' => ['tenant_id', 'company_id', 'sender_id', 'recipient_id', 'kind', 'posted_on']], [
            'thanks_recipient_day' => ['tenant_id', 'company_id', 'recipient_id', 'posted_on'],
        ]);
        $this->create('hr_employee_tax_certificates', [
            'employee_id' => $id, 'country' => ['type' => 'CHAR', 'constraint' => 2],
            'period_start' => $date, 'period_end' => $date, 'version' => $id,
            'state' => $status, 'reference' => ['type' => 'VARCHAR', 'constraint' => 80],
            'ciphertext' => ['type' => 'MEDIUMTEXT'], 'preparer_id' => $id, 'created_at' => $time,
            'reviewer_id' => $id + ['null' => true], 'reviewed_at' => $time + ['null' => true],
        ], ['tax_certificate_period_version' => ['tenant_id', 'company_id', 'employee_id', 'country', 'period_start', 'period_end', 'version']]);
        $this->create('hr_attendance_followups', [
            'branch_id' => $id, 'work_date' => $date, 'captured_at' => $time,
            'waiting' => $id, 'absent' => $id, 'missing_checkout' => $id,
        ], ['attendance_followup_branch_day' => ['tenant_id', 'company_id', 'branch_id', 'work_date']]);

        $this->add('hr_announcements', 'requires_ack', ['type' => 'SMALLINT', 'default' => 0]);
        $this->add('hr_tenant_delivery_profiles', 'enforce_plan', ['type' => 'SMALLINT', 'default' => 0]);
        $this->add('hr_tenant_delivery_profiles', 'plan_modules', $text + ['null' => true]);
        $index = $this->db->DBPrefix . 'employees_tenant_active';
        if (! isset($this->db->getIndexData('hr_employees')[$index])) {
            $this->forge->addKey(['tenant_id', 'active'], false, false, $index);
            $this->forge->processIndexes('hr_employees');
        }
        $this->db->resetDataCache();
    }

    private function create(string $table, array $fields, array $unique, array $indexes = []): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INTEGER', 'auto_increment' => true],
            'tenant_id' => ['type' => 'INTEGER'],
            'company_id' => ['type' => 'INTEGER'],
        ] + $fields);
        $this->forge->addKey('id', true);
        foreach ($unique as $name => $columns) {
            $this->forge->addUniqueKey($columns, $this->db->DBPrefix . $name);
        }
        foreach ($indexes as $name => $columns) {
            $this->forge->addKey($columns, keyName: $this->db->DBPrefix . $name);
        }
        $this->forge->createTable($table, true);
    }

    private function add(string $table, string $name, array $field): void
    {
        if (! $this->db->fieldExists($name, $table)) {
            $this->forge->addColumn($table, [$name => $field]);
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Retain timesheets, policy acknowledgements and private payroll records.');
    }
}
