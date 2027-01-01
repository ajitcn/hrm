<?php

declare(strict_types=1);

namespace App\Modules\Access\Filters;

use App\Modules\Access\Services\AccountPassword;
use App\Modules\Access\Services\MonthlyLogin;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

final class CredentialSession implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (! session(config('Auth')->sessionConfig['field'])) {
            if ($request instanceof IncomingRequest && $request->is('get')) {
                $cookie = $request->getCookie(config('Cookie')->prefix . MonthlyLogin::COOKIE);
                if (is_string($cookie)) {
                    // A concurrent GET may already have rotated this cookie. A failed
                    // restore must not clear the replacement sent by the winning request.
                    MonthlyLogin::restore($cookie, service('response'));
                }
            }
            return;
        }

        // Expire only this session. A different device may already have signed in this month.
        if (session(MonthlyLogin::DEADLINE) !== MonthlyLogin::deadline()) {
            session()->remove(array_keys(session()->get()));
            session()->regenerate(true);
            $response = redirect()->route('login')->with('monthly_login_expired', true);
            $response->deleteCookie(MonthlyLogin::COOKIE);
            return $response;
        }

        // Check pending MFA sessions too, before a previous sign-in can finish verification.
        $authenticator = auth('session')->getAuthenticator();
        $user = $authenticator->getUser() ?? $authenticator->getPendingUser();
        if ($user !== null && ! AccountPassword::matches($user)) {
            $authenticator->logout();
            $response = redirect()->route('login')->with('credentials_expired', true);
            $response->deleteCookie(MonthlyLogin::COOKIE);
            return $response;
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        // A controller redirect can replace the response used during restoration.
        if (service('response')->hasCookie(MonthlyLogin::COOKIE) && ! $response->hasCookie(MonthlyLogin::COOKIE)) {
            $response->setCookie(service('response')->getCookie(MonthlyLogin::COOKIE));
        }
        if (session(config('Auth')->sessionConfig['field'])) {
            $response->noCache();
        }
    }
}
