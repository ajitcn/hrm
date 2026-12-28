<?php

namespace App\Modules\Employees\Services;

use App\Libraries\RecordQuery;

final class EmployeeDocumentDirectory
{
    public const STATUS_TONES = [
        'Current' => 'success', 'Due within 30 days' => 'warning', 'Expired' => 'danger',
        'No expiry' => 'neutral', 'Archived' => 'neutral',
    ];

    public function prepare(array $documents, string $path, array $filters, array $allowed): array
    {
        $counts = array_fill_keys(array_keys(self::STATUS_TONES), 0);
        $rows = [];
        $editors = [];
        foreach ($documents as $document) {
            $archived = $document['archived_at'] !== null;
            $status = $archived ? 'Archived' : $document['expiryStatus'];
            $counts[$status]++;
            if (! RecordQuery::applies($filters, $document['name'] . ' ' . $document['category'], $status)) {
                continue;
            }

            $id = (int) $document['id'];
            $actions = [];
            if (! $archived && $allowed['download']) {
                $actions[] = ['label' => 'Download PDF', 'href' => site_url($path . '/' . $id), 'icon' => 'file'];
            }
            if (! $archived && $allowed['update']) {
                $actions[] = ['label' => 'Edit category or expiry', 'href' => '#document-metadata-' . $id, 'icon' => 'edit', 'editor' => true];
            }
            if ($allowed['controls']) {
                $actions[] = ['label' => 'Sharing and retention', 'href' => '#document-controls-' . $id, 'icon' => 'key', 'editor' => true];
            }
            if (! $archived && ! $document['legal_hold'] && $allowed['archive']) {
                $actions[] = ['label' => 'Archive', 'href' => '#document-archive-' . $id, 'icon' => 'archive', 'editor' => true];
            }
            $tags = [];
            if (! $archived && $document['employee_visible']) {
                $tags[] = 'Shared with employee';
            }
            if ($document['legal_hold']) {
                $tags[] = 'Legal hold';
            }
            $rows[] = [
                'name' => $document['name'], 'subtitle' => $document['category'],
                'cells' => [$document['expires_on'] === null ? '' : ['date' => $document['expires_on']],
                    ['badge' => $status, 'tone' => self::STATUS_TONES[$status]], $tags],
                'actions' => $actions,
            ];
            $editors[] = $document;
        }

        return [
            'metrics' => ['Documents' => count($documents), 'Due within 30 days' => $counts['Due within 30 days'], 'Expired' => $counts['Expired']],
            'documentEditors' => $editors,
            'collection' => [
                'key' => 'employee-private-documents', 'heading' => 'Document records', 'nameColumn' => 'Document',
                'columns' => ['Expiry date', 'Status', 'Controls'], 'rows' => $rows, 'responsiveRows' => true,
                'readOnly' => ! $allowed['download'] && ! $allowed['update'] && ! $allowed['controls'] && ! $allowed['archive'],
                'meta' => RecordQuery::countLabel(count($rows), count($documents), 'document', 'documents'),
                'empty' => $documents === [] ? 'No documents yet.' : 'No documents match these filters.',
            ],
            'searchForm' => $filters + [
                'path' => $path, 'resetUrl' => site_url($path), 'label' => 'Search title or category',
                'statuses' => array_keys(self::STATUS_TONES),
                'activeCount' => (int) ($filters['q'] !== '') + (int) ($filters['status'] !== ''),
            ],
        ];
    }
}
