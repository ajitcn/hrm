<?php

namespace App\Modules\Access\Controllers;

use CodeIgniter\Shield\Controllers\LoginController;
use CodeIgniter\HTTP\RedirectResponse;
use App\Modules\Access\Services\MonthlyLogin;

final class SignIn extends LoginController
{
    public function loginAction(): RedirectResponse
    {
        $authenticator = auth('session')->getAuthenticator();
        if ($authenticator->loggedIn()) {
            return redirect()->to('/');
        }
        if ($authenticator->isPending()) {
            return redirect()->route('auth-action-show');
        }
        $key = 'hrm-login-' . hash('sha256', $this->request->getIPAddress());
        if (! service('throttler')->check($key, 10, MINUTE)) {
            return redirect()->route('login')->with('login_throttled', true);
        }

        $response = parent::loginAction();
        // Shield's failed-login redirect flashes the entire POST body by default.
        session()->remove('_ci_old_input');
        $user = $authenticator->getUser() ?? $authenticator->getPendingUser();
        if ($user !== null) {
            MonthlyLogin::begin($user, $this->request->getPost('remember_month') === '1');
            MonthlyLogin::finish($response);
        }
        return $response;
    }

    public function logoutAction(): RedirectResponse
    {
        $response = parent::logoutAction();
        $response->deleteCookie(MonthlyLogin::COOKIE);
        return $response;
    }

    public function loginView()
    {
        if (auth()->loggedIn()) {
            return redirect()->to('/');
        }
        if (auth('session')->getAuthenticator()->hasAction()) {
            return redirect()->route('auth-action-show');
        }

        helper('form');

        return $this->response->setHeader('Cache-Control', 'no-store')->setBody(view('App\Modules\Access\Views\sign_in'));
    }
}
