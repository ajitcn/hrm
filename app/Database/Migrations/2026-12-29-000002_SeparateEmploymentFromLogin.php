<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;
use RuntimeException;

final class SeparateEmploymentFromLogin extends Migration
{
    public function up(): void
    {
        // The existing unique key still permits only one employee per linked account.
        $column = ['user_id' => ['type' => 'INTEGER', 'null' => true]];
        if ($this->db->DBDriver !== 'SQLite3') {
            $this->forge->modifyColumn('hr_employees', $column);
            return;
        }

        // SQLite otherwise rewrites references in child tables to Forge's temporary name.
        $foreign = (int) $this->db->query('PRAGMA foreign_keys')->getRowArray()['foreign_keys'];
        $legacy = (int) $this->db->query('PRAGMA legacy_alter_table')->getRowArray()['legacy_alter_table'];
        $this->db->query('PRAGMA foreign_keys = OFF');
        $this->db->query('PRAGMA legacy_alter_table = ON');
        try {
            $this->db->transBegin();
            $this->forge->modifyColumn('hr_employees', $column);
            if (! $this->db->transStatus() || $this->db->query('PRAGMA foreign_key_check')->getRowArray()) {
                throw new RuntimeException('Employee foreign key verification failed.');
            }
            $this->db->transCommit();
        } catch (\Throwable $error) {
            $this->db->transRollback();
            throw $error;
        } finally {
            $this->db->query("PRAGMA legacy_alter_table = $legacy");
            $this->db->query("PRAGMA foreign_keys = $foreign");
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Preserve employees without logins. Use a forward migration.');
    }
}
