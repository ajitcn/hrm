<?php

namespace App\Modules\Approvals\Services;

use App\Libraries\RecordQuery;
use App\Modules\Attendance\Services\AttendanceDates;
use App\Modules\Attendance\Services\AttendanceCorrectionType;
use App\Modules\Attendance\Services\OvertimeRequests;
use App\Modules\Attendance\Services\WorkFromHome;
use App\Modules\Duties\Services\FieldDuties;
use App\Modules\Expenses\Services\ExpenseClaims;
use App\Modules\Work\Services\Timesheets;
use DateTimeImmutable;
use DateTimeZone;

final class ApprovalInboxPresenter
{
    private const WORK_DATE_TYPES = ['wfh', 'overtime', 'field-duty', 'timesheet'];
    private const EMPLOYEE_QUEUE_GROUPS = ['review', 'changes', 'approved'];
    private const TYPE_ICONS = [
        'leave' => 'calendar', 'correction' => 'clock', 'location' => 'pin', 'profile' => 'profile', 'task' => 'audit',
        'wfh' => 'home', 'overtime' => 'clock', 'field-duty' => 'pin', 'timesheet' => 'audit', 'expense' => 'file',
    ];

    public const TYPES = [
        'leave' => 'Leave request',
        'correction' => 'Attendance correction',
        'location' => 'Work location request',
        'profile' => 'Profile change',
        'task' => 'Task completion',
        'wfh' => 'Work from home',
        'overtime' => 'Overtime',
        'field-duty' => 'Field duty',
        'timesheet' => 'Timesheet',
        'expense' => 'Expense claim',
    ];

    private array $types;

    public function __construct(private DateTimeZone $zone, array $kinds, private string $path, private ?int $companyId = null)
    {
        $this->types = array_intersect_key(self::TYPES, array_flip($kinds));
    }

    public function filters(array $input): array
    {
        $search = RecordQuery::filters($input['q'] ?? null, $input['type'] ?? null, array_keys($this->types));
        $from = $this->date($input['from'] ?? null);
        $to = $this->date($input['to'] ?? null);
        $utc = new DateTimeZone('UTC');
        $workDate = preg_match('/\A(\d{2})-(\d{2})-(\d{4})\z/', $search['q'], $parts) === 1
            ? $this->date($parts[3] . '-' . $parts[2] . '-' . $parts[1]) : null;
        $employee = $this->companyId === null;
        $status = $input['status'] ?? '';
        return [
            'q' => $search['q'], 'type' => $search['status'], 'from' => $from?->format('Y-m-d') ?? '', 'to' => $to?->format('Y-m-d') ?? '',
            'status' => $employee && is_string($status) && isset(EmployeeRequestStatus::GROUPS[$status]) ? $status : '',
            'reference' => $employee && preg_match('/\A#?\d+\z/', $search['q']) === 1 ? RecordQuery::positiveId(ltrim($search['q'], '#')) : null,
            'workDate' => $workDate?->format('Y-m-d'),
            'fromUtc' => $from?->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
            'untilUtc' => $to?->modify('+1 day')->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    public function pageNumber(mixed $value): int
    {
        return min(100000, RecordQuery::positiveId($value) ?? 1);
    }

    public function directory(array $rows, array $filters, int $page, array $counts = []): array
    {
        $reviewer = $this->companyId !== null;
        $rowsOnPage = array_slice($rows, 0, 25);
        $label = $reviewer ? 'Pending my review' : 'Request history';
        $status = $filters['status'];
        $total = $status === '' ? array_sum($counts) : ($counts[$status] ?? 0);
        $filters = array_filter(array_intersect_key($filters, array_flip(['q', 'type', 'from', 'to', 'status'])), static fn (string $value): bool => $value !== '');
        return [
            'collection' => [
                'key' => $reviewer ? 'approvals' : 'my-requests', 'heading' => $label,
                'nameColumn' => $reviewer ? 'Employee' : 'Request',
                'columns' => $reviewer ? ['Type', 'Branch', 'Submitted', 'Status'] : ['Submitted', 'Status'],
                'responsiveRows' => true,
                ...($reviewer ? [] : [
                    'identityView' => 'App\\Modules\\Approvals\\Views\\my_request_identity',
                    'cardView' => 'App\\Modules\\Approvals\\Views\\my_request_card',
                ]),
                'rows' => array_map($this->row(...), $rowsOnPage),
                'meta' => $reviewer ? count($rowsOnPage) . (count($rowsOnPage) === 1 ? ' request' : ' requests') . ' on this page'
                    : RecordQuery::countLabel(count($rowsOnPage), $total, 'request', 'requests'),
                'empty' => $filters !== [] ? 'No requests match these filters.' : ($reviewer ? 'No requests are waiting for your review.' : 'Your submitted requests will appear here.'),
            ],
            'search' => [
                'path' => $this->path, 'types' => $this->types, 'filters' => $filters, 'activeCount' => count($filters),
                'placeholder' => $reviewer ? 'Employee, branch, date or task' : 'Work date, task title or request #',
                'statuses' => $reviewer ? [] : array_map(static fn (array $group): string => $group['label'], EmployeeRequestStatus::GROUPS),
                'resetUrl' => site_url($this->path),
            ],
            'pager' => ['page' => $page, 'more' => count($rows) > 25, 'filters' => $filters],
            'queueLinks' => $reviewer ? $this->queueLinks($counts, $filters) : [],
            'statusLinks' => $reviewer ? [] : $this->employeeStatusLinks($counts, $filters),
        ];
    }

    private function employeeStatusLinks(array $counts, array $filters): array
    {
        $current = $filters['status'] ?? '';
        unset($filters['status']);
        $url = site_url($this->path);
        $links = [[
            'label' => 'All requests', 'count' => array_sum($counts), 'active' => $current === '',
            'url' => $filters === [] ? $url : $url . '?' . http_build_query($filters),
        ]];
        foreach (self::EMPLOYEE_QUEUE_GROUPS as $group) {
            $definition = EmployeeRequestStatus::GROUPS[$group];
            $links[] = [
                'label' => $definition['label'], 'tone' => $definition['tone'], 'count' => $counts[$group] ?? 0, 'active' => $current === $group,
                'url' => $url . '?' . http_build_query($filters + ['status' => $group]),
            ];
        }
        return $links;
    }

    private function queueLinks(array $counts, array $filters): array
    {
        $activeType = $filters['type'] ?? '';
        unset($filters['type']);
        $url = site_url($this->path);
        $links = [[
            'label' => 'All pending', 'count' => array_sum($counts), 'active' => $activeType === '',
            'url' => $filters === [] ? $url : $url . '?' . http_build_query($filters),
        ]];
        foreach ($this->types as $kind => $label) {
            $count = $counts[$kind] ?? 0;
            if ($count > 0 || $kind === $activeType) {
                $links[] = [
                    'label' => $label, 'count' => $count, 'active' => $kind === $activeType,
                    'url' => $url . '?' . http_build_query($filters + ['type' => $kind]),
                ];
            }
        }
        return count($links) > 1 ? $links : [];
    }

    private function date(mixed $value): ?DateTimeImmutable
    {
        return is_string($value) && AttendanceDates::validDate($value) && $value >= '1000-01-01' && $value < '9999-12-31'
            ? new DateTimeImmutable($value, $this->zone) : null;
    }

    private function row(array $row): array
    {
        $kind = $row['kind'];
        $type = in_array($row['status'], ['cancel_pending', 'cancel_rejected'], true) ? 'Leave cancellation' : self::TYPES[$kind];
        $status = $this->status($kind, $row['status']);
        $date = $row['submitted_at'] === null ? null
            : (new DateTimeImmutable($row['submitted_at']))->setTimezone($this->zone)->format('Y-m-d');
        $badge = ['badge' => $status, 'tone' => match ($row['status']) {
            'approved', 'reviewed', 'paid', 'settled' => 'success',
            'pending', 'completed', 'final_review', 'cancel_pending', 'returned' => 'warning',
            'rejected', 'declined', 'cancel_rejected' => 'danger',
            default => 'neutral',
        }];
        $reviewer = $this->companyId !== null;
        $title = match (true) {
            $kind === 'correction' => AttendanceCorrectionType::LABELS[$row['title']] ?? '',
            in_array($kind, self::WORK_DATE_TYPES, true) => display_date($row['title']),
            default => $row['title'],
        };
        $submitted = $date === null ? 'Date unavailable' : ['date' => $date];
        $destination = $this->destination($kind, (int) $row['request_id'], (int) $row['employee_id']);
        if ($reviewer) {
            if ($kind === 'correction' && $row['status'] === 'tracking') {
                $id = (int) $row['request_id'];
                return [
                    'name' => $row['person'], 'subtitle' => $row['blockedReason'],
                    'cells' => [$title === '' ? $type : "$type · $title", $row['branch'], $submitted,
                        ['badge' => 'Awaiting another reviewer', 'tone' => 'warning']],
                    'actions' => [['label' => 'View request', 'icon' => 'arrow', 'quiet' => true, 'compact' => true,
                        'href' => site_url('my-attendance/corrections') . "?request=$id#correction-request-$id"]],
                ];
            }
            $own = ! empty($row['ownEditor']);
            return [
                'name' => $row['person'], 'subtitle' => $own ? 'Your request' : '',
                'cells' => [$title === '' ? $type : "$type · $title", $row['branch'], $submitted, $badge],
                'actions' => [['label' => $own ? 'Approve or reject' : 'Review', 'editor' => $own,
                    'href' => $own ? '#review-correction-' . (int) $row['request_id'] : $destination,
                    'ariaLabel' => $own ? 'Approve or reject your attendance correction' : "Review $type for {$row['person']}",
                    'icon' => 'audit', 'quiet' => true, 'compact' => true]],
            ];
        }

        $group = EmployeeRequestStatus::GROUPS[$row['status_group']];
        $badge['tone'] = $group['tone'];
        $reference = '#' . $row['request_id'];
        return [
            'name' => $type, 'icon' => self::TYPE_ICONS[$kind], 'reference' => $reference,
            'subtitle' => $title === '' ? '' : match ($kind) {
                'field-duty' => 'Starts ' . $title,
                'wfh', 'overtime', 'timesheet' => 'Work date ' . $title,
                default => $title,
            },
            'cells' => [$submitted, $badge],
            'actions' => [['label' => 'View request', 'href' => $destination, 'ariaLabel' => "View $type $reference",
                'icon' => 'arrow', 'quiet' => true, 'compact' => true]],
        ];
    }

    private function status(string $kind, string $status): string
    {
        $labels = match ($kind) {
            'wfh' => WorkFromHome::STATUS,
            'overtime' => OvertimeRequests::STATUS,
            'field-duty' => FieldDuties::STATUSES,
            'timesheet' => Timesheets::STATES,
            'expense' => ExpenseClaims::STATUSES,
            default => [
                'pending' => 'Awaiting review', 'completed' => 'Awaiting review',
                'cancel_pending' => 'Cancellation awaiting review',
                'cancel_rejected' => 'Cancellation rejected',
                'final_review' => 'Awaiting final review',
                'reviewed' => 'Reviewed',
                'assigned' => 'Returned for follow-up', 'in_progress' => 'Returned for follow-up', 'blocked' => 'Returned for follow-up',
            ],
        };
        return $labels[$status] ?? ucfirst($status);
    }

    private function destination(string $kind, int $id, int $employee): string
    {
        if ($this->companyId === null) {
            return match ($kind) {
                'leave' => site_url('my-leave') . "?request=$id#leave-request-$id",
                'correction' => site_url('my-attendance/corrections') . "?request=$id#correction-request-$id",
                'location' => site_url('my-attendance/locations') . "?request=$id#location-request-$id",
                'profile' => site_url('my-profile') . "#profile-request-$id",
                'task' => site_url("my-tasks/$id"),
                'wfh' => site_url('my-wfh') . "?request=$id",
                'overtime' => site_url("my-overtime/$id"),
                'field-duty' => site_url("my-duties/$id"),
                'timesheet' => site_url('my-timesheets') . "?request=$id",
                'expense' => site_url("my-expenses/$id"),
            };
        }

        $base = "organization/{$this->companyId}";
        return match ($kind) {
            'leave' => site_url("$base/leave") . "?request=$id#review-leave-$id",
            'correction' => site_url("$base/attendance/corrections") . "?request=$id#review-correction-$id",
            'location' => site_url("$base/attendance/location/employees/$employee") . "#review-location-$id",
            'profile' => site_url("$base/employees/$employee/profile-requests") . "#profile-request-$id",
            'task' => site_url("$base/tasks/$id") . '#review-task',
            'wfh' => site_url("$base/attendance/wfh") . "?request=$id#wfh-$id",
            'overtime' => site_url("$base/attendance/overtime/$id"),
            'field-duty' => site_url("$base/duties/$id"),
            'timesheet' => site_url("$base/timesheets") . "?request=$id#timesheet-$id",
            'expense' => site_url("$base/expenses/$id"),
        };
    }
}
