<?php

namespace App\Modules\Work\Services;

use DomainException;

final class WorkInput
{
    public static function id(mixed $value, string $message): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new DomainException($message);
        }
        return $id;
    }

    public static function text(mixed $value, int $min, int $max, string $message): string
    {
        if (! is_string($value)) {
            throw new DomainException($message);
        }
        $text = trim($value);
        if (mb_strlen($text) < $min || mb_strlen($text) > $max) {
            throw new DomainException($message);
        }
        return $text;
    }
}
