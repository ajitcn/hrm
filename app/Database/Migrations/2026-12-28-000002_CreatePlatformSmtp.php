<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class CreatePlatformSmtp extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id' => ['type' => 'INTEGER'],
            'revision' => ['type' => 'INTEGER'],
            'host' => ['type' => 'VARCHAR', 'constraint' => 253],
            'port' => ['type' => 'INTEGER'],
            'username' => ['type' => 'VARCHAR', 'constraint' => 254],
            'password_cipher' => ['type' => 'TEXT'],
            'sender' => ['type' => 'VARCHAR', 'constraint' => 254],
            'sender_name' => ['type' => 'VARCHAR', 'constraint' => 100],
            'invitations' => ['type' => 'INTEGER'],
            'announcements' => ['type' => 'INTEGER'],
            'updated_at' => ['type' => 'VARCHAR', 'constraint' => 25],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('hr_platform_smtp', true);
    }

    public function down(): void
    {
        throw new RuntimeException('Disable SMTP delivery and retain the encrypted profile during rollback.');
    }
}
