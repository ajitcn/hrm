<?php

namespace App\Modules\Employees\Services;

use DateTimeInterface;
use DomainException;

final class WeeklyOffPattern
{
    public const DAYS = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    public const SATURDAY_PRESET = 'Every Sunday + 2nd and 4th Saturdays';
    public const SATURDAY_MODE = 'second-fourth-saturday';

    public static function fromInput(array $input): string
    {
        $mode = $input['pattern_mode'] ?? 'weekly';
        if ($mode === self::SATURDAY_MODE) {
            return self::SATURDAY_PRESET;
        }

        $days = $input['days'] ?? [];
        if ($mode !== 'weekly' || ! is_array($days) || $days === []
            || array_filter($days, 'is_string') !== $days || array_diff($days, self::DAYS) !== []) {
            throw new DomainException('Choose a weekly-off pattern and at least one day for a weekly pattern.');
        }
        return implode(', ', array_intersect(self::DAYS, $days));
    }

    public static function days(?string $pattern): array
    {
        return array_values(array_intersect(self::DAYS, explode(', ', $pattern ?? '')));
    }

    public static function isPreset(?string $pattern): bool
    {
        return $pattern === self::SATURDAY_PRESET;
    }

    public static function isOff(?string $pattern, DateTimeInterface $date): bool
    {
        if (self::isPreset($pattern)) {
            $weekday = (int) $date->format('N');
            $occurrence = intdiv((int) $date->format('j') - 1, 7) + 1;
            return $weekday === 7 || ($weekday === 6 && in_array($occurrence, [2, 4], true));
        }
        return in_array($date->format('l'), self::days($pattern), true);
    }
}
