<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class AjaxFormResponse implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if ($request->getHeaderLine('X-HRM-Form') !== '1'
            || ! in_array($request->getMethod(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return null;
        }

        $response->noCache()->setHeader('X-HRM-CSRF', csrf_hash());
        if (! $response instanceof RedirectResponse || ! in_array($response->getStatusCode(), [301, 302, 303], true)) {
            return $response;
        }

        // Retain cookies and flash data, then let the client perform the redirect GET once.
        $location = $response->getHeaderLine('Location');
        return $response->removeHeader('Location')->setStatusCode(200)->setJSON(['location' => $location]);
    }
}
