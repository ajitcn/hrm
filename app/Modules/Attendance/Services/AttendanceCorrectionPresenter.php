<?php

namespace App\Modules\Attendance\Services;

use DateTimeImmutable;
use DateTimeZone;

final class AttendanceCorrectionPresenter
{
    public const STATUS_LABELS = ['pending' => 'Awaiting review', 'approved' => 'Approved', 'rejected' => 'Rejected', 'superseded' => 'Superseded'];

    public function personalList(array $requests, string $status): array
    {
        $counts = array_count_values(array_column($requests, 'status'));
        $rows = [];
        foreach ($requests as $request) {
            if ($status !== '' && $status !== $request['status']) {
                continue;
            }
            $rows[] = $this->request($request) + [
                'detailsId' => 'correction-detail-' . (int) $request['id'],
            ];
        }
        return ['requests' => $rows, 'counts' => $counts, 'recentCount' => count($requests)];
    }

    public function request(array $request): array
    {
        $zone = new DateTimeZone($request['timezone']);
        $format = static fn (string $utc): string => (new DateTimeImmutable($utc))->setTimezone($zone)->format('d-m-Y, g:i a T');
        // Keep the date visible for historical punches outside the displayed work day.
        $clock = static function (string $utc) use ($zone, $request): string {
            $local = (new DateTimeImmutable($utc))->setTimezone($zone);
            return $local->format($local->format('Y-m-d') === $request['work_date'] ? 'g:i a' : 'd-m-Y, g:i a T');
        };
        $offboarding = ($request['offboarding_submitted_by'] ?? null) !== null;
        return $request + [
            'dateLabel' => display_date($request['work_date']),
            'zoneLabel' => (new DateTimeImmutable($request['in_utc']))->setTimezone($zone)->format('T'),
            'timeLabel' => $request['status'] === 'approved' ? 'Approved' : 'Requested',
            'submittedLabel' => $format($request['created_at']),
            'originalStart' => isset($request['recorded_in_utc']) ? $clock($request['recorded_in_utc']) : 'Missing',
            // Use the checkout captured at submission even if the original session later changed.
            'originalEnd' => isset($request['original_out_utc']) ? $clock($request['original_out_utc']) : 'Missing',
            'proposedStart' => $clock($request['in_utc']),
            'proposedEnd' => $clock($request['out_utc']),
            'typeLabel' => AttendanceCorrectionType::label($request),
            'reasonLabel' => isset($request['staff_submitted_by']) ? 'Reviewer’s reason' : ($offboarding ? 'Offboarding reason' : 'Employee’s reason'),
            'personalStatus' => self::STATUS_LABELS[$request['status']] ?? ucfirst($request['status']),
            'statusTone' => match ($request['status']) {
                'approved' => 'success',
                'pending' => 'warning',
                'rejected' => 'danger',
                default => 'neutral',
            },
            'decisionTime' => isset($request['decided_at']) ? $format($request['decided_at']) : null,
        ];
    }

    public function missedCheckoutForm(array $session): array
    {
        $localStart = (new DateTimeImmutable($session['in_utc']))->setTimezone(new DateTimeZone($session['timezone']));
        $date = $session['work_date'];
        $nextMinute = $localStart->modify('+1 minute');
        return [
            'dateLabel' => display_date($date),
            'start' => $localStart->format('Y-m-d\TH:i'),
            'sessionId' => (string) $session['id'],
            'timeLabel' => $localStart->format('H:i T'),
            'earliestTime' => $nextMinute->format('Y-m-d') === $date ? $nextMinute->format('H:i') : null,
        ];
    }

    public function reviewDirectory(array $requests, bool $reviewed, int $actor): array
    {
        $rows = $editors = [];
        foreach ($requests as $request) {
            $id = 'review-correction-' . (int) $request['id'];
            $rows[] = [
                'name' => $request['employee_name'], 'subtitle' => $request['branch_name'] ?? '',
                'cells' => [
                    ['date' => $request['work_date']], $request['typeLabel'],
                    ['in' => $request['originalStart'], 'out' => $request['originalEnd']],
                    ['in' => $request['proposedStart'], 'out' => $request['proposedEnd']],
                    ['badge' => self::STATUS_LABELS[$request['status']], 'tone' => $request['statusTone']],
                ],
                'actions' => [[
                    'label' => $reviewed ? 'View decision' : 'Review', 'href' => '#' . $id,
                    'quiet' => true, 'compact' => true, 'editor' => true, 'icon' => 'audit',
                    'ariaLabel' => ($reviewed ? 'View decision for ' : 'Review correction for ') . $request['employee_name'],
                ]],
            ];
            $editors[] = $request + [
                'editorId' => $id,
                'canDecide' => (int) ($request['offboarding_submitted_by'] ?? $request['staff_submitted_by'] ?? 0) !== $actor,
                'ownRequest' => (int) $request['user_id'] === $actor,
                'selfReviewed' => (int) ($request['reviewer_id'] ?? 0) === (int) $request['user_id'],
            ];
        }

        return [
            'editors' => $editors,
            'collection' => [
                'key' => 'attendance-correction-queue', 'heading' => $reviewed ? 'Reviewed corrections' : 'Corrections awaiting review',
                'nameColumn' => 'Employee', 'columns' => ['Work date', 'Request type', 'Recorded times', 'Requested times', 'Status'],
                'cellViews' => [
                    2 => 'App\Modules\Attendance\Views\correction_punches',
                    3 => 'App\Modules\Attendance\Views\correction_punches',
                ],
                'rows' => $rows, 'responsiveRows' => true, 'meta' => count($rows) . ' on this page',
                'empty' => $reviewed ? 'No reviewed corrections match this view.' : 'No correction requests match this queue.',
            ],
        ];
    }
}
