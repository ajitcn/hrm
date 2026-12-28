<?php

namespace App\Modules\Attendance\Services;

use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class AttendanceLocationPeriod
{
    public static function dates(string $start, string $end): array
    {
        if ($start === '' && $end === '') {
            return ['starts_on' => null, 'ends_on' => null];
        }
        foreach ([$start, $end] as $date) {
            if (! AttendanceDates::validDate($date) || $date < '1000-01-01') {
                throw new DomainException('Enter a valid start and end date for a temporary location.');
            }
        }
        if ($end < $start || $end === '9999-12-31') {
            throw new DomainException('Choose an end date on or after the start date.');
        }

        return ['starts_on' => $start, 'ends_on' => $end];
    }

    public static function window(array $dates, string $timezone): array
    {
        if ($dates['starts_on'] === null) {
            return ['starts_at' => null, 'expires_at' => null, 'period_timezone' => null];
        }
        $zone = new DateTimeZone($timezone);
        $start = new DateTimeImmutable($dates['starts_on'], $zone);
        $nextDay = (new DateTimeImmutable($dates['ends_on'], new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d');
        $end = new DateTimeImmutable($nextDay, $zone);
        if ($end <= $start || $start->format('Y-m-d') !== $dates['starts_on']) {
            throw new DomainException('Select a valid location period in the branch time zone.');
        }

        return [
            'starts_at' => self::utc($start),
            'expires_at' => self::utc($end),
            'period_timezone' => $timezone,
        ];
    }

    public static function display(array $rule): array
    {
        if (empty($rule['starts_at'])) {
            return ['starts_on' => null, 'ends_on' => null];
        }
        $zone = new DateTimeZone($rule['period_timezone']);
        $start = (new DateTimeImmutable($rule['starts_at']))->setTimezone($zone);
        $end = (new DateTimeImmutable($rule['expires_at']))->modify('-1 second')->setTimezone($zone);
        return ['starts_on' => $start->format('Y-m-d'), 'ends_on' => $end->format('Y-m-d')];
    }

    public static function status(array $rule, string $now): string
    {
        if (! $rule['enabled']) {
            return 'Off';
        }
        if ($rule['starts_at'] !== null && $rule['starts_at'] > $now) {
            return 'Scheduled';
        }
        if ($rule['expires_at'] !== null && $rule['expires_at'] <= $now) {
            return 'Expired';
        }
        return 'Enabled';
    }

    public static function utc(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
