<?php

namespace App\Modules\Helpdesk\Services;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Services\EmployeeRecordEncryption;
use App\Modules\Helpdesk\Models\SupportTicketModel;
use DateTimeImmutable;
use DateTimeZone;

final class SupportPresenter
{
    private const TONES = ['open' => 'info', 'waiting' => 'warning', 'resolved' => 'success', 'closed' => 'neutral'];

    public function filters(array $query, bool $team): array
    {
        $category = $query['category'] ?? '';
        return RecordQuery::filters($query['q'] ?? null, $query['status'] ?? null, Helpdesk::STATES) + [
            'category' => is_string($category) && isset(Helpdesk::CATEGORIES[$category]) ? $category : '',
            'branch' => $team ? (string) (RecordQuery::positiveId($query['branch'] ?? null) ?? '') : '',
        ];
    }

    public static function query(array $filters, int $page = 1): string
    {
        $params = array_filter($filters, static fn (string $value): bool => $value !== '');
        if ($page > 1) {
            $params['page'] = $page;
        }
        return $params === [] ? '' : '?' . http_build_query($params);
    }

    public function directory(string $path, array $records, array $counts, array $filters, int $page, array $branches, string $timezone): array
    {
        $crypto = new EmployeeRecordEncryption();
        $suffix = self::query($filters, $page);
        $rows = array_map(function (array $ticket) use ($path, $suffix, $timezone, $crypto): array {
            $status = $this->badge($ticket['status']);
            $requester = ['employee' => $ticket['employee'], 'branch' => $ticket['branch']];
            $category = Helpdesk::CATEGORIES[$ticket['category']];
            $updated = $this->date($ticket['updated_at'], $timezone);
            return [
                'name' => $crypto->open($ticket['subject']),
                'ref' => $this->reference((int) $ticket['id']), 'href' => site_url("$path/{$ticket['id']}") . $suffix,
                'cells' => [$requester, ['badge' => $category], $status, $updated],
            ] + compact('requester', 'category', 'status', 'updated');
        }, $records);
        $tabs = [];
        foreach (['' => 'All requests'] + array_combine(Helpdesk::STATES, Helpdesk::STATES) as $status => $label) {
            $tabs[] = [
                'label' => $label, 'count' => $status === '' ? array_sum($counts) : ($counts[$status] ?? 0),
                'current' => $status === $filters['status'],
                'href' => site_url($path) . self::query(['status' => $status] + $filters),
            ];
        }
        $selects = ['category' => [
            'label' => 'Category', 'placeholder' => 'All categories', 'options' => Helpdesk::CATEGORIES, 'value' => $filters['category'],
        ]];
        if ($branches !== []) {
            $options = [];
            foreach ($branches as $branch) {
                $options[$branch['id']] = $branch['name'] . ($branch['archived_at'] === null ? '' : ' · Archived');
            }
            $selects['branch'] = [
                'label' => 'Branch', 'placeholder' => 'All branches', 'options' => $options, 'value' => $filters['branch'],
            ];
        }
        $params = array_filter($filters, static fn (string $value): bool => $value !== '');
        $total = $filters['status'] === '' ? array_sum($counts) : ($counts[$filters['status']] ?? 0);
        return [
            'collection' => [
                'key' => 'hr-support-tickets', 'heading' => 'Requests', 'nameColumn' => 'Request',
                'columns' => ['Requester', 'Category', 'Status', 'Last updated'], 'rows' => $rows,
                'identityView' => 'App\Modules\Helpdesk\Views\request_identity',
                'cardView' => 'App\Modules\Helpdesk\Views\request_card',
                'cellViews' => ['App\Modules\Helpdesk\Views\requester'],
                'meta' => RecordQuery::countLabel(count($rows), $total, 'request', 'requests'),
                'empty' => $params === [] ? 'No helpdesk requests yet.' : 'No requests match the selected filters.',
                'readOnly' => true, 'responsiveRows' => true,
            ],
            'statusTabs' => $tabs,
            'search' => $filters + [
                'path' => $path, 'label' => 'Employee, branch, or request ID', 'placeholder' => 'e.g. HR-123',
                'activeCount' => count($params), 'statuses' => array_values(Helpdesk::STATES), 'selects' => $selects, 'resetUrl' => site_url($path),
            ],
            'pager' => ['page' => $page, 'more' => $page * SupportTicketModel::PAGE_SIZE < $total, 'filters' => $params],
        ];
    }

    public function detail(array $ticket, array $history, string $zone): array
    {
        $crypto = new EmployeeRecordEncryption();
        $messages = [];
        foreach ($history as $index => $message) {
            $employee = $message['sender'] === 'employee';
            $changed = isset($history[$index + 1]) && $message['status'] !== $history[$index + 1]['status'];
            $messages[] = [
                'sender' => $employee ? 'Employee' : 'HR helpdesk', 'role' => $employee ? 'employee' : 'hr',
                'icon' => $employee ? 'profile' : 'mail',
                'status' => $changed ? $this->badge($message['status']) : null,
                'time' => $this->date($message['recorded_at'], $zone), 'iso' => $message['recorded_at'],
                'message' => $crypto->open($message['message']),
            ];
        }
        return [
            'title' => $crypto->open($ticket['subject']), 'status' => $this->badge($ticket['status']),
            'reference' => $this->reference((int) $ticket['id']),
            'category' => Helpdesk::CATEGORIES[$ticket['category']], 'revision' => (string) $ticket['revision'],
            'employee' => $ticket['employee'], 'branch' => $ticket['branch'], 'messages' => $messages,
            'updated' => $this->date($ticket['updated_at'], $zone),
            'opened' => $messages === [] ? '' : $messages[array_key_last($messages)]['time'],
            'conversationMeta' => count($messages) . (count($messages) === 1 ? ' message' : ' messages · Latest first'),
        ];
    }

    private function reference(int $id): string
    {
        return 'HR-' . $id;
    }

    private function date(string $value, string $zone): string
    {
        return (new DateTimeImmutable($value))->setTimezone(new DateTimeZone($zone))->format('d-m-Y, H:i T');
    }

    private function badge(string $status): array
    {
        return ['badge' => Helpdesk::STATES[$status], 'tone' => self::TONES[$status]];
    }
}
