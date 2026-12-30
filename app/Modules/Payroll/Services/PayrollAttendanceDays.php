<?php

namespace App\Modules\Payroll\Services;

use DateTimeImmutable;
use DomainException;

final class PayrollAttendanceDays
{
    public const LABELS = [
        'outside' => 'Outside employment',
        'paid' => 'Payable',
        'weekly_off' => 'Scheduled weekly off',
        'leave_half' => 'Half-day unpaid leave',
        'leave_full' => 'Full-day unpaid leave',
        'absence_half' => 'Half-day unpaid absence',
        'absence_full' => 'Full-day unpaid absence',
        'split' => 'Half-day unpaid leave + half-day unpaid absence',
    ];

    private const UNITS = [
        'outside' => [0, 0, 0], 'paid' => [2, 0, 0], 'weekly_off' => [2, 0, 0],
        'leave_half' => [2, 1, 0], 'leave_full' => [2, 2, 0],
        'absence_half' => [2, 0, 1], 'absence_full' => [2, 0, 2], 'split' => [2, 1, 1],
    ];

    public function requireLeaveDecisions(array $input, array $leaveDays): void
    {
        foreach ($leaveDays as $day => $_) {
            $code = $input['days'][$day] ?? '';
            if (! is_string($code) || ! isset(self::LABELS[$code])) {
                throw new DomainException("Choose a status for approved leave on day $day. The default for blank days does not apply.");
            }
        }
    }

    public function applyWeeklyOff(array $input, array $offDays): array
    {
        if (($input['mode'] ?? null) !== 'include') {
            return $input;
        }
        $days = $input['days'] ?? [];
        if (! is_array($days)) {
            throw new DomainException('Choose valid day classifications.');
        }
        foreach ($days as $day => $code) {
            if ($code === 'weekly_off' && ! isset($offDays[$day])) {
                throw new DomainException('The employee’s weekly-off dates changed or do not include this day.');
            }
        }
        foreach ($offDays as $day => $_) {
            $code = $days[$day] ?? '';
            if ($code === 'outside') {
                continue;
            }
            if (! in_array($code, ['', 'paid', 'weekly_off'], true)) {
                throw new DomainException('A scheduled weekly off cannot be entered as unpaid leave or absence. Check day ' . $day . '.');
            }
            $days[$day] = 'weekly_off';
        }
        $input['days'] = $days;
        return $input;
    }

    public static function hoursCode(array $rule, string $code): string
    {
        // The leave ledger identifies the portion. Payroll still decides whether that leave is paid.
        if ($rule['leave'] && in_array($code, ['leave_half', 'split'], true)) {
            return $rule['code'] === 'absence_half' ? 'split' : 'leave_half';
        }
        return $rule['code'];
    }

    public function applyHours(array $input, array $hours): array
    {
        if (($input['mode'] ?? null) !== 'include') {
            return $input;
        }
        foreach ($hours as $day => $rule) {
            $code = $input['days'][$day] ?? '';
            if ($code === 'outside') {
                continue;
            }
            if (! is_string($code)) {
                throw new DomainException('Choose valid day classifications.');
            }
            $input['days'][$day] = self::hoursCode($rule, $code);
        }
        return $input;
    }

    public function allocation(DateTimeImmutable $month, bool $pendingSetup, array $input): array
    {
        $mode = $input['mode'] ?? null;
        $empty = ['day_codes' => null, 'eligible_units' => 0, 'leave_units' => 0, 'absence_units' => 0, 'payable_units' => 0];
        if ($mode === 'exclude') {
            return $empty;
        }
        if ($mode !== 'include' || $pendingSetup) {
            throw new DomainException('A pending employee record can only be excluded. Link the employee before including them.');
        }
        $days = $input['days'] ?? [];
        $fill = $input['fill'] ?? '';
        if (! is_array($days) || ! in_array($fill, ['', 'paid', 'outside'], true)) {
            throw new DomainException('Choose valid day classifications.');
        }
        $calendar = [];
        $eligible = $leave = $absence = 0;
        for ($day = 1; $day <= (int) $month->format('t'); $day++) {
            $code = $days[$day] ?? '';
            $code = $code === '' ? $fill : $code;
            if (! is_string($code) || ! isset(self::UNITS[$code])) {
                throw new DomainException('Classify every calendar day or choose how to fill blank days.');
            }
            $calendar[$day] = $code;
            [$employed, $unpaidLeave, $unpaidAbsence] = self::UNITS[$code];
            $eligible += $employed;
            $leave += $unpaidLeave;
            $absence += $unpaidAbsence;
        }
        return [
            'day_codes' => json_encode($calendar, JSON_THROW_ON_ERROR), 'eligible_units' => $eligible,
            'leave_units' => $leave, 'absence_units' => $absence, 'payable_units' => $eligible - $leave - $absence,
        ];
    }

    public static function label(int|string $units): string
    {
        $units = (int) $units;
        return (string) intdiv($units, 2) . ($units % 2 === 1 ? '.5' : '');
    }
}
