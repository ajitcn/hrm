<?php

namespace App\Libraries;

final class RecordQuery
{
    public static function positiveId(mixed $value): ?int
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    }

    public static function search(mixed $query): string
    {
        return is_string($query) ? mb_substr(trim($query), 0, 120) : '';
    }

    public static function filters(mixed $query, mixed $status, array $statuses): array
    {
        return [
            'q' => self::search($query),
            'status' => in_array($status, $statuses, true) ? $status : '',
        ];
    }

    public static function applies(array $filters, string $text, string $status): bool
    {
        return ($filters['q'] === '' || mb_stripos($text, $filters['q']) !== false)
            && ($filters['status'] === '' || $filters['status'] === $status);
    }

    public static function countLabel(int $shown, int $total, string $singular, string $plural): string
    {
        return $shown === $total
            ? $total . ' ' . ($total === 1 ? $singular : $plural)
            : 'Showing ' . $shown . ' of ' . $total;
    }

    public static function statusTabs(string $path, array $labels, string $current, string $search, array $context = []): array
    {
        $baseUrl = site_url($path);
        $tabs = [];
        foreach ($labels as $value => $label) {
            $query = ($search === '' ? [] : ['q' => $search]) + ($value === '' ? [] : ['status' => $value]) + $context;
            $tabs[] = [
                'label' => $label, 'current' => $value === $current,
                'href' => $baseUrl . ($query === [] ? '' : '?' . http_build_query($query)),
            ];
        }
        return $tabs;
    }
}
