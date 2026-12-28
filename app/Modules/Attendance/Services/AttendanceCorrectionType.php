<?php

namespace App\Modules\Attendance\Services;

final class AttendanceCorrectionType
{
    public const MISSING_DAY = 'missing_day';
    public const MISSED_TAP_IN = 'missed_tap_in';
    public const LATE_TAP_IN = 'late_tap_in';
    public const MISSED_TAP_OUT = 'missed_tap_out';
    public const OTHER = 'other';

    public const LABELS = [
        self::MISSING_DAY => 'Missing attendance for a day',
        self::MISSED_TAP_IN => 'Forgot to Tap In',
        self::LATE_TAP_IN => 'Tapped In late',
        self::MISSED_TAP_OUT => 'Forgot to Tap Out',
        self::OTHER => 'Other time correction',
    ];

    public static function label(array $request): string
    {
        if (($request['offboarding_submitted_by'] ?? null) !== null) {
            return 'Offboarding checkout';
        }
        return self::LABELS[$request['request_type'] ?? '']
            ?? ($request['session_id'] === null ? 'Missing session' : 'Correct recorded session');
    }
}
