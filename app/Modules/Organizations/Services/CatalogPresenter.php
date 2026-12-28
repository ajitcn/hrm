<?php

namespace App\Modules\Organizations\Services;

use App\Libraries\RecordQuery;
use App\Modules\Employees\Services\WeeklyOffPattern;

final class CatalogPresenter
{
    private const TITLES = [
        'weekly_off' => 'Weekly off patterns', 'attendance' => 'Attendance policies',
        'leave' => 'Leave policies', 'document' => 'Document categories', 'role' => 'Roles',
    ];

    public static function search(mixed $value): string
    {
        return RecordQuery::search($value);
    }

    public function prepare(array $catalog, array $kinds, string $search): array
    {
        $groups = array_fill_keys(array_keys($kinds), []);
        foreach ($catalog as $item) {
            if (array_key_exists($item['kind'], $groups)) {
                $groups[$item['kind']][] = $item;
            }
        }

        $sections = [];
        foreach ($kinds as $kind => $label) {
            $title = self::TITLES[$kind] ?? ($label . 's');
            $columns = match ($kind) {
                'shift' => ['Starts', 'Ends'],
                'weekly_off' => ['Days off'],
                'attendance', 'leave' => ['Description'],
                'role' => ['Permissions'],
                default => [],
            };
            $rows = [];
            foreach ($groups[$kind] as $item) {
                $form = $this->form($kind, $item);
                $facts = match ($kind) {
                    'shift' => [$form['startTime'], $form['endTime'] . ($form['overnight'] ? ' (next day)' : '')],
                    'weekly_off' => [$form['saturdayPreset'] ? WeeklyOffPattern::SATURDAY_PRESET : $form['daysOff']],
                    'attendance', 'leave' => [$item['details'] ?? ''],
                    'role' => [implode(', ', array_merge(...array_values(RolePermissions::selectedActions($form['permissions']))))],
                    default => [],
                };
                $terms = [$item['name'], ...array_map(static fn ($value) => is_array($value) ? implode(' ', $value) : $value, $facts)];
                if ($search !== '' && mb_stripos(implode(' ', $terms), $search) === false) {
                    continue;
                }
                $rows[] = compact('item', 'form') + [
                    'name' => $item['name'], 'cells' => $facts,
                    'actions' => [[
                        'label' => 'Edit', 'ariaLabel' => 'Edit ' . $item['name'], 'href' => '#catalog-' . $item['id'],
                        'editor' => true, 'icon' => 'edit', 'quiet' => true, 'compact' => true,
                    ]],
                ];
            }

            $count = count($rows);
            $total = count($groups[$kind]);
            $meta = $search === '' ? ($count . ($count === 1 ? ' record' : ' records')) : "Showing $count of $total records";
            $addAction = ['label' => 'Add ' . strtolower($label), 'href' => '#new-' . $kind, 'icon' => 'plus', 'editor' => true];
            $newForm = $this->form($kind, []);
            $sections[] = compact('kind', 'label', 'title', 'columns', 'rows', 'meta', 'addAction', 'newForm');
        }
        return $sections;
    }

    private function form(string $kind, array $item): array
    {
        $details = $item['details'] ?? '';
        $startTime = $kind === 'shift' ? substr($details, 0, 5) : '';
        $endTime = $kind === 'shift' ? mb_substr($details, 8, 5) : '';
        $selected = $kind === 'role' ? (json_decode($item['permissions'] ?? '[]', true) ?? []) : [];
        $permissionGroups = [];
        foreach ($kind === 'role' ? RolePermissions::groups() : [] as $module => $permissions) {
            $count = count(array_intersect(array_keys($permissions), $selected));
            $permissionGroups[] = [
                'module' => $module,
                'permissions' => $permissions,
                'selectedCount' => $count,
                'expanded' => $count > 0 || ($item === [] && $permissionGroups === []),
            ];
        }
        return [
            'startTime' => $startTime,
            'endTime' => $endTime,
            'overnight' => $kind === 'shift' && ($endTime < $startTime || str_ends_with($details, '(next day)')),
            'days' => $kind === 'weekly_off' ? WeeklyOffPattern::DAYS : [],
            'daysOff' => $kind === 'weekly_off' ? WeeklyOffPattern::days($details) : [],
            'saturdayPreset' => $kind === 'weekly_off' && WeeklyOffPattern::isPreset($details),
            'presetValue' => WeeklyOffPattern::SATURDAY_MODE,
            'presetLabel' => WeeklyOffPattern::SATURDAY_PRESET,
            'permissionGroups' => $permissionGroups,
            'permissions' => $selected,
            'selectedPermissionCount' => array_sum(array_column($permissionGroups, 'selectedCount')),
        ];
    }
}
