<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Modules\Access\Models\PasswordIdentityModel;
use App\Modules\Employees\Models\EmployeeContactModel;
use App\Modules\Employees\Services\EmployeeContacts;
use App\Modules\Organizations\Models\OrganizationReadModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use DomainException;

final class AccountEmail
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function change(string $email, string $confirmation, #[\SensitiveParameter] string $password): void
    {
        $user = auth()->user();
        if (! $user || ! $user->isActivated() || $user->isBanned() || ! AccountPassword::matches($user)) {
            throw new DomainException('Sign in again to change your email.');
        }
        $actor = (int) $user->id;
        $previous = (string) $user->email;
        $hash = $user->getPasswordHash();
        if (! $hash || $password === '' || ! service('passwords')->verify($password, $hash)) {
            throw new DomainException('Your current password is incorrect.');
        }
        $email = strtolower(trim($email));
        if (strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Enter a valid new email address.');
        }
        if ($email !== strtolower(trim($confirmation)) || strcasecmp($email, $previous) === 0) {
            throw new DomainException('Enter a different email and confirm it in both fields.');
        }

        $admin = new Administration($this->db);
        $admin->write(function () use ($actor, $previous, $email, $hash, $admin): void {
            $organizations = new OrganizationReadModel($this->db);
            foreach ((new EmployeeContactModel($this->db))->linkedRecords($actor) as $employee) {
                $organizations->lock($employee);
                (new EmployeeContacts($this->db, $employee, (int) $employee['id']))->reserve($email);
            }
            (new PasswordIdentityModel($this->db))->replaceOwnEmail($actor, $previous, $email, $hash);
            // Check both Shield lookups before commit without logging in or replacing the password.
            $provider = auth()->getProvider();
            $linked = $provider->findByCredentials(['email' => $email]);
            if ((int) ($linked->id ?? 0) !== $actor || ! hash_equals($hash, (string) $linked->getPasswordHash())
                || $provider->findByCredentials(['email' => $previous]) !== null) {
                throw new DomainException('Login verification failed. Your email has not changed.');
            }
            $admin->record($actor, 'account.email_changed', $actor, [], null, ['source' => 'account', 'login_verified' => true]);
        });
        session()->regenerate(true);
        AccountPassword::bind($actor, $hash, $email);
    }
}
