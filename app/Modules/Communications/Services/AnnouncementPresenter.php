<?php

namespace App\Modules\Communications\Services;

use App\Libraries\RecordQuery;
use App\Modules\Communications\Models\AnnouncementModel;
use DateTimeImmutable;
use DateTimeZone;

final class AnnouncementPresenter
{
    public const STAFF_STATES = ['Unread', 'Read'];
    public const ADMIN_STATES = ['Scheduled', 'Published', 'Archived'];
    private const TYPES = ['notice' => 'Announcement', 'policy' => 'Policy acknowledgment'];
    private const TONES = ['Scheduled' => 'info', 'Published' => 'success', 'Archived' => 'neutral', 'Unread' => 'info', 'Read' => 'neutral'];

    public function rows(array $notices, string $zone, string $now, bool $staff): array
    {
        $local = new DateTimeZone($zone);
        return array_map(static function (array $notice) use ($local, $now, $staff): array {
            $status = $staff ? ($notice['read_at'] === null ? 'Unread' : 'Read') : match (true) {
                $notice['archive_at'] !== null => 'Archived',
                $notice['publish_at'] > $now => 'Scheduled',
                default => 'Published',
            };
            $audience = array_filter([$notice['branch'] ?? '', $notice['department'] ?? '']);
            return [
                'id' => (int) $notice['id'], 'title' => $notice['title'], 'message' => $notice['message'],
                'audience' => $audience === [] ? lang('Notifications.wholeOrganization') : implode(' · ', $audience),
                'status' => lang('Notifications.states.' . $status), 'tone' => self::TONES[$status],
                'action' => $staff ? $status === 'Unread' : $status !== 'Archived',
                'policy' => (bool) ($notice['requires_ack'] ?? false),
                'acknowledged' => $staff && $status === 'Read' && ! empty($notice['requires_ack']),
                'time' => (new DateTimeImmutable($notice['publish_at']))->setTimezone($local)->format('d-m-Y, H:i T'),
                'archiveTime' => isset($notice['archive_at'])
                    ? (new DateTimeImmutable($notice['archive_at']))->setTimezone($local)->format('d-m-Y, H:i T') : null,
            ];
        }, $notices);
    }

    public function filters(array $query, bool $policyReady): array
    {
        $type = $query['type'] ?? '';
        return RecordQuery::filters($query['q'] ?? null, $query['status'] ?? null, self::ADMIN_STATES) + [
            'branch' => (string) (RecordQuery::positiveId($query['branch'] ?? null) ?? ''),
            'department' => (string) (RecordQuery::positiveId($query['department'] ?? null) ?? ''),
            'type' => $policyReady && is_string($type) && isset(self::TYPES[$type]) ? $type : '',
        ];
    }

    public function directory(
        string $path, array $announcements, array $filters, array $counts, int $page, array $branches, array $departments, bool $policyReady,
    ): array {
        $params = array_filter($filters, static fn (string $value): bool => $value !== '');
        $registerQuery = $params + ($page > 1 ? ['page' => $page] : []);
        $receiptContext = [];
        foreach ($registerQuery as $key => $value) {
            $receiptContext['from_' . $key] = $value;
        }
        $registerSuffix = self::query($registerQuery);
        $receiptSuffix = self::query($receiptContext);
        $rows = [];
        $previews = [];
        foreach ($announcements as $notice) {
            $id = $notice['id'];
            $actions = [];
            $receiptUrl = $notice['policy'] ? site_url("$path/$id/acknowledgments") . $receiptSuffix : null;
            if ($receiptUrl !== null) {
                $actions[] = ['label' => 'View acknowledgments', 'href' => $receiptUrl, 'icon' => 'audit', 'quiet' => true];
            }
            if ($notice['action']) {
                $actions[] = ['label' => 'Archive announcement', 'href' => "#archive-notice-$id", 'editor' => true, 'icon' => 'archive'];
            }
            $badge = ['badge' => $notice['status'], 'tone' => $notice['tone']];
            $type = self::TYPES[$notice['policy'] ? 'policy' : 'notice'];
            $rows[] = [
                'name' => $notice['title'], 'preview' => "#view-notice-$id", 'type' => $type,
                'cells' => [$notice['audience'], $badge, $notice['time'], $notice['policy'] ? (string) $notice['ackCount'] : ''],
                'actions' => $actions, 'statusBadge' => $badge, 'audience' => $notice['audience'],
                'time' => $notice['time'], 'policy' => $notice['policy'], 'ackCount' => $notice['ackCount'],
            ];
            $previews[] = $notice + ['statusBadge' => $badge, 'type' => $type, 'receiptUrl' => $receiptUrl,
                'archivePath' => "$path/$id/archive" . $registerSuffix];
        }
        $tabs = [];
        foreach (['' => 'All announcements'] + array_combine(self::ADMIN_STATES, self::ADMIN_STATES) as $status => $label) {
            $tabs[] = [
                'label' => $label, 'count' => $status === '' ? array_sum($counts) : (int) ($counts[$status] ?? 0),
                'current' => $status === $filters['status'],
                'href' => site_url($path) . self::query(array_filter(['status' => $status] + $filters, static fn (string $value): bool => $value !== '')),
            ];
        }
        $branchOptions = [];
        foreach ($branches as $branch) {
            $branchOptions[$branch['id']] = $branch['name'] . ($branch['archived_at'] === null ? '' : ' · Archived');
        }
        $selects = [
            'branch' => ['label' => 'Target branch', 'placeholder' => 'Any target branch', 'options' => $branchOptions, 'value' => $filters['branch']],
            'department' => ['label' => 'Target department', 'placeholder' => 'Any target department',
                'options' => array_column($departments, 'name', 'id'), 'value' => $filters['department']],
        ];
        if ($policyReady) {
            $selects['type'] = ['label' => 'Type', 'placeholder' => 'All types', 'options' => self::TYPES, 'value' => $filters['type']];
        }
        $total = $filters['status'] === '' ? array_sum($counts) : (int) ($counts[$filters['status']] ?? 0);
        return [
            'collection' => [
                'key' => 'organization-announcements', 'heading' => lang('Notifications.organizationAnnouncements'), 'nameColumn' => 'Title',
                'columns' => ['Audience', 'Status', 'Publish time', 'Acknowledgments'], 'rows' => $rows,
                'identityView' => 'App\Modules\Communications\Views\announcement_identity',
                'cardView' => 'App\Modules\Communications\Views\announcement_card',
                'meta' => RecordQuery::countLabel(count($rows), $total, 'announcement', 'announcements'),
                'empty' => $params === [] ? lang('Notifications.empty') : 'No announcements match the selected filters.',
                'responsiveRows' => true,
            ],
            'rows' => $previews, 'statusTabs' => $tabs,
            'search' => $filters + [
                'path' => $path, 'label' => lang('Notifications.searchTitle'), 'statuses' => self::ADMIN_STATES,
                'resetUrl' => site_url($path), 'activeCount' => count($params), 'selects' => $selects,
            ],
            'pager' => ['page' => $page, 'more' => $page * AnnouncementModel::PAGE_SIZE < $total, 'filters' => $params],
        ];
    }

    public static function query(array $params): string
    {
        return $params === [] ? '' : '?' . http_build_query($params);
    }

    public function acknowledgments(
        string $path, array $policy, array $receipts, string $timezone, string $now, int $total,
        int $matched, int $page, string $search, array $context,
    ): array {
        $zone = new DateTimeZone($timezone);
        $summary = $this->rows([$policy], $timezone, $now, false)[0];
        $rows = array_map(static fn (array $row): array => [
            'name' => $row['name'], 'cells' => [[
                'date' => $row['read_at'], 'dateLabel' => (new DateTimeImmutable($row['read_at']))->setTimezone($zone)->format('d-m-Y, H:i T'),
            ]],
        ], array_slice($receipts, 0, AnnouncementModel::PAGE_SIZE));
        return [
            'summary' => $summary, 'totalAcknowledgments' => $total,
            'collection' => [
                'key' => 'policy-acknowledgments', 'heading' => 'Acknowledged by', 'nameColumn' => 'Employee',
                'columns' => ['Acknowledged at'], 'rows' => $rows, 'readOnly' => true, 'responsiveRows' => true,
                'meta' => RecordQuery::countLabel(count($rows), $matched, 'employee', 'employees'),
                'empty' => $search === '' ? 'No acknowledgments recorded.' : 'No employees match this search.',
            ],
            'search' => [
                'path' => $path, 'label' => 'Employee name', 'q' => $search, 'status' => '', 'hidden' => $context,
                'activeCount' => (int) ($search !== ''), 'resetUrl' => site_url($path) . self::query($context),
            ],
            'pager' => ['page' => $page, 'more' => count($receipts) > AnnouncementModel::PAGE_SIZE,
                'filters' => ($search === '' ? [] : ['q' => $search]) + $context],
        ];
    }
}
