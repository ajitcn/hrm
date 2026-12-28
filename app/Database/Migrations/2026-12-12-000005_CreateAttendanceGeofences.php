<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class CreateAttendanceGeofences extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INTEGER', 'auto_increment' => true],
            'tenant_id' => ['type' => 'INTEGER'],
            'company_id' => ['type' => 'INTEGER'],
            'branch_id' => ['type' => 'INTEGER'],
            'revision' => ['type' => 'INTEGER'],
            'enabled' => ['type' => 'TINYINT'],
            'latitude' => ['type' => 'DECIMAL', 'constraint' => '8,6', 'null' => true],
            'longitude' => ['type' => 'DECIMAL', 'constraint' => '9,6', 'null' => true],
            'radius_m' => ['type' => 'INTEGER', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['tenant_id', 'company_id', 'branch_id', 'revision'], $this->db->getPrefix() . 'hr_geofence_branch_revision');
        $this->forge->addForeignKey(['tenant_id', 'company_id'], 'hr_companies', ['tenant_id', 'id']);
        $this->forge->addForeignKey('branch_id', 'hr_branches', 'id');
        $this->forge->createTable('hr_attendance_geofences', true);

        $evidence = [];
        foreach (['in', 'out'] as $direction) {
            foreach (['geofence_id', 'distance_m', 'accuracy_m'] as $field) {
                $evidence[$direction . '_' . $field] = ['type' => 'INTEGER', 'null' => true];
            }
        }
        $this->forge->addColumn('hr_attendance_sessions', $evidence);
    }

    public function down(): void
    {
        throw new \RuntimeException('Keep location policy history and attendance evidence when rolling back.');
    }
}
