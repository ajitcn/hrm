<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreateAnnouncementDelivery extends Migration
{
    public function up(): void
    {
        $int = ['type' => 'INTEGER'];
        $time = ['type' => 'VARCHAR', 'constraint' => 25];
        $scope = ['tenant_id' => $int, 'company_id' => $int, 'employee_id' => $int];
        $prefix = 'fk_outnotice_' . substr(hash('sha256', strtolower($this->db->getPrefix())), 0, 10);
        $fk = fn (string $name): string => $this->db->DBDriver === 'SQLite3' ? '' : $prefix . '_' . $name;
        $employeeKey = array_keys($scope);
        $this->forge->addField($scope + [
            'user_id' => $int, 'email_digest' => ['type' => 'CHAR', 'constraint' => 64, 'null' => true],
            'sms' => $int, 'whatsapp' => $int, 'phone_ciphertext' => ['type' => 'TEXT', 'null' => true],
            'updated_at' => $time,
        ]);
        $this->forge->addKey($employeeKey, true);
        $this->forge->addForeignKey($employeeKey, 'hr_employees', ['tenant_id', 'company_id', 'id'], fkName: $fk('employee'));
        $this->forge->createTable('hr_announcement_delivery_preferences', true);

        $this->forge->addField($scope + [
            'announcement_id' => $int, 'user_id' => $int,
            'channel' => ['type' => 'VARCHAR', 'constraint' => 8],
            'state' => ['type' => 'VARCHAR', 'constraint' => 12],
            'reserved_at' => $time, 'completed_at' => $time + ['null' => true],
        ]);
        $this->forge->addKey([...$employeeKey, 'announcement_id', 'channel'], true);
        $this->forge->addKey(['tenant_id', 'company_id', 'announcement_id', 'state']);
        $this->forge->addForeignKey($employeeKey, 'hr_announcement_delivery_preferences', $employeeKey, fkName: $fk('preference'));
        $this->forge->addForeignKey(['tenant_id', 'company_id', 'announcement_id'],
            'hr_announcements', ['tenant_id', 'company_id', 'id'], fkName: $fk('notice'));
        $this->forge->createTable('hr_announcement_deliveries', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Retain announcement delivery and consent records.');
    }
}
