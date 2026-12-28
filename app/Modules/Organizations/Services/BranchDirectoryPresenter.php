<?php

namespace App\Modules\Organizations\Services;

use App\Libraries\RecordQuery;

final class BranchDirectoryPresenter
{
    public const STATUSES = ['Active', 'Archived'];

    public function prepare(array $branches, array $filters, bool $canUpdate = true, bool $canArchive = true): array
    {
        $rows = [];
        $editors = [];
        foreach ($branches as $branch) {
            $active = $branch['archived_at'] === null;
            $status = $active ? 'Active' : 'Archived';
            $name = $branch['name'];
            $address = $branch['address'] ?? '';
            $displayAddress = preg_replace('/\s+/u', ' ', $address) ?? $address;
            if (! RecordQuery::applies($filters, $name . ' ' . $branch['timezone'] . ' ' . $displayAddress, $status)) {
                continue;
            }
            $label = $active ? 'Archive' : 'Restore';
            $mapUrl = BranchLocationDetails::mapUrl($branch);
            $mapAction = $mapUrl === null ? [] : [[
                'label' => 'Google Maps', 'ariaLabel' => "Open $name in Google Maps (new tab)",
                'href' => $mapUrl, 'newTab' => true, 'icon' => 'pin', 'quiet' => true, 'compact' => true,
            ]];
            $rows[] = [
                'name' => $name,
                'subtitle' => $displayAddress,
                'cells' => [$branch['timezone'], ['badge' => $status, 'active' => $active]],
                'actions' => [
                    ...($canUpdate ? [['label' => 'Edit', 'ariaLabel' => "Edit $name", 'href' => '#edit-branch-' . $branch['id'],
                        'icon' => 'edit', 'editor' => true, 'quiet' => true, 'compact' => true]] : []),
                    ...($canArchive ? [['label' => $label, 'ariaLabel' => "$label $name", 'href' => '#branch-status-' . $branch['id'],
                        'icon' => $active ? 'archive' : 'restore', 'editor' => true, 'quiet' => true, 'compact' => true]] : []),
                    ...$mapAction,
                ],
            ];
            $editors[] = $branch + ['action' => strtolower($label), 'label' => $label];
        }
        return [
            'collection' => [
                'key' => 'branches', 'heading' => 'Branch records', 'columns' => ['Time zone', 'Status'],
                'meta' => RecordQuery::countLabel(count($rows), count($branches), 'branch', 'branches'),
                'empty' => $branches === [] ? 'No branches yet.' : 'No branches match these filters.',
                'rows' => $rows,
            ],
            'editors' => $canUpdate || $canArchive ? $editors : [], 'canUpdate' => $canUpdate, 'canArchive' => $canArchive,
        ];
    }
}
