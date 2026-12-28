<?php

namespace App\Modules\Organizations\Services;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Services\EmployeeSensitiveRecords;
use App\Modules\Organizations\Models\AccessAuditModel;
use DateTimeImmutable;
use DateTimeZone;

final class AccessAuditPresenter
{
    private const EVENTS = [
        'invite.created' => ['Invitation created', 'Invitation', 'info'],
        'invite.accepted' => ['Invitation accepted', 'Invitation', 'success'],
        'invite.revoked' => ['Invitation cancelled', 'Invitation', 'danger'],
        'grant.revoked' => ['Access revoked', 'Access grant', 'danger'],
        'grant.restored' => ['Access restored', 'Access grant', 'success'],
        'grant.role_changed' => ['Access role changed', 'Access grant', 'info'],
        'grant.case_review_enabled' => ['Branch case review enabled', 'Access grant', 'success'],
        'grant.case_review_disabled' => ['Branch case review disabled', 'Access grant', 'warning'],
        'role.created' => ['Role created', 'Role', 'info'],
        'role.updated' => ['Role updated', 'Role', 'info'],
        EmployeeSensitiveRecords::REVEAL_EVENT => ['Full employee details viewed', 'Private record', 'warning'],
    ];

    public function filters(array $query, array $branches, DateTimeZone $zone, ?array $availableEvents = null, bool $companyWide = true): array
    {
        $availableEvents ??= self::EVENTS;
        $filters = [];
        foreach (['event', 'branch', 'from', 'to'] as $key) {
            $filters[$key] = is_string($query[$key] ?? null) ? $query[$key] : '';
        }
        $filters['actor'] = RecordQuery::search($query['actor'] ?? null);
        $from = $this->localDate($filters['from'], $zone);
        $to = $this->localDate($filters['to'], $zone);
        $error = match (true) {
            $filters['event'] !== '' && ! isset($availableEvents[$filters['event']]) => 'Choose an available event.',
            $filters['branch'] !== '' && ! isset($branches[$filters['branch']])
                && (! $companyWide || $filters['branch'] !== 'organization') => 'Choose a branch in this organization.',
            ($filters['from'] !== '' && $from === null) || ($filters['to'] !== '' && $to === null) => 'Enter valid dates.',
            $from !== null && $to !== null && $from > $to => 'The end date must be on or after the start date.',
            default => null,
        };
        $actorId = filter_var(ltrim($filters['actor'], '#'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $utc = new DateTimeZone('UTC');

        return [
            'filters' => $filters, 'error' => $error,
            'actions' => $filters['event'] === '' ? array_keys($availableEvents) : [$filters['event']],
            'criteria' => $filters + [
                'actorId' => $actorId === false ? null : $actorId,
                'startUtc' => $from?->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
                'endUtc' => $to?->modify('+1 day')->setTimezone($utc)->format('Y-m-d\TH:i:s\Z'),
            ],
        ];
    }

    public function directory(array $records, array $filters, DateTimeZone $zone, int $page): array
    {
        $rows = [];
        foreach (array_slice($records, 0, AccessAuditModel::PAGE_SIZE) as $row) {
            [$label, $recordType, $tone] = self::EVENTS[$row['action']];
            $details = json_decode($row['reveal_details'] ?? '', true) ?: [];
            $grantDetails = json_decode($row['grant_details'] ?? '', true) ?: [];
            $reveal = $row['action'] === EmployeeSensitiveRecords::REVEAL_EVENT;
            $subjectType = $reveal ? (! empty($details['onboarding']) ? 'Onboarding record' : 'Employee') : $recordType;
            $time = (new DateTimeImmutable($row['occurred_at'], new DateTimeZone('UTC')))->setTimezone($zone);
            $actor = (int) $row['actor_id'] === 0 ? 'System' : 'User #' . $row['actor_id'];
            if (! empty($row['actor_name'])) {
                $actor = $row['actor_name'] . ' · ' . $actor;
            }
            $rows[] = [
                'name' => $label,
                'subtitle' => EmployeeSensitiveRecords::TITLES[$details['kind'] ?? ''] ?? $recordType,
                'category' => ['badge' => $recordType, 'tone' => $tone],
                'cells' => [
                    ['date' => $time->format(DATE_ATOM), 'dateLabel' => $time->format('d-m-Y, H:i T')],
                    $actor,
                    $row['branch_name'] ?? ($row['branch_id'] === null ? 'Organization-wide' : 'Branch #' . $row['branch_id']),
                    $subjectType . ' #' . $row['subject_id'],
                    EmployeeSensitiveRecords::VIEW_REASONS[$details['reason'] ?? ''] ?? ($grantDetails['reason'] ?? ''),
                ],
            ];
        }

        $active = array_filter($filters, static fn (string $value): bool => $value !== '');
        return [
            'eventTypes' => array_map(static fn (array $event): string => $event[0], self::EVENTS),
            'activeFilterCount' => count($active),
            'pager' => ['page' => $page, 'more' => count($records) > AccessAuditModel::PAGE_SIZE, 'filters' => $active],
            'collection' => [
                'key' => 'access-history', 'heading' => 'Access and private record events', 'nameColumn' => 'Event',
                'columns' => ['Recorded at', 'Actor', 'Scope', 'Record', 'Reason'], 'rows' => $rows,
                'readOnly' => true, 'responsiveRows' => true, 'subtitleView' => 'App\Modules\Organizations\Views\audit_event_category',
                'meta' => count($rows) . (count($rows) === 1 ? ' event' : ' events') . ' on this page · ' . $zone->getName(),
                'empty' => $active === [] ? 'No access events recorded on this page.' : 'No access events match these filters on this page.',
            ],
        ];
    }

    private function localDate(string $value, DateTimeZone $zone): ?DateTimeImmutable
    {
        if (! preg_match('/\A[1-9]\d{3}-\d{2}-\d{2}\z/', $value)) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $zone);
        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
