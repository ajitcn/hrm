<?php

declare(strict_types=1);

namespace App\Modules\Access\Controllers;

use App\Controllers\BaseController;
use App\Modules\Access\Services\PasswordRecovery;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\ResponseInterface;
use DomainException;
use Throwable;

final class PasswordRecoveryController extends BaseController
{
    public function index(): ResponseInterface
    {
        return $this->page(false);
    }

    public function reset(): ResponseInterface
    {
        return $this->page(true);
    }

    private function page(bool $reset): ResponseInterface
    {
        if (auth()->loggedIn() || auth('session')->getAuthenticator()->isPending()) {
            return redirect()->route('login');
        }
        if ($reset && ! (new PasswordRecovery(db_connect()))->pending()) {
            return redirect()->to(site_url('forgot-password'))->with('recovery_error', 'Request a new reset code to continue.');
        }
        helper('form');
        return $this->response->noCache()->setBody(view('App\Modules\Access\Views\password_recovery', [
            'reset' => $reset,
            'heading' => $reset ? 'Reset password' : 'Forgot password?',
            'error' => session()->getFlashdata('recovery_error'),
        ]));
    }

    public function send(): RedirectResponse
    {
        try {
            (new PasswordRecovery(db_connect()))->start($this->field('email'));
        } catch (DomainException $error) {
            return redirect()->to(site_url('forgot-password'))->with('recovery_error', $error->getMessage());
        } catch (Throwable) {
            log_message('error', 'Unable to start password recovery.');
            return redirect()->to(site_url('forgot-password'))->with('recovery_error', 'Please try again later.');
        }
        return redirect()->to(site_url('reset-password'));
    }

    public function complete(): RedirectResponse
    {
        $recovery = new PasswordRecovery(db_connect());
        try {
            $recovery->finish($this->field('code'), $this->field('new_password'), $this->field('confirm_password'));
        } catch (DomainException $error) {
            $path = $recovery->pending() ? 'reset-password' : 'forgot-password';
            return redirect()->to(site_url($path))->with('recovery_error', $error->getMessage());
        } catch (Throwable) {
            log_message('error', 'Unable to complete password recovery.');
            return redirect()->to(site_url('forgot-password'))->with('recovery_error', 'Unable to reset your password. Please try again later.');
        }
        return redirect()->route('login')->with('password_reset', true);
    }

    private function field(string $name): string
    {
        $value = $this->request->getPost($name);
        return is_string($value) ? $value : '';
    }
}
