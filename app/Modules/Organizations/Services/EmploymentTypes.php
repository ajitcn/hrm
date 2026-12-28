<?php

namespace App\Modules\Organizations\Services;

use DomainException;

final class EmploymentTypes
{
    private const STANDARD = ['Full-time', 'Part-time', 'Fixed-term', 'Contract', 'Temporary', 'Intern', 'Apprentice', 'Consultant', 'Other'];

    public static function options(array $organization): array
    {
        return json_decode($organization['employment_type_options'] ?? 'null', true, flags: JSON_THROW_ON_ERROR) ?? self::STANDARD;
    }

    public static function parse(mixed $value): array
    {
        if (! is_string($value) || ! mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > 1100) {
            throw new DomainException('Enter up to 25 employment types, one per line.');
        }
        $options = [];
        $names = array_filter(array_map('trim', preg_split('/\R/u', $value)), static fn (string $name): bool => $name !== '');
        foreach ($names as $name) {
            if (mb_strlen($name) > 40) {
                throw new DomainException('Each employment type can have up to 40 characters.');
            }
            $options[mb_strtolower($name)] ??= $name;
        }
        if (count($options) > 25) {
            throw new DomainException('Enter up to 25 employment types, one per line.');
        }
        return $options === [] ? self::STANDARD : array_values($options);
    }
}
