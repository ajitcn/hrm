<?php

namespace App\Modules\Attendance\Services;

use App\Modules\Attendance\Models\AttendanceGeofenceModel;
use App\Modules\Organizations\Models\OrganizationReadModel;
use CodeIgniter\HTTP\Exceptions\HTTPException;
use Config\AttendanceMaps;
use DomainException;
use JsonException;

final class AttendancePlaceSearch
{
    private const PUBLIC_DEMO = 'https://photon.komoot.io/api/';
    private const LIMIT = 5;

    public function __construct(private AttendanceMaps $maps)
    {
    }

    public function editorOptions(bool $employee): array
    {
        $sources = [];
        $hasPrivateSearch = trim($this->maps->geocoderUrl) !== '';
        if ($hasPrivateSearch) {
            $sources['address'] = $employee ? 'Home or remote location' : 'Addresses and places';
        } else {
            if ($employee) {
                $sources['pin'] = 'Home or remote location';
            }
            if (ENVIRONMENT === 'development') {
                $sources['public'] = 'Public places anywhere';
            }
        }
        $sources['branches'] = 'Saved branches';

        return [
            'mode' => array_key_first($sources),
            'sources' => $sources,
            'manualAddressSearch' => ! $hasPrivateSearch && ENVIRONMENT === 'development',
            'plusReference' => $hasPrivateSearch ? 'locality' : (ENVIRONMENT === 'development' ? 'postcode' : ''),
        ];
    }

    public function search(
        string $query,
        array $scope,
        ?array $branchIds,
        bool $employee,
        int $actor,
        string $source = '',
        array $refine = [],
    ): array {
        $length = mb_strlen($query);
        if ($length > 160 || ($length < 2 && $source !== 'branches')) {
            throw new DomainException('Enter 2 to 160 characters to search the map.');
        }

        $options = $this->editorOptions($employee);
        if ($source === 'manual_address' && $options['manualAddressSearch']) {
            return $this->providerResults($query, 'public', $actor, addressSearch: true, refine: $refine);
        }
        $mode = $source === '' ? $options['mode'] : $source;
        // Older clients omit the source and use the saved branch lookup when private search is unavailable.
        if ($source === '' && $mode === 'pin') {
            $mode = 'branches';
        }
        if ($mode === 'pin' || ! isset($options['sources'][$mode])) {
            throw new DomainException('Choose an available map search source.');
        }
        if ($mode === 'branches') {
            return $this->savedBranches($scope, $branchIds, $query);
        }

        return $this->providerResults($query, $mode, $actor, addressSearch: $mode === 'address', refine: $refine);
    }

    public function plusCodeReference(string $locality, int $actor): array
    {
        if (mb_strlen($locality) < 2 || mb_strlen($locality) > 160) {
            throw new DomainException('Include the locality and postcode, or paste the full Plus Code.');
        }
        if (trim($this->maps->geocoderUrl) !== '') {
            return $this->providerResults($locality, 'address', $actor);
        }
        if (ENVIRONMENT !== 'development') {
            throw new DomainException('Paste the full Plus Code or coordinates to place this pin.');
        }

        // The development provider needs only the public PIN code, never the employee’s exact Plus Code or address.
        $postal = $this->indianPostcode($locality);
        if ($postal === null) {
            throw new DomainException('Include the six-digit India PIN code, or paste the full Plus Code.');
        }

        return $this->providerResults($postal, 'public', $actor, $postal);
    }

    private function providerResults(
        string $query,
        string $mode,
        int $actor,
        ?string $postal = null,
        bool $addressSearch = false,
        array $refine = [],
    ): array {
        $city = $refine['city'] ?? '';
        $postcode = $refine['postcode'] ?? '';
        if (mb_strlen($city) > 80 || ($postcode !== '' && ! preg_match('/\A[0-9a-z][0-9a-z -]{1,11}\z/iD', $postcode))) {
            throw new DomainException('Enter a city up to 80 characters and a valid postcode.');
        }
        foreach ([$city, $postcode] as $term) {
            if ($term !== '' && mb_stripos($query, $term) === false) {
                $query .= ', ' . $term;
            }
        }
        $url = $mode === 'public' ? self::PUBLIC_DEMO : $this->approvedUrl();
        $limiter = service('throttler');
        $perMinute = $mode === 'public' ? 10 : 30;
        if (! $limiter->check("hrm_map_search_$actor", $perMinute, MINUTE)
            || ($mode === 'public' && ! $limiter->check('hrm_map_search_public', 1, 2))) {
            throw new DomainException('Map search is busy. Wait a moment and try again.');
        }

        try {
            // Keep address searches out of HRM URLs, audit history, and client-side provider requests.
            $parameters = ['q' => $query, 'limit' => self::LIMIT];
            if ($postal !== null) {
                $parameters['countrycode'] = 'IN';
            }
            $response = service('curlrequest')->get($url, [
                'query' => $parameters,
                'headers' => ['Accept' => 'application/json'],
                'user_agent' => 'NewRootsHRM-AttendanceMap/1.0',
                'allow_redirects' => false,
                'http_errors' => false,
                'connect_timeout' => 2,
                'timeout' => 6,
            ]);
            if ($response->getStatusCode() !== 200) {
                throw new DomainException('The location search service is temporarily unavailable.');
            }
            $payload = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        } catch (HTTPException | JsonException) {
            throw new DomainException('The location search service is temporarily unavailable.');
        }

        if (! is_array($payload['features'] ?? null)) {
            throw new DomainException('The location search service returned an unexpected response.');
        }
        $requestedPostcode = $postcode !== '' ? $postcode : ($addressSearch && $mode === 'public' ? $this->indianPostcode($query) : null);
        $results = [];
        foreach ($payload['features'] as $feature) {
            if ($postal !== null && ! $this->isPostcode($feature, $postal)) {
                continue;
            }
            $result = $this->feature($feature);
            if ($result === null) {
                continue;
            }
            $properties = $feature['properties'];
            if ($requestedPostcode !== null && ! $this->matchesPostcode($properties, $requestedPostcode)) {
                continue;
            }
            if ($addressSearch) {
                $result['approximate'] = ($properties['type'] ?? '') !== 'house' && empty($properties['housenumber']);
            }
            $results[] = ['result' => $result, 'matchesCity' => $city !== '' && $this->matchesCity($properties, $city)];
            if (count($results) >= self::LIMIT) {
                break;
            }
        }
        if ($city !== '') {
            usort($results, static fn (array $left, array $right): int => $right['matchesCity'] <=> $left['matchesCity']);
        }
        return array_column($results, 'result');
    }

    private function matchesPostcode(array $properties, string $postcode): bool
    {
        $candidate = $properties['postcode'] ?? (($properties['osm_value'] ?? '') === 'postcode' ? ($properties['name'] ?? '') : '');
        return is_string($candidate) && strcasecmp(str_replace(' ', '', $candidate), str_replace(' ', '', $postcode)) === 0;
    }

    private function matchesCity(array $properties, string $city): bool
    {
        foreach (['city', 'locality', 'county', 'district', 'name'] as $key) {
            if (is_string($properties[$key] ?? null) && mb_strtolower(trim($properties[$key])) === mb_strtolower($city)) {
                return true;
            }
        }
        return false;
    }

    private function indianPostcode(string $query): ?string
    {
        return preg_match('/\b([1-9][0-9]{5})(?:\s*,?\s*India)?\s*$/iD', $query, $postal) ? $postal[1] : null;
    }

    private function isPostcode(mixed $feature, string $postal): bool
    {
        $properties = is_array($feature) ? ($feature['properties'] ?? null) : null;

        return is_array($properties)
            && ($properties['countrycode'] ?? '') === 'IN'
            && ($properties['osm_key'] ?? '') === 'place'
            && ($properties['osm_value'] ?? '') === 'postcode'
            && ($properties['name'] ?? '') === $postal;
    }

    private function savedBranches(array $scope, ?array $branchIds, string $query): array
    {
        $branches = (new OrganizationReadModel())->searchActiveBranches($scope, $branchIds, $query);
        $policies = (new AttendanceGeofenceModel())->forBranches($scope, array_column($branches, 'id'));

        return array_map(static function (array $branch) use ($policies): array {
            $policy = $policies[$branch['id']] ?? [];
            $match = [
                'label' => $branch['name'],
                'latitude' => isset($policy['latitude']) ? (float) $policy['latitude'] : null,
                'longitude' => isset($policy['longitude']) ? (float) $policy['longitude'] : null,
            ];
            if (! empty($branch['address'])) {
                $match['address'] = $branch['address'];
            }
            return $match;
        }, $branches);
    }

    private function approvedUrl(): string
    {
        $url = trim($this->maps->geocoderUrl);
        $parts = parse_url($url);
        $host = strtolower(rtrim($parts['host'] ?? '', '.'));
        $scheme = strtolower($parts['scheme'] ?? '');
        $loopback = in_array($host, ['localhost', '127.0.0.1', '[::1]'], true);
        // The application fixes the provider URL in deployment configuration. A search supplies only query text.
        if ($host === '' || in_array($host, ['photon.komoot.io', 'nominatim.openstreetmap.org'], true)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || ($scheme !== 'https' && ! ($scheme === 'http' && $loopback))) {
            throw new DomainException('Configure an approved private map search endpoint.');
        }
        return $url;
    }

    private function feature(mixed $feature): ?array
    {
        if (! is_array($feature) || ($feature['geometry']['type'] ?? '') !== 'Point'
            || ! is_array($feature['geometry']['coordinates'] ?? null) || ! is_array($feature['properties'] ?? null)) {
            return null;
        }
        $point = $feature['geometry']['coordinates'];
        $latitude = $point[1] ?? null;
        $longitude = $point[0] ?? null;
        if ((! is_float($latitude) && ! is_int($latitude)) || (! is_float($longitude) && ! is_int($longitude))
            || ! is_finite($latitude) || ! is_finite($longitude) || abs($latitude) > 90 || abs($longitude) > 180) {
            return null;
        }

        $address = $feature['properties'];
        $parts = [];
        foreach (['name', 'housenumber', 'street', 'district', 'city', 'county', 'state', 'postcode', 'country'] as $key) {
            $value = $address[$key] ?? null;
            if (is_string($value) && trim($value) !== '') {
                $parts[] = trim($value);
            }
        }
        if ($parts === []) {
            return null;
        }
        return [
            'label' => mb_substr(implode(', ', array_unique($parts)), 0, 350),
            'latitude' => $latitude,
            'longitude' => $longitude,
        ];
    }
}
