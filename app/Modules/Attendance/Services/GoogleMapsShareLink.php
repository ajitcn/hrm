<?php

namespace App\Modules\Attendance\Services;

use CodeIgniter\HTTP\Exceptions\HTTPException;
use DomainException;

final class GoogleMapsShareLink
{
    public function expand(string $link, int $actor): string
    {
        if (strlen($link) > 4096
            || ! preg_match('~^https://(maps\.app\.goo\.gl/|goo\.gl/maps/)([a-z0-9_-]{1,100})/?(?:[?#][^\s]*)?$~iD', $link, $match)) {
            throw new DomainException('Paste a Google Maps share link or the pin coordinates.');
        }
        if (! service('throttler')->check("hrm_map_share_$actor", 10, MINUTE)) {
            throw new DomainException('Map lookup is busy. Wait a moment and try again.');
        }

        // Request only a known share host and token. Never follow or fetch the redirect destination.
        $shortUrl = 'https://' . strtolower($match[1]) . $match[2];
        try {
            $response = service('curlrequest')->head($shortUrl, [
                'user_agent' => 'NewRootsHRM-AttendanceMap/1.0',
                'allow_redirects' => false,
                'http_errors' => false,
                'connect_timeout' => 2,
                'timeout' => 5,
            ]);
            $destination = $response->getHeaderLine('Location');
            if (in_array($response->getStatusCode(), [301, 302, 303, 307, 308], true)
                && strlen($destination) <= 4096
                && preg_match('~^https://(?:(?:www|maps)\.)?google\.(?:com(?:\.[a-z]{2})?|co\.[a-z]{2}|[a-z]{2})/maps(?:[/?]|$)~iD', $destination)) {
                return $destination;
            }
        } catch (HTTPException) {
            // The browser can still open the original share link if the server lookup fails.
        }

        throw new DomainException('Open the link in Google Maps, copy the pin coordinates, and paste them here.');
    }
}
