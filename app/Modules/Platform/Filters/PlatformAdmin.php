<?php

namespace App\Modules\Platform\Filters;

use App\Modules\Access\Services\AdminAccess;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class PlatformAdmin implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! auth()->loggedIn()) {
            return redirect()->route('login');
        }
        if (! AdminAccess::platform(auth()->user())) {
            return service('response')->setStatusCode(403)->setBody('Super Admin access is required.');
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return $response->setHeader('Cache-Control', 'no-store');
    }
}
