<?php

namespace App\Modules\Employees\Services;

use CodeIgniter\Encryption\Encryption;
use DomainException;
use Throwable;

final class EmployeeRecordEncryption
{
    public static function available(): bool
    {
        return strlen(config('Encryption')->key) >= 32;
    }

    public function seal(string $value): string
    {
        return base64_encode($this->transform('encrypt', $value));
    }

    public function open(string $value): string
    {
        $ciphertext = base64_decode($value, true);
        if ($ciphertext === false) {
            throw new DomainException('The private record could not be read.');
        }

        return $this->transform('decrypt', $ciphertext);
    }

    private function transform(string $operation, string $value): string
    {
        if (! self::available()) {
            throw new DomainException('Configure employee record encryption before using private records.');
        }

        try {
            $handler = (new Encryption())->initialize(config('Encryption'));
            $result = $handler->{$operation}($value);
            if (is_string($result)) {
                return $result;
            }
        } catch (Throwable) {
            // Encryption errors may contain provider context. Return a generic message without logging input.
        }

        throw new DomainException('The private record could not be processed with the configured encryption key.');
    }
}
