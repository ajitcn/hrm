<?php

namespace App\Modules\Employees\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Shield\Entities\User;
use RuntimeException;

final class DemoEmployee extends BaseCommand
{
    protected $group = 'Development';
    protected $name = 'hrm:demo-employee';
    protected $description = 'Creates a synthetic employee, company and branch in development.';

    public function run(array $params)
    {
        if (ENVIRONMENT !== 'development') {
            CLI::error('Demo accounts can only be created in development.');
            return EXIT_ERROR;
        }

        $suffix = bin2hex(random_bytes(4));
        $email = 'employee-' . $suffix . '@example.test';
        $password = bin2hex(random_bytes(16));
        $db = db_connect();
        $db->transException(true)->transStart();
        $users = auth()->getProvider();
        if (! $users->save(new User(['username' => 'staff_' . $suffix, 'email' => $email, 'password' => $password, 'active' => 1]))) {
            throw new RuntimeException('Could not create the synthetic user.');
        }
        $userId = $users->getInsertID();
        $db->table('hr_tenants')->insert(['name' => 'Demo tenant']);
        $tenantId = $db->insertID();
        $db->table('hr_companies')->insert(['tenant_id' => $tenantId, 'name' => 'Demo company']);
        $companyId = $db->insertID();
        $db->table('hr_branches')->insert(['tenant_id' => $tenantId, 'company_id' => $companyId, 'name' => 'Demo branch']);
        $branchId = $db->insertID();
        $db->table('hr_employees')->insert([
            'tenant_id' => $tenantId, 'company_id' => $companyId, 'branch_id' => $branchId,
            'user_id' => $userId, 'name' => 'Demo employee',
        ]);
        if (! $db->transComplete()) {
            throw new RuntimeException('Demo employee creation failed.');
        }
        CLI::write('Email: ' . $email);
        CLI::write('Password: ' . $password);
        return EXIT_SUCCESS;
    }
}
