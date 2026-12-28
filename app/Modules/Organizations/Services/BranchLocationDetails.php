<?php

namespace App\Modules\Organizations\Services;

use DomainException;

final class BranchLocationDetails
{
    public const ADDRESS_LIMIT = 500;
    public const URL_LIMIT = 4096;

    public static function fromInput(mixed $address, mixed $mapsUrl): array
    {
        $values = [];
        // A missing field preserves the saved value for callers using the older branch form.
        if ($address !== null) {
            if (! is_string($address) || ! mb_check_encoding($address, 'UTF-8')) {
                throw new DomainException('Enter a valid branch address.');
            }
            $address = trim(str_replace(["\r\n", "\r"], "\n", $address));
            if (mb_strlen($address) > self::ADDRESS_LIMIT || preg_match('/[\x00-\x08\x0B-\x1F\x7F]/', $address)) {
                throw new DomainException('Enter a branch address of up to 500 characters.');
            }
            $values['address'] = $address === '' ? null : $address;
        }
        if ($mapsUrl !== null) {
            if (! is_string($mapsUrl)) {
                throw new DomainException('Enter an HTTPS Google Maps link or a Google Maps share link.');
            }
            $mapsUrl = trim($mapsUrl);
            if ($mapsUrl !== '' && ! self::isGoogleMapsUrl($mapsUrl)) {
                throw new DomainException('Enter an HTTPS Google Maps link or a Google Maps share link.');
            }
            $values['google_maps_url'] = $mapsUrl === '' ? null : $mapsUrl;
        }
        return $values;
    }

    public static function savedMapUrl(array $branch): ?string
    {
        $url = $branch['google_maps_url'] ?? '';
        return self::isGoogleMapsUrl($url) ? $url : null;
    }

    public static function mapUrl(array $branch): ?string
    {
        $saved = self::savedMapUrl($branch);
        $address = $branch['address'] ?? '';
        return $saved ?? ($address === '' ? null : 'https://www.google.com/maps/search/?' . http_build_query(
            ['api' => 1, 'query' => $address], '', '&', PHP_QUERY_RFC3986,
        ));
    }

    private static function isGoogleMapsUrl(string $url): bool
    {
        if ($url === '' || strlen($url) > self::URL_LIMIT || str_contains($url, '\\') || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }
        $parts = parse_url($url);
        if ($parts === false || strtolower($parts['scheme'] ?? '') !== 'https'
            || array_intersect_key($parts, array_flip(['user', 'pass', 'port']))) {
            return false;
        }

        $path = $parts['path'] ?? '/';
        $decoded = rawurldecode($path);
        if (str_contains($decoded, '\\') || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $decoded)) {
            return false;
        }
        return match (strtolower($parts['host'] ?? '')) {
            'maps.app.goo.gl' => preg_match('~\A/[a-z0-9_-]{1,100}/?\z~i', $path) === 1,
            'goo.gl' => preg_match('~\A/maps/[a-z0-9_-]{1,100}/?\z~i', $path) === 1,
            'maps.google.com', 'maps.google.co.in' => $path === '/' || preg_match('~\A/maps(?:/|\z)~', $path) === 1,
            'google.com', 'www.google.com', 'google.co.in', 'www.google.co.in' => preg_match('~\A/maps(?:/|\z)~', $path) === 1,
            default => false,
        };
    }
}
