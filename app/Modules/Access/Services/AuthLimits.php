<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use CodeIgniter\Cache\Handlers\DummyHandler;
use RuntimeException;

final class AuthLimits
{
    public static function loginKey(string $ip, mixed $email): string
    {
        return 'login-account-' . $ip . '|' . (is_string($email) ? strtolower(trim($email)) : '');
    }

    public static function loginSucceeded(string $ip, mixed $email): void
    {
        self::locked(self::loginKey($ip, $email), static function (string $key): int {
            service('cache')->delete($key);
            return 0;
        });
    }

    // Serialize CI's read/modify/write on one host. Bound lock files independently of client input.
    private static function locked(string $scope, callable $operation): int
    {
        $digest = hash('sha256', $scope);
        $file = fopen(WRITEPATH . 'auth-' . substr($digest, 0, 2) . '.lock', 'c');
        if ($file === false) {
            throw new RuntimeException('Authentication lock unavailable.');
        }
        try {
            if (! flock($file, LOCK_EX) || service('cache') instanceof DummyHandler) {
                throw new RuntimeException('Authentication limits unavailable.');
            }
            return $operation('hrm-auth-' . $digest);
        } finally {
            fclose($file);
        }
    }

    public static function burst(string $scope, int $capacity): int
    {
        return self::locked($scope, static function (string $key) use ($capacity): int {
            $limiter = service('throttler');
            return $limiter->check($key, $capacity, MINUTE) ? 0 : $limiter->getTokenTime();
        });
    }

    // A token bucket refills during the challenge. Use a strict rolling window for these limits.
    public static function reserve(string $scope, int $capacity, int $seconds): int
    {
        return self::locked($scope, static function (string $key) use ($capacity, $seconds): int {
            $cache = service('cache');
            $now = time();
            $attempts = array_values(array_filter(
                $cache->get($key) ?? [],
                static fn (int $at): bool => $at > $now - $seconds
            ));
            if (count($attempts) >= $capacity) {
                return max(1, $attempts[0] + $seconds - $now);
            }
            $attempts[] = $now;
            if (! $cache->save($key, $attempts, $seconds)) {
                throw new RuntimeException('Authentication counter unavailable.');
            }
            return 0;
        });
    }
}
