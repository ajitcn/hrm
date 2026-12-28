<?php

declare(strict_types=1);

namespace App\Modules\Access\Filters;

use App\Modules\Access\Services\AccountPassword;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class CredentialSession implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! session(config('Auth')->sessionConfig['field'])) {
            return;
        }

        // Check pending MFA sessions too, before a previous sign-in can finish verification.
        $authenticator = auth('session')->getAuthenticator();
        $user = $authenticator->getUser() ?? $authenticator->getPendingUser();
        if ($user !== null && ! AccountPassword::matches($user)) {
            $authenticator->logout();
            return redirect()->route('login')->with('credentials_expired', true);
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        if (session(config('Auth')->sessionConfig['field'])) {
            $response->noCache();
        }
    }
}
