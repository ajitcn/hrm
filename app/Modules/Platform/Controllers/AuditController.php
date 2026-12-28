<?php

namespace App\Modules\Platform\Controllers;

use App\Libraries\RecordQuery;
use App\Modules\Platform\Models\PlatformReadModel;
use DateTimeImmutable;

final class AuditController extends PlatformController
{
    public function audit()
    {
        $filters = array_filter([
            'q' => RecordQuery::search($this->request->getGet('q')),
            'from' => $this->filterDate($this->request->getGet('from')),
            'to' => $this->filterDate($this->request->getGet('to')),
        ], static fn (string $value): bool => $value !== '');
        $search = [
            'path' => 'admin/audit', 'resetUrl' => site_url('admin/audit'), 'label' => 'Search action',
            'placeholder' => 'Company created, invitation accepted', 'q' => $filters['q'] ?? '',
            'activeCount' => count($filters), 'dates' => [
                'from' => ['label' => 'From date (UTC)', 'value' => $filters['from'] ?? ''],
                'to' => ['label' => 'To date (UTC)', 'value' => $filters['to'] ?? ''],
            ],
        ];

        $result = (new PlatformReadModel(db_connect()))->audit($this->pageNumber(), $filters);
        foreach ($result['events'] as &$event) {
            $event['title'] = ucfirst(str_replace(['.', '_'], ' ', $event['action']));
            $event['dateLabel'] = (new DateTimeImmutable($event['occurred_at']))->format('d-m-Y, H:i') . ' UTC';
            $event['actorLabel'] = $event['actor_id'] ? 'User #' . $event['actor_id'] : 'Console';
            [$category, $change] = array_pad(explode('.', $event['action'], 2), 2, '');
            $event['badge'] = ['badge' => match ($category) {
                'company' => 'Organization',
                'invite' => 'Invitation',
                'grant' => 'Grant',
                default => ucfirst($category),
            }, 'tone' => match ($change) {
                'created', 'accepted', 'restored' => 'success',
                'revoked' => 'danger',
                'archived' => 'warning',
                default => 'info',
            }];
        }
        unset($event);

        return $this->page('audit', $result + compact('filters', 'search'));
    }

    private function filterDate(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) {
            return '';
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        return $date !== false && $date->format('Y-m-d') === $value ? $value : '';
    }
}
