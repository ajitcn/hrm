<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Employees\Services\EmployeePhoto;
use App\Modules\Leave\Services\LeaveSchedule;
use App\Modules\Employees\Services\WeeklyOffPattern;
use DateTimeImmutable;
use DateTimeZone;

final class AttendanceDashboardPresenter
{
    public function prepare(array $employee, array $summary, array $recent, ?string $employeeNumber): array
    {
        $open = $summary['open'];
        $openBreak = $summary['openBreak'];
        $date = $summary['date'];
        $assignments = $summary['assignments'];
        $profile = json_decode($employee['onboarding_profile'] ?? '', true) ?: [];
        $employmentFacts = array_filter([
            'Employee number' => $employeeNumber,
            'Department' => $assignments['department']['name'] ?? null,
            'Reporting manager' => $employee['manager_name'] ?? null,
            'Start date' => display_date($profile['start_date'] ?? null),
            'Contracted hours per week' => $profile['contracted_hours'] ?? null,
        ], static fn ($value) => $value !== null && $value !== '');
        $shift = $assignments['shift']['name'] ?? 'Unassigned';
        $shiftHours = $assignments['shift']['details'] ?? '';
        $dayOff = WeeklyOffPattern::isOff($assignments['weekly_off']['details'] ?? null, $date);
        $workDate = $date->format('Y-m-d');

        $timeline = [];
        $firstIn = null;
        $lastOut = null;
        foreach ($summary['sessions'] as $session) {
            $zone = $session['timezone'];
            $in = $this->event(empty($session['corrected']) ? 'Tap In' : 'Approved start', $session['in_utc'], $zone, $workDate);
            $firstIn ??= $in;
            $timeline[] = $in;
            foreach ($session['breaks'] as $break) {
                $timeline[] = $this->event('Break started', $break['start_utc'], $zone, $workDate);
                if ($break['end_utc'] !== null) {
                    $timeline[] = $this->event('Break ended', $break['end_utc'], $zone, $workDate);
                }
            }
            if ($session['out_utc'] !== null) {
                $out = $this->event(empty($session['corrected']) ? 'Tap Out' : 'Approved end', $session['out_utc'], $zone, $workDate);
                $lastOut = $out;
                $timeline[] = $out;
            }
        }

        $days = $summary['recordedDays'];
        $average = $summary['averageMinutes'];
        $sessionStart = $open === null ? null : $this->event('Tap In', $open['in_utc'], $open['timezone'], $workDate);
        $missedCheckout = $open !== null && MissedCheckout::expired($open, $date) ? [
            'date' => display_date($open['work_date']),
            'action' => ['label' => 'Tap Out · ' . display_date($open['work_date']), 'href' => MissedCheckout::requestUrl((int) $open['id']), 'icon' => 'edit'],
        ] : null;
        $pending = $summary['pendingCheckout'] ?? null;
        return [
            'subtitle' => $employee['company_name'] . ' · ' . $employee['branch_name'],
            'employeeName' => $employee['name'],
            'photoUrl' => base_url(EmployeePhoto::DEFAULT_IMAGE),
            'designation' => $assignments['designation']['name'] ?? null,
            'today' => $date->format('l, d-m-Y · T'),
            'asOf' => $date->format('g:i a T'),
            'workedToday' => $this->duration($summary['minutes']),
            'metrics' => [
                ...($summary['breakMinutes'] > 0 ? [
                    ['label' => 'Recorded breaks', 'value' => $this->duration($summary['breakMinutes']), 'tone' => 'amber', 'icon' => 'clock'],
                ] : []),
                ['label' => '7-day work average', 'value' => $average === null ? '—' : $this->duration($average),
                    'tone' => 'blue', 'icon' => 'calendar', 'detail' => $days === 0 ? 'No completed sessions'
                        : $days . ($days === 1 ? ' day with completed sessions' : ' days with completed sessions')],
            ],
            'shift' => $shift,
            'shiftHours' => $shiftHours,
            'dayOff' => $dayOff,
            'employmentFacts' => $employmentFacts,
            'timeline' => $timeline,
            'punches' => [
                ['direction' => 'in', 'label' => 'First Tap In', 'event' => $firstIn],
                ['direction' => 'out', 'label' => 'Last Tap Out', 'event' => $lastOut],
            ],
            'status' => $missedCheckout !== null ? 'Tap Out missed' : ($open === null ? 'Clocked out' : 'Clocked in'),
            'clockTone' => $missedCheckout !== null ? 'amber' : ($open === null ? 'neutral' : 'teal'),
            'missedCheckout' => $missedCheckout,
            'previousCheckoutReview' => $pending === null ? null : [
                'date' => display_date($pending['work_date']),
                'href' => MissedCheckout::reviewUrl((int) $pending['id']),
            ],
            'sessionStart' => $sessionStart,
            'breakStarted' => $openBreak === null ? null : $this->event('Break started', $openBreak['start_utc'], $open['timezone'])['label'],
            'sessionId' => $open === null ? null : (string) $open['id'],
            'recentSessions' => array_map(fn (array $session): array => [
                'id' => (int) $session['id'],
                'start' => $this->event(
                    isset($session['corrected_in_utc']) ? 'Approved start' : 'Tap In',
                    $session['corrected_in_utc'] ?? $session['in_utc'],
                    $session['timezone'],
                ),
                'end' => $this->recentEnd($session),
                'unfinishedLabel' => MissedCheckout::expired($session, $date) ? 'Missing Tap Out' : 'In progress',
                'report' => $session['work_report'],
                'workBranch' => $session['work_branch_name'] ?? null,
            ], $recent),
            'shortcuts' => [
                ['label' => 'Attendance calendar', 'icon' => 'calendar', 'tone' => 'teal', 'url' => site_url('my-attendance/history') . '?view=calendar'],
                ['label' => 'My requests', 'icon' => 'audit', 'tone' => 'blue', 'url' => site_url('my-requests')],
                ['label' => 'My work locations', 'icon' => 'pin', 'tone' => 'teal', 'url' => site_url('my-attendance/locations')],
                ['label' => 'My payslips', 'icon' => 'file', 'tone' => 'violet', 'url' => site_url('my-payslips')],
            ],
        ];
    }

    public function day(array $status): array
    {
        $tone = match (true) {
            in_array($status['label'], ['Absent', 'Missing checkout'], true) => 'rose',
            $status['late'] || in_array($status['label'], ['Awaiting Tap In', 'Correction pending', 'Half-day', 'Needs verification'], true) => 'amber',
            in_array($status['label'], ['Present', 'Clocked in'], true) => 'teal',
            in_array($status['label'], ['Holiday', 'On approved leave', 'Weekly off'], true) => 'violet',
            default => 'neutral',
        };
        $leave = AttendanceLeaveDays::PORTIONS[$status['leave']['portion'] ?? ''] ?? null;
        $remote = LeaveSchedule::PORTIONS[$status['remotePortion'] ?? ''] ?? null;
        return [
            'label' => $status['label'] . ($status['late'] ? ' · Late' : ''),
            'tone' => $tone,
            'notes' => array_filter([
                $status['hoursIssue'] ?? null, ContractWorkday::summary($status['hoursComparison'] ?? null),
                $status['holiday'],
                $leave === null || $status['label'] === 'On approved leave' ? null : 'Approved leave · ' . $leave,
                $remote === null ? null : 'Approved work from home · ' . $remote,
            ]),
        ];
    }

    public function leave(array $summary): array
    {
        $next = $summary['next'];
        $dates = null;
        if ($next !== null) {
            $start = new DateTimeImmutable($next['start_date']);
            $end = new DateTimeImmutable($next['end_date']);
            $dates = $start == $end ? $start->format('d-m-Y') : $start->format('d-m-Y') . ' to ' . $end->format('d-m-Y');
        }
        return [
            'pending' => $summary['pending'],
            'next' => $next === null ? null : $next['type_name'] . ' · ' . $dates,
        ];
    }

    private function recentEnd(array $session): ?array
    {
        if (isset($session['corrected_out_utc'])) {
            return $this->event('Approved end', $session['corrected_out_utc'], $session['timezone']);
        }
        return $session['out_utc'] === null ? null : $this->event('Tap Out', $session['out_utc'], $session['timezone']);
    }

    private function event(string $name, string $utc, string $zone, ?string $workDate = null): array
    {
        $local = (new DateTimeImmutable($utc))->setTimezone(new DateTimeZone($zone));
        $tone = match ($name) {
            'Tap In' => 'teal',
            'Tap Out' => 'tap-out',
            'Break started', 'Break ended' => 'amber',
            'Approved start', 'Approved end' => 'violet',
            default => 'blue',
        };
        return [
            'name' => $name, 'instant' => $utc, 'label' => $local->format('d-m-Y, g:i a T'), 'tone' => $tone,
            'timeLabel' => $local->format($local->format('Y-m-d') === $workDate ? 'g:i a T' : 'd-m-Y, g:i a T'),
        ];
    }

    private function duration(int $minutes): string
    {
        return intdiv($minutes, 60) . ' hr ' . ($minutes % 60) . ' min';
    }
}
