<?php

namespace App\Modules\Employees\Services;

use App\Libraries\RecordQuery;

final class EmployeeAssetPresenter
{
    public const STATUSES = ['Outstanding', 'Returned'];

    public function prepare(array $assets, array $filters, string $path, bool $manage): array
    {
        $rows = $returnEditors = [];
        $outstanding = 0;
        foreach ($assets as $asset) {
            $open = $asset['returned_at'] === null;
            $outstanding += (int) $open;
            $status = $open ? 'Outstanding' : 'Returned';
            $tag = $asset['asset_tag'];
            $name = $asset['asset_name'];
            if (! RecordQuery::applies($filters, "$name $tag", $status)) {
                continue;
            }
            $actions = [];
            if ($open && $manage) {
                $editor = 'return-asset-' . $asset['id'];
                $returnEditors[] = ['editor' => $editor, 'asset' => "$name · $tag", 'path' => "$path/assets/{$asset['id']}/return"];
                $actions[] = [
                    'label' => 'Record return', 'ariaLabel' => "Record return for $tag",
                    'href' => "#$editor", 'editor' => true, 'quiet' => true, 'compact' => true, 'icon' => 'arrow',
                ];
            }
            $rows[] = [
                'name' => $name, 'cells' => [$tag, ['date' => $asset['assigned_on']],
                    ['badge' => $status, 'tone' => $open ? 'warning' : 'success'], $open ? '' : ['date' => $asset['returned_on']]],
                'actions' => $actions,
            ];
        }
        $count = RecordQuery::countLabel(count($rows), count($assets), 'assignment', 'assignments');
        return [
            'collection' => [
                'key' => 'employee-assets', 'heading' => 'Company assets', 'nameColumn' => 'Asset',
                'columns' => ['Asset tag', 'Assigned on', 'Status', 'Returned on'], 'rows' => $rows,
                'meta' => "$count · $outstanding outstanding", 'readOnly' => $returnEditors === [],
                'responsiveRows' => true,
                'empty' => $assets === [] ? 'No company assets have been assigned to this employee.' : 'No asset assignments match these filters.',
            ],
            'searchForm' => $filters + [
                'path' => $path, 'resetUrl' => site_url($path), 'label' => 'Asset name or tag', 'statuses' => self::STATUSES,
                'activeCount' => (int) ($filters['q'] !== '') + (int) ($filters['status'] !== ''),
            ],
            'returnEditors' => $returnEditors, 'outstanding' => $outstanding,
        ];
    }
}
