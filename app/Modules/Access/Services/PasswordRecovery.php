<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Modules\Access\Models\PasswordIdentityModel;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Shield\Entities\User;
use DomainException;

final class PasswordRecovery
{
    private const SESSION_KEY = 'hrm_password_recovery';
    private const INVALID = 'This reset code is incorrect or expired. Try again or request a new code.';

    public function __construct(private BaseConnection $db, private PasswordRecoveryMail $mail = new PasswordRecoveryMail())
    {
    }

    public function start(string $email): void
    {
        $this->requireGuest();
        $email = trim($email);
        if (strlen($email) > 254 || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Enter a valid sign-in email address.');
        }
        session()->remove(self::SESSION_KEY);
        $user = auth()->getProvider()->findByCredentials(['email' => $email]);
        $eligible = $this->eligible($user);
        $code = (string) random_int(10000000, 99999999);
        // An unknown address follows the same form, hashing and expiry path as a real account.
        session()->set(self::SESSION_KEY, [
            'user' => $eligible ? (int) $user->id : 0,
            'binding' => $eligible ? $this->binding($user) : '',
            'hash' => password_hash($code, PASSWORD_DEFAULT),
            'expires' => time() + 10 * MINUTE,
            'remaining' => 5,
        ]);
        if ($eligible) {
            $this->mail->schedule((string) $user->email, 'Reset your New Roots MyHr password',
                "Your password reset code is $code.\n\nEnter it in the browser where you requested it within 10 minutes."
                . "\nNever share this code. If you did not request a password reset, ignore this email.");
        }
    }

    public function pending(): bool
    {
        $state = session(self::SESSION_KEY);
        return is_array($state) && $state['expires'] > time() && $state['remaining'] > 0;
    }

    public function finish(
        #[\SensitiveParameter] string $code,
        #[\SensitiveParameter] string $password,
        #[\SensitiveParameter] string $confirmation,
    ): void {
        $this->requireGuest();
        if (! $this->pending()) {
            session()->remove(self::SESSION_KEY);
            throw new DomainException(self::INVALID);
        }
        $state = session(self::SESSION_KEY);
        if (! preg_match('/\A[0-9]{8}\z/', $code) || ! password_verify($code, $state['hash']) || ! $state['user']) {
            --$state['remaining'];
            session()->set(self::SESSION_KEY, $state);
            throw new DomainException(self::INVALID);
        }
        $user = auth()->getProvider()->findById($state['user']);
        if (! $this->eligible($user) || ! hash_equals($state['binding'], $this->binding($user))) {
            session()->remove(self::SESSION_KEY);
            throw new DomainException(self::INVALID);
        }
        $replacement = AccountPassword::replacement($user, $password, $confirmation);
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $state, $user, $replacement): void {
            // A competing reset, password change or login email change invalidates this write.
            if ($state['expires'] <= time() || ! (new PasswordIdentityModel($this->db))->replacePassword(
                $state['user'], $user->getPasswordHash(), $replacement, (string) $user->email,
            )) {
                throw new DomainException(self::INVALID);
            }
            $admin->record($state['user'], 'account.password_reset', $state['user'], [], null, ['source' => 'email_recovery']);
        });
        session()->remove(self::SESSION_KEY);
        session()->regenerate(true);
        $this->mail->schedule((string) $user->email, 'Your New Roots MyHr password was reset',
            'Your password was reset. If this was not you, contact your administrator immediately.');
    }

    private function requireGuest(): void
    {
        if (auth()->loggedIn() || auth('session')->getAuthenticator()->isPending()) {
            throw new DomainException('Return to sign-in before requesting a password reset.');
        }
    }

    private function eligible(?User $user): bool
    {
        // Shield treats activation as optional when registration is disabled. Require the stored active flag too.
        return $user !== null && $user->active && $user->isActivated() && ! $user->isBanned() && $user->getPasswordHash()
            && filter_var((string) $user->email, FILTER_VALIDATE_EMAIL);
    }

    private function binding(User $user): string
    {
        return AccountPassword::fingerprint((int) $user->id, $user->getPasswordHash(), (string) $user->email);
    }
}
