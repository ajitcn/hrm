<?php

namespace App\Modules\Attendance\Services;

use DateTimeImmutable;
use DateTimeZone;

final class AttendanceReviewPresenter
{
    public function sessions(array $sessions, array $workReportTasks): array
    {
        $rows = $reports = [];
        $utc = new DateTimeZone('UTC');
        foreach ($sessions as $session) {
            $zone = new DateTimeZone($session['timezone']);
            $local = static fn (?string $value): ?DateTimeImmutable => $value === null
                ? null : (new DateTimeImmutable($value, $utc))->setTimezone($zone);
            $tapIn = $local($session['in_utc']);
            $tapOut = $local($session['out_utc']);
            $approvedIn = $local($session['corrected_in_utc']);
            $approvedOut = $local($session['corrected_out_utc']);
            $start = $approvedIn ?? $tapIn;
            $end = $approvedOut ?? $tapOut;
            $elapsed = $start !== null && $end !== null && $end >= $start
                ? AttendanceRegisterSummary::duration(intdiv($end->getTimestamp() - $start->getTimestamp(), 60))
                : '';
            [$status, $tone] = match (true) {
                $approvedOut !== null => ['Corrected', 'info'],
                $tapOut === null && $session['open_slot'] === null => ['Missing Tap Out', 'warning'],
                $tapOut === null => ['Open', 'warning'],
                default => ['Completed', 'success'],
            };
            $date = $session['work_date'];
            $row = [
                'sessionId' => $tapIn !== null && $approvedOut === null ? (int) $session['sort_id'] : null,
                'comparison' => $approvedOut !== null ? 'Approved correction applied' : '',
                'name' => $session['employee'],
                'number' => $session['employee_number'],
                'branch' => $session['branch_name'],
                'cells' => [
                    ['date' => $date],
                    $this->punch($tapIn, $approvedIn, $date) + ['direction' => 'in'],
                    $this->punch($tapOut, $approvedOut, $date) + ['direction' => 'out'],
                    $elapsed,
                    ['badge' => $status, 'tone' => $tone],
                ],
            ];
            if ($session['work_report'] !== null && $session['work_report'] !== '') {
                $id = 'attendance-report-' . (int) $session['sort_id'];
                $reports[] = [
                    'id' => $id, 'name' => $session['employee'], 'date' => display_date($date),
                    'text' => $session['work_report'], 'updates' => $workReportTasks[$session['sort_id']] ?? [],
                ];
                $row['actions'] = [[
                    'label' => 'Work report', 'href' => '#' . $id, 'quiet' => true, 'compact' => true, 'editor' => true, 'icon' => 'file',
                    'ariaLabel' => 'Work report for ' . $session['employee'],
                ]];
            }
            $rows[] = $row;
        }

        return [
            'reports' => $reports,
            'collection' => [
                'key' => 'organization-attendance-sessions', 'heading' => 'Attendance sessions', 'nameColumn' => 'Employee',
                'columns' => ['Work date', 'Tap In', 'Tap Out', 'Elapsed', 'Status'], 'rows' => $rows,
                'identityView' => 'App\Modules\Attendance\Views\attendance_review_identity',
                'cardView' => 'App\Modules\Attendance\Views\attendance_review_card',
                'cellViews' => [1 => 'App\Modules\Attendance\Views\attendance_review_punch', 2 => 'App\Modules\Attendance\Views\attendance_review_punch'],
                'readOnly' => $reports === [], 'responsiveRows' => true,
                'empty' => 'No attendance sessions match these filters.',
                'meta' => count($rows) . (count($rows) === 1 ? ' session on this page' : ' sessions on this page'),
            ],
        ];
    }

    private function punch(?DateTimeImmutable $recorded, ?DateTimeImmutable $approved, string $workDate): array
    {
        $label = static function (DateTimeImmutable $value) use ($workDate): string {
            $date = $value->format('Y-m-d') === $workDate ? '' : $value->format('d-m-Y, ');
            return $date . $value->format('g:i a T');
        };

        return [
            'recorded' => $recorded === null ? null : ['instant' => $recorded->format(DATE_ATOM), 'label' => $label($recorded)],
            'approved' => $approved === null ? null : ['instant' => $approved->format(DATE_ATOM), 'label' => $label($approved)],
        ];
    }
}
