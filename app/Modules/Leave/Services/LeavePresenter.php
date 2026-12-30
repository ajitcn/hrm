<?php

namespace App\Modules\Leave\Services;

final class LeavePresenter
{
    public static function year(mixed $input, int $fallback): int
    {
        return filter_var($input, FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 9998]]) ?: $fallback;
    }

    public function request(array $request, string $today): array
    {
        $days = LeaveBalances::days((int) $request['units']);
        return $request + [
            'statusLabel' => match ($request['status']) {
                'pending' => (int) ($request['route_stage'] ?? 0) === 1 ? 'Awaiting final approval' : 'Awaiting approval',
                'cancel_pending' => 'Cancellation awaiting review',
                default => ucfirst($request['status']),
            },
            'statusTone' => match ($request['status']) {
                'approved' => 'success',
                'pending', 'cancel_pending' => 'warning',
                'rejected' => 'danger',
                default => 'neutral',
            },
            'portionLabel' => LeaveSchedule::PORTIONS[$request['portion']],
            'days' => $days,
            'durationLabel' => $days . ($days === '1' ? ' day' : ' days'),
            'rangeLabel' => $request['start_date'] === $request['end_date']
                ? display_date($request['start_date']) : display_date($request['start_date']) . ' to ' . display_date($request['end_date']),
            'canCancel' => $request['status'] === 'pending' || ($request['status'] === 'approved'
                && $request['start_date'] > $today && $request['cancel_reviewed_at'] === null),
            'canReview' => in_array($request['status'], ['pending', 'cancel_pending'], true),
            'escalationDeadline' => ($request['escalation_due_at'] ?? null) === null ? null : gmdate('d-m-Y, H:i', strtotime($request['escalation_due_at'])) . ' UTC',
        ];
    }

    public function selfServiceRequest(array $request, string $today, bool $focused = false): array
    {
        $item = $this->request($request, $today);
        $reviewNotes = array_filter([
            'Your reason' => $item['reason'] ?? null,
            'First approval' => $item['first_review_reason'] ?? null,
            'Leave review' => $item['review_reason'] ?? null,
            'Your cancellation or withdrawal reason' => $item['cancel_reason'] ?? null,
            'Cancellation review' => $item['cancel_review_reason'] ?? null,
        ], static fn (?string $note): bool => trim($note ?? '') !== '');
        $reviewId = 'leave-review-' . (int) $item['id'];
        $cancelId = 'cancel-leave-' . (int) $item['id'];
        $cancelLabel = $item['status'] === 'pending' ? 'Withdraw request' : 'Request cancellation';
        $actions = [];
        if (! $focused && $reviewNotes !== []) {
            $actions[] = ['label' => 'View comments', 'href' => '#' . $reviewId, 'editor' => true, 'quiet' => true, 'compact' => true];
        }
        if ($item['canCancel']) {
            $actions[] = ['label' => $cancelLabel, 'href' => '#' . $cancelId, 'editor' => true, 'quiet' => true, 'compact' => true];
        }
        return $item + compact('reviewNotes', 'reviewId', 'cancelId', 'cancelLabel', 'actions');
    }

    public function inbox(array $requests, bool $reviewed): array
    {
        $rows = $editors = [];
        foreach ($requests as $request) {
            $item = $this->request($request, '');
            $editorId = 'review-leave-' . (int) $item['id'];
            $cancellation = $item['status'] === 'cancel_pending';
            $status = ['badge' => $item['statusLabel'], 'tone' => $item['statusTone']];
            $label = $item['canReview'] ? ($cancellation ? 'Review cancellation' : 'Review leave') : 'View request';
            $rows[] = [
                'name' => $item['employee_name'],
                'subtitle' => implode(' · ', array_filter([$item['employee_number'], $item['branch_name']])),
                'cells' => [$item['type_name'], $item['rangeLabel'], $item['durationLabel'] . ' · ' . $item['portionLabel'], $status],
                'actions' => [[
                    'label' => $label, 'href' => '#' . $editorId, 'editor' => true, 'quiet' => true, 'compact' => true,
                    'ariaLabel' => $label . ' for ' . $item['employee_name'],
                ]],
            ];
            $editors[] = [
                'id' => (int) $item['id'], 'editorId' => $editorId, 'title' => $label,
                'context' => $item['employee_name'] . ' · ' . $item['type_name'] . ' · ' . $item['rangeLabel'],
                'status' => $status, 'duration' => $item['durationLabel'] . ' · ' . $item['portionLabel'],
                'deadline' => $item['escalationDeadline'], 'expectedStatus' => $item['status'], 'canReview' => $item['canReview'],
                'approve' => $cancellation ? 'Approve cancellation' : 'Approve leave',
                'reject' => $cancellation ? 'Reject cancellation' : 'Reject leave',
                'notes' => array_filter([
                    'Request reason' => $item['reason'], 'Cancellation reason' => $item['cancel_reason'],
                    'First approval' => $item['first_review_reason'], 'Review reason' => $item['review_reason'],
                    'Cancellation review' => $item['cancel_review_reason'],
                ], static fn (?string $value): bool => $value !== null && $value !== ''),
            ];
        }
        return ['editors' => $editors, 'collection' => [
            'key' => 'leave-approvals', 'heading' => $reviewed ? 'Reviewed leave requests' : 'Leave awaiting review',
            'nameColumn' => 'Employee', 'columns' => ['Leave type', 'Dates', 'Duration', 'Status'],
            'rows' => $rows, 'meta' => count($rows) . ' on this page', 'responsiveRows' => true,
            'empty' => 'No leave requests match these filters.',
        ]];
    }

    public function ledger(array $entry): array
    {
        return $entry + [
            'days' => LeaveBalances::days((int) $entry['units']),
            'dateLabel' => display_date(substr($entry['created_at'], 0, 10)),
            'label' => match ($entry['kind']) {
                'annual_grant' => 'Annual grant',
                'opening' => 'Onboarding opening balance',
                'carry_in' => 'Carry-forward credit',
                'carry_out' => 'Year close',
                'comp_off' => 'Comp-off credit',
                'comp_xfer' => 'Comp-off across balance years',
                default => ucfirst($entry['kind']),
            },
        ];
    }

    public function adminBalances(array $balances, string $context, bool $employeeSelected): array
    {
        $rows = [];
        foreach ($balances as $balance) {
            $expiries = [];
            foreach ($balance['expiring'] as $date => $days) {
                $expiries[] = $days . ' days · ' . display_date($date);
            }
            $rows[] = [
                'name' => $balance['name'],
                'cells' => [
                    $balance['available'] ?? 'No balance required',
                    $balance['posted'] ?? '',
                    $balance['posted'] === null ? '' : $balance['pending'],
                    implode("\n", $expiries),
                    ['badge' => $balance['archived'] ? 'Archived' : 'Active', 'active' => ! $balance['archived']],
                ],
            ];
        }
        return [
            'key' => 'employee-leave-balances', 'heading' => 'Employee leave balances', 'nameColumn' => 'Leave type',
            'columns' => ['Available days', 'Posted days', 'Pending days', 'Upcoming expiry', 'Status'],
            'meta' => $context, 'rows' => $rows, 'readOnly' => true,
            'empty' => $employeeSelected ? 'No leave types are configured yet.' : 'Choose an employee in Filters to see their leave balances.',
        ];
    }

    public function adminLedger(array $ledger): array
    {
        $rows = array_map(function (array $entry): array {
            $record = $this->ledger($entry);
            return [
                'name' => $record['type_name'],
                'cells' => [$record['label'], $record['days'], ['date' => substr($record['created_at'], 0, 10)]],
            ];
        }, $ledger);
        return [
            'key' => 'employee-leave-ledger', 'heading' => 'Recent balance history', 'nameColumn' => 'Leave type',
            'columns' => ['Activity', 'Days', 'Posted on (UTC)'], 'rows' => $rows, 'meta' => null, 'readOnly' => true,
            'empty' => 'No balance changes recorded for this year.',
        ];
    }
}
