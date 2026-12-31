<?php

namespace App\Modules\Access\Controllers;

use App\Modules\Access\Services\AuthLimits;
use App\Modules\Access\Services\MonthlyLogin;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\Shield\Controllers\LoginController;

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
        $response = parent::loginAction();
        // Shield's failed-login redirect flashes the entire POST body by default.
        session()->remove('_ci_old_input');
        $user = $authenticator->getUser() ?? $authenticator->getPendingUser();
        if ($user !== null) {
            AuthLimits::loginSucceeded($this->request->getIPAddress(), $this->request->getPost('email'));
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
