<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateFloatingHolidays extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $scope = ['tenant_id' => $int, 'company_id' => $int];
        $keys = array_keys($scope);
        $stamp = ['type' => 'VARCHAR', 'constraint' => 25];
        $prefix = 'fk_float_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $name;
        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'branch_key' => $int, 'work_date' => ['type' => 'DATE'], 'name' => ['type' => 'VARCHAR', 'constraint' => 120],
            'active_slot' => $int + ['null' => true], 'created_at' => $stamp, 'archived_at' => $stamp + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$keys, 'id'], 'float_holiday_scope');
        $this->forge->addUniqueKey([...$keys, 'branch_key', 'work_date', 'active_slot'], 'float_holiday_date');
        $this->forge->createTable('hr_floating_holidays', true);

        $this->forge->addField(['id' => $int + ['auto_increment' => true]] + $scope + [
            'option_id' => $int, 'employee_id' => $int, 'branch_id' => $int, 'work_date' => ['type' => 'DATE'],
            'year' => $int, 'limit_snapshot' => $int, 'active_slot' => $int + ['null' => true],
            'chosen_at' => $stamp, 'withdrawn_at' => $stamp + ['null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey([...$keys, 'employee_id', 'work_date', 'active_slot'], 'float_employee_day');
        $this->forge->addKey([...$keys, 'employee_id', 'year', 'active_slot'], keyName: 'float_annual_quota');
        foreach (['employee_id' => 'hr_employees', 'branch_id' => 'hr_branches', 'option_id' => 'hr_floating_holidays'] as $column => $target) {
            $this->forge->addForeignKey([...$keys, $column], $target, [...$keys, 'id'], fkName: $fk($column));
        }
        $this->forge->createTable('hr_floating_holiday_picks', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain floating holiday choices when rolling back the application.');
    }
}
