<?php

namespace App\Modules\Platform\Commands;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

final class GrantSuperAdmin extends BaseCommand
{
    protected $group = 'Administration';
    protected $name = 'hrm:grant-super-admin';
    protected $description = 'Grants platform administration to an existing active Shield account.';
    protected $usage = 'hrm:grant-super-admin <account-email>';

    public function run(array $params)
    {
        $email = trim($params[0] ?? '');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            CLI::error('Usage: spark hrm:grant-super-admin <account-email>');
            return EXIT_ERROR;
        }

        $user = auth()->getProvider()->findByCredentials(['email' => $email]);
        if ($user === null) {
            CLI::error('No account found for this email. Create it with spark shield:user create -n <username> -e <email>.');
            return EXIT_ERROR;
        }
        if ($user->isBanned()) {
            CLI::error('This account is banned and cannot receive Super Admin access.');
            return EXIT_ERROR;
        }
        if (! $user->isActivated()) {
            CLI::error('This account is inactive. Activate it with spark shield:user activate -e <email>, then retry.');
            return EXIT_ERROR;
        }
        if (AdminAccess::platform($user)) {
            CLI::write('This account already has Super Admin access.');
            return EXIT_SUCCESS;
        }
        $admin = new Administration(db_connect());
        $admin->write(static function () use ($admin, $user): void {
            $user->addGroup('superadmin');
            $admin->record(0, 'platform.granted', (int) $user->id, [], null, ['role' => 'superadmin', 'via' => 'CLI']);
        });
        CLI::write('Super Admin access granted. Sign in to open the administration workspace.');
        return EXIT_SUCCESS;
    }
}
