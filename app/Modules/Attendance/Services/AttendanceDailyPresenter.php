<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Leave\Services\LeaveSchedule;

final class AttendanceDailyPresenter
{
    public function directory(array $days, string $leaveUrl): array
    {
        $rows = $editors = [];
        $totals = ['present' => 0, 'half' => 0, 'late' => 0, 'absent' => 0, 'review' => 0];
        $reviewStatuses = ['Correction pending', 'Missing checkout', 'Schedule unavailable', 'Half-day leave · schedule unavailable'];
        $hasActions = false;
        foreach ($days as $day) {
            $present = in_array($day['label'], ['Present', 'Clocked in'], true);
            $needsReview = $day['label'] === 'Needs verification' || in_array($day['label'], $reviewStatuses, true);
            $totals['half'] += (int) ($day['label'] === 'Half-day');
            $totals['present'] += (int) $present;
            $totals['late'] += (int) $day['late'];
            $totals['absent'] += (int) ($day['label'] === 'Absent');
            $totals['review'] += (int) $needsReview;
            $tone = match (true) {
                $present => 'success',
                $day['label'] === 'Absent' => 'danger',
                $needsReview || $day['label'] === 'Half-day' => 'warning',
                in_array($day['label'], ['On approved leave', 'Scheduled', 'Awaiting Tap In'], true) => 'info',
                default => 'neutral',
            };
            $marks = [['badge' => $day['label'], 'tone' => $tone]];
            if ($day['late']) {
                $marks[] = ['badge' => 'Late arrival', 'tone' => 'warning'];
            }
            if ($day['earlyDeparture']) {
                $marks[] = ['badge' => 'Early departure', 'tone' => 'warning'];
            }
            $leave = AttendanceLeaveDays::PORTIONS[$day['leave']['portion'] ?? ''] ?? null;
            $remote = LeaveSchedule::PORTIONS[$day['remotePortion'] ?? ''] ?? null;
            $notes = array_values(array_filter([
                $day['hoursIssue'] ?? null, ContractWorkday::summary($day['hoursComparison'] ?? null),
                $leave === null ? null : 'Approved leave · ' . $leave,
                $remote === null ? null : 'Approved work from home · ' . $remote,
                $day['hasApprovedCorrection'] ? 'Approved correction' : null,
                $day['holiday'], $day['emergencyReport'],
            ]));
            $actions = [];
            if (isset($day['leave']['leave_request_id'])) {
                $actions[] = ['label' => 'View leave', 'href' => $leaveUrl, 'quiet' => true, 'compact' => true];
            } elseif ($day['canReview']) {
                $id = 'daily-leave-' . $day['id'];
                $reverse = $day['leave'] !== null;
                $label = $reverse ? 'Reverse approved leave entry' : 'Record approved leave';
                $actions[] = [
                    'label' => $reverse ? 'Reverse leave' : 'Record leave', 'ariaLabel' => $label . ' for ' . $day['name'],
                    'href' => '#' . $id, 'editor' => true, 'quiet' => true, 'compact' => true,
                ];
                $editors[] = [
                    'id' => $id, 'name' => $day['name'], 'label' => $label, 'reverse' => $reverse,
                    'fields' => $reverse ? ['action' => 'revoke', 'leave_id' => (string) $day['leave']['id']]
                        : ['action' => 'record', 'employee_id' => (string) $day['id'], 'request_key' => bin2hex(random_bytes(16))],
                ];
            }
            $hasActions = $hasActions || $actions !== [];
            $workingHours = $day['workingMinutes'] === null
                ? ($day['openSession'] ? 'Pending Tap Out' : '')
                : AttendanceRegisterSummary::duration($day['workingMinutes']);
            $rows[] = [
                'name' => $day['name'], 'number' => $day['number'], 'branch' => $day['branch'], 'actions' => $actions,
                'cells' => [
                    $marks, trim($day['shiftName'] . ' ' . $day['shiftHours']),
                    ['label' => $day['tapIn'], 'direction' => 'in'],
                    ['label' => $day['tapOut'] ?? ($day['openSession'] ? 'Pending' : null), 'direction' => 'out',
                        'pending' => $day['openSession']],
                    $workingHours, $notes,
                ],
            ];
        }

        return [
            'editors' => $editors,
            'metrics' => [
                ['label' => 'Present or clocked in', 'value' => $totals['present'], 'tone' => 'success'],
                ['label' => 'Late arrivals', 'value' => $totals['late'], 'tone' => 'warning'],
                ['label' => 'Absent', 'value' => $totals['absent'], 'tone' => 'danger'],
                ['label' => 'Half-day', 'value' => $totals['half'], 'tone' => 'warning'],
                ['label' => 'Needs review', 'value' => $totals['review'], 'tone' => 'info'],
            ],
            'collection' => [
                'key' => 'organization-attendance-daily', 'heading' => 'Employee attendance', 'nameColumn' => 'Employee',
                'columns' => ['Status', 'Shift', 'Tap In', 'Tap Out', 'Working hours', 'Notes'], 'rows' => $rows,
                'identityView' => 'App\Modules\Attendance\Views\attendance_review_identity',
                'cardView' => 'App\Modules\Attendance\Views\attendance_daily_card',
                'cellViews' => [
                    0 => 'App\Modules\Attendance\Views\attendance_daily_statuses',
                    2 => 'App\Modules\Attendance\Views\attendance_daily_punch',
                    3 => 'App\Modules\Attendance\Views\attendance_daily_punch',
                ],
                'readOnly' => ! $hasActions, 'responsiveRows' => true,
                'empty' => 'No employees match these filters.', 'meta' => count($rows) . ' on this page',
            ],
        ];
    }
}
