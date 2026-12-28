<?php

namespace App\Modules\Performance\Services;

use DomainException;

final class PerformanceRating
{
    public const CRITERIA = [
        'discipline' => 'Discipline',
        'attendance' => 'Attendance',
        'behaviour' => 'Behaviour',
        'communication' => 'Way of talking with HR, managers, and senior management',
        'dedication' => 'Dedication to work',
    ];
    public const BANDS = [90 => 1500, 80 => 1200, 70 => 1000, 60 => 700, 50 => 500, 20 => 200, 0 => 0];
    public const STATES = [
        'pending' => 'Awaiting approval', 'approved' => 'Approved', 'returned' => 'Returned',
        'rejected' => 'Rejected', 'superseded' => 'Replaced',
    ];
    public const MAX_SALARY = 9_999_999_999;

    public static function canEditPending(array $review, int $actor): bool
    {
        return $review['state'] === 'pending' && (int) $review['submitted_by'] === $actor;
    }

    public static function canDecidePending(array $review, int $actor): bool
    {
        $reviewer = $review['assigned_reviewer_id'] ?? null;
        return $review['state'] === 'pending'
            && ($reviewer === null ? (int) $review['submitted_by'] !== $actor : (int) $reviewer === $actor);
    }

    public static function scores(array $input): array
    {
        $scores = [];
        foreach (self::CRITERIA as $key => $label) {
            $score = $input[$key] ?? null;
            if (! is_string($score) || preg_match('/\A(?:[0-9]|10)\z/', $score) !== 1) {
                throw new DomainException("Enter whole marks from 0 to 10 for $label.");
            }
            $scores[$key] = (int) $score;
        }
        return $scores;
    }

    public static function recommended(int $total): int
    {
        foreach (self::BANDS as $minimum => $bps) {
            if ($total * 2 >= $minimum) {
                return $bps;
            }
        }
        return 0;
    }

    public static function percentage(mixed $value): int
    {
        if (! is_string($value) || preg_match('/\A(\d{1,3})(?:\.(\d{1,2}))?\z/', $value, $parts) !== 1) {
            throw new DomainException('Enter an increment percentage from 0 to 100 with up to two decimal places.');
        }
        $bps = (int) $parts[1] * 100 + (int) str_pad($parts[2] ?? '', 2, '0');
        if ($bps > 10000) {
            throw new DomainException('Enter an increment percentage from 0 to 100.');
        }
        return $bps;
    }

    public static function amounts(?int $base, int $bps): array
    {
        if ($base === null) {
            return ['increment_minor' => $bps === 0 ? 0 : null, 'revised_minor' => null];
        }
        $increment = intdiv($base * $bps + 5000, 10000);
        return ['increment_minor' => $increment, 'revised_minor' => $base + $increment];
    }

    public static function decimal(int $value): string
    {
        return intdiv($value, 100) . '.' . str_pad((string) ($value % 100), 2, '0', STR_PAD_LEFT);
    }
}
