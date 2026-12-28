<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Services;

use App\Modules\Employees\Services\WeeklyOffPattern;
use App\Modules\Organizations\Services\ContractedHours;
use DateTimeImmutable;
use DomainException;

final class ContractWorkday
{
    /** The first later revision retains the value in force before that change. */
    public static function weekly(array $employee, array $history, string $date): ?int
    {
        $profile = json_decode($employee['onboarding_profile'] ?? '{}', true);
        $hours = $profile['contracted_hours'] ?? '';
        foreach ($history as $event) {
            if ($event['kind'] === 'contracted_hours_changed' && $event['effective_date'] > $date) {
                $hours = json_decode($event['details'], true)['from'] ?? '';
                break;
            }
        }
        try {
            return ContractedHours::parse($hours);
        } catch (DomainException) {
            return null;
        }
    }

    public static function resolve(array $policy, ?int $hundredths, ?string $pattern, DateTimeImmutable $day): array
    {
        if (! $hundredths) {
            return ['issue' => 'Set weekly contracted hours'];
        }
        if (! WeeklyOffPattern::isPreset($pattern) && WeeklyOffPattern::days($pattern) === []) {
            return ['issue' => 'Set a weekly-off pattern'];
        }

        // Spread the rounded weekly minutes over working days, including alternating Saturdays.
        $monday = $day->modify('monday this week');
        $days = [];
        for ($index = 0; $index < 7; $index++) {
            $date = $monday->modify("+$index days");
            if (! WeeklyOffPattern::isOff($pattern, $date)) {
                $days[] = $date->format('Y-m-d');
            }
        }
        $position = array_search($day->format('Y-m-d'), $days, true);
        if ($position === false) {
            return ['issue' => 'Check the work schedule'];
        }
        $minutes = intdiv($hundredths * 60 + 50, 100);
        $target = intdiv($minutes, count($days)) + (int) ($position < $minutes % count($days));
        $full = intdiv($target * $policy['present_percent'] + 99, 100);
        $half = intdiv($target * $policy['half_percent'] + 99, 100);
        if ($target >= 1440 || $half >= $full) {
            return ['issue' => 'Check contracted hours and working days'];
        }
        return compact('target', 'full', 'half');
    }

    public static function comparison(int $target, int $worked): array
    {
        return [
            'target' => $target, 'worked' => $worked,
            'shortfall' => max(0, $target - $worked), 'extra' => max(0, $worked - $target),
        ];
    }

    public static function summary(?array $time): ?string
    {
        if ($time === null) {
            return null;
        }
        $text = 'Target ' . AttendanceRegisterSummary::duration($time['target']);
        foreach (['shortfall' => 'Shortfall', 'extra' => 'Extra'] as $key => $label) {
            if ($time[$key] > 0) {
                $text .= ' · ' . $label . ' ' . AttendanceRegisterSummary::duration($time[$key]);
            }
        }
        return $text;
    }
}
