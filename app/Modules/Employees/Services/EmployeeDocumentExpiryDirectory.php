<?php

namespace App\Modules\Employees\Services;

use App\Libraries\RecordQuery;

final class EmployeeDocumentExpiryDirectory
{
    private const EXPIRY = ['Expired' => 'danger', 'Due within 30 days' => 'warning'];
    private const RETENTION = ['Review due' => 'warning', 'Legal hold' => 'info'];

    public function prepare(array $documents, string $path, array $query, bool $retention, array $allowed = []): array
    {
        $tones = $retention ? self::RETENTION : self::EXPIRY;
        $branches = array_column($documents, 'branch', 'branch_id');
        $categories = [];
        foreach ($documents as $document) {
            $categories[(string) ($document['category_id'] ?? 0)] = $document['category'];
        }
        natcasesort($branches);
        natcasesort($categories);

        $filters = RecordQuery::filters($query['q'] ?? null, $query['status'] ?? null, array_keys($tones));
        $filters['branch'] = is_string($query['branch'] ?? null) && isset($branches[$query['branch']]) ? $query['branch'] : '';
        $filters['category'] = is_string($query['category'] ?? null) && isset($categories[$query['category']]) ? $query['category'] : '';
        $selected = array_filter($filters, static fn (string $value): bool => $value !== '');
        $baseFilters = array_diff_key($selected, ['status' => true]);
        $view = $retention ? ['view' => 'retention'] : [];
        $url = site_url($path);
        $expiryUrl = $this->url($url, $baseFilters);
        $retentionUrl = $this->url($url, ['view' => 'retention'] + $baseFilters);
        $resetUrl = $this->url($url, $view);
        $activeFilterCount = count($selected);

        $counts = array_fill_keys(array_keys($tones), 0);
        $rows = $editors = [];
        $employeeBase = dirname($path);
        foreach ($documents as $document) {
            $employeeNumber = $document['employee_number'] ?? '';
            $searchText = implode(' ', [$document['employee_name'], $employeeNumber, $document['name'], $document['category']]);
            if (($filters['q'] !== '' && mb_stripos($searchText, $filters['q']) === false)
                || ($filters['branch'] !== '' && $filters['branch'] !== (string) $document['branch_id'])
                || ($filters['category'] !== '' && $filters['category'] !== (string) ($document['category_id'] ?? 0))) {
                continue;
            }
            $status = $document['status'];
            $counts[$status]++;
            if ($filters['status'] !== '' && $filters['status'] !== $status) {
                continue;
            }

            $employeeLabel = $document['employee_name'] . ($employeeNumber === '' ? '' : ' · ' . $employeeNumber);
            $statusCell = ['badge' => $status, 'tone' => $tones[$status]];
            $dateCell = ['date' => $document['expires_on']];
            $timing = $retention ? '' : $this->timing($document['daysUntil']);
            $actions = [[
                'label' => 'Open documents', 'ariaLabel' => 'Open documents for ' . $document['employee_name'],
                'href' => site_url($employeeBase . '/' . $document['recordPath']), 'icon' => 'file', 'compact' => true, 'quiet' => true,
            ]];
            if ($document['archived_at'] === null) {
                $recordType = $document['onboarding'] ? 'onboarding' : 'employee';
                $editor = [
                    'path' => "$path/$recordType/{$document['owner_id']}",
                    'name' => $document['name'],
                    'employee' => $employeeLabel,
                    'expiry' => $document['document_expiry'] ?? '',
                    'fields' => [
                        'document_id' => (string) $document['id'],
                        'expected_expiry' => $document['document_expiry'] ?? '',
                        'return_view' => $view['view'] ?? '', 'return_q' => $filters['q'],
                        'return_branch' => $filters['branch'], 'return_category' => $filters['category'], 'return_status' => $filters['status'],
                    ],
                ];
                $id = "document-queue-$recordType-{$document['id']}";
                if (! empty($allowed['update'])) {
                    $actions[] = ['label' => 'Update expiry date', 'href' => "#$id-expiry", 'icon' => 'calendar', 'editor' => true];
                    $editors[] = $editor + ['id' => "$id-expiry", 'action' => 'update_expiry', 'label' => 'Update expiry date', 'replacement' => false];
                }
                if (! empty($allowed['replace']) && ! $document['legal_hold']) {
                    $actions[] = ['label' => 'Upload replacement', 'href' => "#$id-replace", 'icon' => 'plus', 'editor' => true];
                    $editors[] = $editor + ['id' => "$id-replace", 'action' => 'replace', 'label' => 'Upload replacement', 'replacement' => true];
                }
            }
            $rows[] = [
                'name' => $document['name'],
                'subtitle' => $document['category'],
                'cells' => [$employeeLabel, ['badge' => $document['branch']], $dateCell + ['timing' => $timing], $statusCell],
                'dateLabel' => $retention ? 'Review date' : 'Expiry date',
                'actions' => $actions,
            ];
        }

        $links = [];
        foreach (['', ...array_keys($tones)] as $status) {
            $params = $view + $baseFilters;
            if ($status !== '') {
                $params['status'] = $status;
            }
            $links[] = [
                'label' => $status === '' ? 'All documents' : $status,
                'url' => $this->url($url, $params), 'active' => $filters['status'] === $status,
                'count' => $counts[$status] ?? array_sum($counts), 'tone' => $tones[$status] ?? null,
            ];
        }

        $collection = [
            'key' => 'employee-document-expiry',
            'heading' => $retention ? 'Retention review queue' : 'Document expiry queue',
            'meta' => RecordQuery::countLabel(count($rows), count($documents), 'document', 'documents'),
            'nameColumn' => 'Document',
            'columns' => ['Employee', 'Branch', $retention ? 'Review date' : 'Expiry date', 'Status'],
            'identityIcon' => 'file',
            'cardView' => 'App\Modules\Employees\Views\expiring_document_card',
            'cellViews' => [2 => 'App\Modules\Employees\Views\expiring_document_date'],
            'rows' => $rows,
            'responsiveRows' => true,
            'empty' => match (true) {
                $selected !== [] => 'No documents match these filters.',
                $retention => 'No documents are due for retention review.',
                default => 'No expired or upcoming employee documents.',
            },
        ];

        return compact('collection', 'links', 'branches', 'categories', 'filters', 'activeFilterCount',
            'path', 'expiryUrl', 'retentionUrl', 'resetUrl', 'retention', 'editors');
    }

    public static function returnPath(int $companyId, array $query): string
    {
        $path = "organization/$companyId/employees/expiring-documents";
        $retention = ($query['return_view'] ?? null) === 'retention';
        $filters = RecordQuery::filters(
            $query['return_q'] ?? null, $query['return_status'] ?? null, array_keys($retention ? self::RETENTION : self::EXPIRY),
        );
        $params = ($retention ? ['view' => 'retention'] : []) + array_filter($filters, static fn (string $value): bool => $value !== '');
        $branch = RecordQuery::positiveId($query['return_branch'] ?? null);
        if ($branch !== null) {
            $params['branch'] = $branch;
        }
        $category = $query['return_category'] ?? null;
        $category = $category === '0' ? 0 : RecordQuery::positiveId($category);
        if ($category !== null) {
            $params['category'] = $category;
        }
        return $path . ($params === [] ? '' : '?' . http_build_query($params));
    }

    private function url(string $path, array $params): string
    {
        return $path . ($params === [] ? '' : '?' . http_build_query($params));
    }

    private function timing(int $days): string
    {
        return match (true) {
            $days === 0 => 'Due today',
            $days === 1 => '1 day left',
            $days === -1 => '1 day overdue',
            $days < 0 => abs($days) . ' days overdue',
            default => $days . ' days left',
        };
    }
}
