<?php

namespace App\Modules\Organizations\Services;

use DomainException;

final class ContractedHours
{
    public static function parse(mixed $value): ?int
    {
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return null;
            }
            if (preg_match('/\A(\d{1,3})(?:\.(\d{1,2}))?\z/', $value, $parts)) {
                $hours = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
                if ($hours <= 16800) {
                    return $hours;
                }
            }
        }
        throw new DomainException('Enter weekly contracted hours from 0 to 168 with up to two decimal places.');
    }

    public static function fromOrganization(array $organization): string
    {
        $hours = $organization['default_contracted_hours_hundredths'] ?? null;
        return $hours === null ? '' : self::display((int) $hours);
    }

    public static function savedOptions(array $organization): array
    {
        $hours = json_decode($organization['contracted_hours_options'] ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        return array_map(self::display(...), $hours);
    }

    public static function options(array $organization): array
    {
        return array_values(array_unique(array_filter(
            [self::fromOrganization($organization), ...self::savedOptions($organization)],
            static fn (string $value): bool => $value !== '',
        )));
    }

    public static function parseOptions(mixed $value): array
    {
        if (! is_string($value) || mb_strlen($value) > 500) {
            throw new DomainException('Enter up to 25 contracted-hours options, one value per line.');
        }
        $lines = preg_split('/\r\n|\r|\n/', $value);
        $options = array_unique(array_filter(array_map(self::parse(...), $lines), static fn (?int $hours): bool => $hours !== null));
        if (count($options) > 25) {
            throw new DomainException('Enter up to 25 contracted-hours options, one value per line.');
        }
        sort($options, SORT_NUMERIC);
        return $options;
    }

    private static function display(int $hours): string
    {
        return sprintf('%d.%02d', intdiv($hours, 100), $hours % 100);
    }
}
