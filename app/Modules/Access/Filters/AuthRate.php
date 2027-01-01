<?php

declare(strict_types=1);

namespace App\Modules\Access\Filters;

use App\Modules\Access\Services\AuthLimits;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Shield\Authentication\Authenticators\Session;
use CodeIgniter\Shield\Models\UserIdentityModel;
use Throwable;

final class AuthRate implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $action = $arguments[0] ?? '';
        try {
            $wait = $this->check($request, $action);
        } catch (Throwable $error) {
            log_message('error', 'Authentication limiter unavailable ({type}).', ['type' => $error::class]);
            return service('response')->noCache()->setStatusCode(503)->setHeader('Retry-After', '60')
                ->setBody('Temporarily unavailable. Please try again later.');
        }
        if ($wait === 0) {
            return null;
        }
        log_message('error', 'Authentication request limited ({action}).', ['action' => $action]);
        return service('response')->noCache()->setStatusCode(429)->setHeader('Retry-After', (string) $wait)
            ->setBody("Too many attempts. Try again in {$wait} seconds.");
    }

    private function check(IncomingRequest $request, string $action): int
    {
        $ip = $request->getIPAddress();
        if ($action === 'recover') {
            $email = $request->getPost('email');
            $address = is_string($email) ? strtolower(trim($email)) : '';
            return AuthLimits::reserve('recover-ip-' . $ip, 10, 15 * MINUTE)
                ?: AuthLimits::reserve('recover-email-' . $address, 3, 15 * MINUTE);
        }
        if ($action === 'reset') {
            return AuthLimits::reserve('reset-ip-' . $ip, 15, 10 * MINUTE);
        }
        if ($action === 'email' || $action === 'password') {
            return AuthLimits::burst($action . '-' . auth()->id(), 6);
        }
        if ($action === 'invite') {
            return AuthLimits::burst('invite-' . $ip, 10);
        }
        if ($action === 'login') {
            return AuthLimits::burst('login-' . $ip, 10)
                ?: AuthLimits::reserve(AuthLimits::loginKey($ip, $request->getPost('email')), 5, 15 * MINUTE);
        }

        $wait = AuthLimits::burst(($action === 'show' ? 'show-' : 'challenge-') . $ip, 8);
        if ($wait > 0) {
            return $wait;
        }
        $user = auth('session')->getAuthenticator()->getPendingUser();
        if ($user === null) {
            return 0;
        }
        if ($action === 'show' || $action === 'send') {
            return AuthLimits::reserve($action . '-' . $user->id, 3, 10 * MINUTE);
        }
        $identity = model(UserIdentityModel::class)->getIdentityByType($user, Session::ID_TYPE_EMAIL_2FA);
        return $identity === null ? 0 : AuthLimits::reserve('verify-' . $identity->id, 5, 5 * MINUTE);
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return $response->setHeader('Cache-Control', 'no-store');
    }
}
