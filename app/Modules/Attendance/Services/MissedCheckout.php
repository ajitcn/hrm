<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceCorrectionModel;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class MissedCheckout extends DomainException
{
    public const MESSAGE = 'The Tap Out window has closed. Submit the actual end time for the original work date for HR approval.';

    public function __construct(public readonly int $sessionId)
    {
        parent::__construct(self::MESSAGE);
    }

    public static function expired(array $session, DateTimeImmutable $time): bool
    {
        return $time->setTimezone(new DateTimeZone($session['timezone']))->format('Y-m-d') > $session['work_date'];
    }

    public static function requestUrl(int $sessionId): string
    {
        return site_url('my-attendance/corrections') . "?session=$sessionId#correction-form";
    }

    public static function pendingBeforeTapIn(
        AttendanceCorrectionModel $corrections, array $employee, array $session, DateTimeImmutable $time,
    ): ?array {
        $today = $time->setTimezone(new DateTimeZone($employee['timezone']))->format('Y-m-d');
        if ($today <= $session['work_date'] || ! self::expired($session, $time)) {
            return null;
        }
        $pending = $corrections->pendingForSession($employee, (int) $session['id']);
        if ($pending === null || ($pending['offboarding_submitted_by'] ?? null) !== null
            || $pending['original_out_utc'] !== null || $pending['work_date'] !== $session['work_date']) {
            return null;
        }
        return $pending;
    }

    public static function reviewUrl(int $requestId): string
    {
        return site_url('my-attendance/corrections') . "?request=$requestId#correction-request-$requestId";
    }
}
