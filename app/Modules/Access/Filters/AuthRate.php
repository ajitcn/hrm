<?php

namespace App\Modules\Access\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class AuthRate implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $key = 'hrm-auth-action-' . hash('sha256', $request->getIPAddress());
        if (! service('throttler')->check($key, 8, MINUTE)) {
            return service('response')->setStatusCode(429)->setBody('Too many attempts. Try again in a minute.');
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return $response->setHeader('Cache-Control', 'no-store');
    }
}
