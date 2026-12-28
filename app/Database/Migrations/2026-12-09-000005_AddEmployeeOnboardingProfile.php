<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddEmployeeOnboardingProfile extends Migration
{
    public function up()
    {
        foreach (['hr_employee_onboarding', 'hr_employees'] as $table) {
            if (! $this->db->fieldExists('onboarding_profile', $table)) {
                $this->forge->addColumn($table, ['onboarding_profile' => ['type' => 'TEXT', 'null' => true]]);
            }
        }
    }

    public function down()
    {
        foreach (['hr_employee_onboarding', 'hr_employees'] as $table) {
            $this->forge->dropColumn($table, 'onboarding_profile');
        }
    }
}
