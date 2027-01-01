<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Modules\Access\Models\PasswordIdentityModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Entities\User;
use DomainException;

final class AccountPassword
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function change(
        User $user,
        #[\SensitiveParameter] string $current,
        #[\SensitiveParameter] string $next,
        #[\SensitiveParameter] string $confirmation,
    ): void {
        $actor = (int) $user->id;
        if ($actor < 1 || (int) auth()->id() !== $actor || ! $user->isActivated() || $user->isBanned()) {
            throw new DomainException('Sign in again to change your password.');
        }

        $passwords = service('passwords');
        $previous = $user->getPasswordHash();
        if (! $previous || $current === '' || ! $passwords->verify($current, $previous)) {
            throw new DomainException('Your current password is incorrect.');
        }
        $replacement = self::replacement($user, $next, $confirmation);
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $actor, $previous, $replacement): void {
            if (! (new PasswordIdentityModel($this->db))->replacePassword($actor, $previous, $replacement)) {
                throw new DomainException('Your credentials changed. Sign in again before retrying.');
            }
            $admin->record($actor, 'account.password_changed', $actor, [], null, ['source' => 'account']);
        });

        session()->regenerate(true);
        self::bind($actor, $replacement, (string) $user->email);
    }

    public static function replacement(
        User $user,
        #[\SensitiveParameter] string $next,
        #[\SensitiveParameter] string $confirmation,
    ): string {
        $passwords = service('passwords');
        if ($next !== $confirmation) {
            throw new DomainException('The new passwords do not match.');
        }
        if (mb_strlen(trim($next)) < 12 || strlen($next) > 72 || str_contains($next, "\0")) {
            throw new DomainException('Use at least 12 characters and at most 72 bytes.');
        }
        if ($passwords->verify($next, $user->getPasswordHash())) {
            throw new DomainException('Choose a password different from your current password.');
        }
        if (! $passwords->check($next, $user)->isOK()) {
            throw new DomainException('Choose a stronger password. Avoid common passwords and personal details.');
        }

        return $passwords->hash($next);
    }

    public static function bind(int $actor, string $hash, string $email): void
    {
        session()->set('hrm_credential', self::fingerprint($actor, $hash, $email));
    }

    public static function matches(User $user): bool
    {
        $hash = $user->getPasswordHash();
        return $hash && hash_equals(self::fingerprint((int) $user->id, $hash, (string) $user->email), (string) session('hrm_credential'));
    }

    public static function fingerprint(int $actor, string $hash, string $email): string
    {
        return hash('sha256', $actor . ':' . $hash . ':' . strtolower($email));
    }
}
