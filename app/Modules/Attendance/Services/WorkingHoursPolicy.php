<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Services;

use DomainException;

final class WorkingHoursPolicy
{
    public static function settings(array $input, bool $branch, array $previous): array
    {
        if (! array_key_exists('hours_mode', $input)) {
            return array_intersect_key($previous, ['minimum_hours' => true]);
        }
        if ($branch && $input['hours_mode'] === 'inherit') {
            return [];
        }
        if ($input['hours_mode'] === 'off') {
            return ['minimum_hours' => null];
        }
        if ($input['hours_mode'] === 'contract') {
            $range = ['options' => ['min_range' => 1, 'max_range' => 100]];
            $full = filter_var($input['present_percent'] ?? null, FILTER_VALIDATE_INT, $range);
            $half = filter_var($input['half_percent'] ?? null, FILTER_VALIDATE_INT, $range);
            if (! $full || ! $half || $half >= $full) {
                throw new DomainException('Use whole percentages from 1 to 100. Half-day must be lower than Present.');
            }
            return ['minimum_hours' => ['mode' => 'contract', 'present_percent' => $full, 'half_percent' => $half]];
        }
        if ($input['hours_mode'] !== 'on') {
            throw new DomainException('Choose how to apply minimum working hours.');
        }
        $half = self::minutes($input['half_day_hours'] ?? null);
        $full = self::minutes($input['present_hours'] ?? null);
        if ($half >= $full) {
            throw new DomainException('The Half-day minimum must be less than the Present minimum.');
        }
        return ['minimum_hours' => ['half' => $half, 'full' => $full]];
    }

    private static function minutes(mixed $value): int
    {
        if (! is_string($value) || ! preg_match('/\A([01]?\d|2[0-3]):([0-5]\d)\z/', trim($value), $parts)
            || ((int) $parts[1] === 0 && (int) $parts[2] === 0)) {
            throw new DomainException('Enter working hours from 00:01 to 23:59 in HH:MM format.');
        }
        return (int) $parts[1] * 60 + (int) $parts[2];
    }

    public static function duration(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    public static function editor(array $settings, array $effective, bool $branch): array
    {
        $limits = $effective['minimum_hours'] ?? null;
        $contract = ($limits['mode'] ?? null) === 'contract';
        return [
            'mode' => $branch && ! array_key_exists('minimum_hours', $settings) ? 'inherit'
                : ($limits === null ? 'off' : ($contract ? 'contract' : 'on')),
            'presentPercent' => $limits['present_percent'] ?? 100,
            'halfPercent' => $limits['half_percent'] ?? 50,
            'half' => self::duration($limits['half'] ?? 240),
            'full' => self::duration($limits['full'] ?? 480),
            'summary' => match (true) {
                $limits === null => 'Disabled',
                $contract => "Contracted hours · Present ≥ {$limits['present_percent']}% · Half-day ≥ {$limits['half_percent']}%",
                default => 'Fixed hours · Present ≥ ' . self::duration($limits['full'])
                    . ' · Half-day ≥ ' . self::duration($limits['half']) . ' · Absent below ' . self::duration($limits['half']),
            },
        ];
    }

    /** Count completed intervals once. Never penalize an open shift, pending correction or approved time off. */
    public static function apply(array $daily, ?array $limits, ?int $minutes, int $now): array
    {
        $daily['absenceUnits'] = null;
        $daily['hoursComparison'] = null;
        $daily['hoursIssue'] = null;
        if ($limits === null || ! $daily['hoursEligible'] || $daily['emergencyReport'] !== null
            || ! in_array($daily['label'], ['Present', 'Absent'], true)) {
            return $daily;
        }
        if (isset($limits['issue'])) {
            $daily['label'] = 'Needs verification';
            $daily['hoursIssue'] = $limits['issue'];
            return $daily;
        }
        if ($daily['sessions'] !== [] && $minutes === null) {
            $daily['label'] = 'Needs verification';
            return $daily;
        }
        $partialLeave = $daily['leave'] !== null;
        $worked = $minutes ?? 0;
        $minimum = $partialLeave ? $limits['half'] : $limits['full'];
        if (isset($limits['target']) && $partialLeave) {
            $minimum = intdiv($limits['full'] + 1, 2);
        }
        if ($now < $daily['hoursDue']) {
            if ($worked < $minimum) {
                $daily['label'] = 'Work in progress';
            }
            return $daily;
        }
        $target = $limits['target'] ?? $limits['full'];
        $daily['hoursComparison'] = ContractWorkday::comparison(
            $partialLeave ? (isset($limits['target']) ? intdiv($target + 1, 2) : $limits['half']) : $target,
            $worked,
        );
        $daily['label'] = match (true) {
            $worked >= $minimum => 'Present',
            $partialLeave => 'Absent',
            $worked >= $limits['half'] => 'Half-day',
            default => 'Absent',
        };
        $daily['absenceUnits'] = match ($daily['label']) {
            'Present' => 0,
            'Half-day' => 1,
            default => $partialLeave ? 1 : 2,
        };
        return $daily;
    }
}
