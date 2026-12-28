<?php

namespace App\Modules\Attendance\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class AttendanceDates
{
    private const SHIFT_HOURS = '/\A((?:[01]\d|2[0-3]):[0-5]\d)\s+–\s+((?:[01]\d|2[0-3]):[0-5]\d)(?: \(next day\))?\z/u';

    public static function sameDayShift(string $hours): bool
    {
        return preg_match(self::SHIFT_HOURS, $hours, $parts) === 1
            && $parts[1] < $parts[2] && ! str_ends_with($hours, '(next day)');
    }

    public static function requireSameDayShift(string $hours): void
    {
        if (! self::sameDayShift($hours)) {
            throw new DomainException('Choose a shift that starts and ends on the same day.');
        }
    }

    public static function validDate(string $date): bool
    {
        return preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    public static function utc(string $local, string $timezone): string
    {
        $zone = new DateTimeZone($timezone);
        $wall = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $local, new DateTimeZone('UTC'));
        if ($wall === false || $wall->format('Y-m-d\TH:i') !== $local) {
            throw new DomainException('Enter a valid local date and time.');
        }
        $timestamp = $wall->getTimestamp();
        $offsets = array_unique(array_column($zone->getTransitions($timestamp - 172800, $timestamp + 172800) ?: [], 'offset'));
        $matches = [];
        foreach ($offsets as $offset) {
            $instant = $wall->setTimestamp($timestamp - $offset);
            if ($instant->setTimezone($zone)->format('Y-m-d\TH:i') === $local) {
                $matches[] = $instant;
            }
        }
        if (count($matches) !== 1) {
            throw new DomainException('This local time is ambiguous or unavailable in the branch timezone.');
        }
        return $matches[0]->format(DATE_ATOM);
    }

    public static function shiftWindow(string $date, string $nextDate, string $hours, string $zone): ?array
    {
        if (! preg_match(self::SHIFT_HOURS, $hours, $parts)
            || $parts[1] === $parts[2]) {
            return null;
        }
        $overnight = $parts[2] < $parts[1];
        try {
            return [
                'start' => strtotime(self::utc($date . 'T' . $parts[1], $zone)),
                'end' => strtotime(self::utc(($overnight ? $nextDate : $date) . 'T' . $parts[2], $zone)),
                'overnight' => $overnight,
            ];
        } catch (DomainException) {
            return null;
        }
    }
}
