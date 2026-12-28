<?php

namespace App\Modules\Payroll\Services;

final class PayrollQueueTabs
{
    public static function forStates(string $path, array $states, string $selected, array $query): array
    {
        unset($query['state'], $query['page']);
        $query = array_filter($query, static fn ($value): bool => $value !== '' && $value !== null);
        $base = site_url($path);
        $tabs = [];
        foreach (['' => 'All statuses'] + $states as $key => $label) {
            $fields = $query + ($key === '' ? [] : ['state' => $key]);
            $tabs[] = ['label' => $label, 'current' => $selected === $key,
                'href' => $base . ($fields === [] ? '' : '?' . http_build_query($fields))];
        }
        return $tabs;
    }
}
