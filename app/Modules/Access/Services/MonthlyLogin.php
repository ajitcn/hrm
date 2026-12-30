<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Modules\Access\Models\MonthlyLoginModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Exceptions\LogicException;
use DateTimeImmutable;
use DateTimeZone;

final class MonthlyLogin
{
    public const COOKIE = 'hrm_month';
    public const DEADLINE = 'hrm_login_until';
    private const CHOICE = 'hrm_remember_user';

    public static function deadline(?DateTimeImmutable $now = null): int
    {
        return ($now ?? new DateTimeImmutable())->setTimezone(new DateTimeZone('Asia/Kolkata'))
            ->modify('first day of next month')->setTime(0, 0)->getTimestamp();
    }

    public static function begin(User $user, bool $remember): void
    {
        session()->set(self::DEADLINE, self::deadline());
        session()->set(self::CHOICE, $remember ? (int) $user->id : 0);
        AccountPassword::bind((int) $user->id, (string) $user->getPasswordHash(), (string) $user->email);
    }

    /** A pending email challenge must never issue a persistent login. */
    public static function finish(ResponseInterface $response): void
    {
        if (! auth('session')->loggedIn()) {
            return;
        }
        $user = auth('session')->user();
        $choice = session(self::CHOICE);
        session()->remove(self::CHOICE);
        if ($choice !== (int) $user->id || session(self::DEADLINE) !== self::deadline()) {
            $response->deleteCookie(self::COOKIE);
            return;
        }

        $selector = bin2hex(random_bytes(12));
        $validator = bin2hex(random_bytes(32));
        $expires = session(self::DEADLINE);
        (new MonthlyLoginModel())->rememberUser($user, $selector, self::digest($validator, $user), gmdate('Y-m-d H:i:s', $expires));
        self::cookie($response, "$selector:$validator", $expires);
    }

    public static function restore(string $value, ResponseInterface $response): bool
    {
        if (! preg_match('/\A([a-f0-9]{24}):([a-f0-9]{64})\z/', $value, $parts)) {
            return false;
        }
        $tokens = new MonthlyLoginModel();
        $token = $tokens->getRememberToken($parts[1]);
        $deadline = self::deadline();
        // Check the fixed deadline on the server even if the browser retains an expired cookie.
        if (! $token || $token->expires !== gmdate('Y-m-d H:i:s', $deadline)) {
            return false;
        }
        $user = auth()->getProvider()->findById($token->user_id);
        if (! $user || ! $user->isActivated() || $user->isBanned() || ! $user->getPasswordHash()
            || ! hash_equals($token->hashedValidator, self::digest($parts[2], $user))) {
            return false;
        }
        $replacement = bin2hex(random_bytes(32));
        if (! $tokens->rotate($token, self::digest($replacement, $user))) {
            return false;
        }
        try {
            auth('session')->login($user);
        } catch (LogicException) {
            // Shield requires interactive login if another account action is outstanding.
            return false;
        }
        session()->set(self::DEADLINE, $deadline);
        AccountPassword::bind((int) $user->id, (string) $user->getPasswordHash(), (string) $user->email);
        self::cookie($response, $parts[1] . ':' . $replacement, $deadline);
        return true;
    }

    private static function digest(string $validator, User $user): string
    {
        return hash('sha256', $validator . ':' . $user->id . ':' . $user->getPasswordHash() . ':' . $user->email);
    }

    private static function cookie(ResponseInterface $response, string $value, int $deadline): void
    {
        $response->setCookie(self::COOKIE, $value, max(1, $deadline - time()), '', '/', '',
            ENVIRONMENT === 'production' || config('Cookie')->secure || (! is_cli() && service('request')->isSecure()), true, 'Lax');
    }
}
