<?php

declare(strict_types=1);

namespace App\Modules\Access\Controllers;

use App\Controllers\BaseController;
use App\Modules\Access\Services\AccountPassword;
use CodeIgniter\HTTP\RedirectResponse;
use DomainException;
use Throwable;

final class PasswordController extends BaseController
{
    public function index()
    {
        helper('form');
        return $this->response->noCache()->setBody(view('App\Modules\Access\Views\password'));
    }

    public function update(): RedirectResponse
    {
        $user = auth()->user();
        if ($user === null) {
            return redirect()->route('login');
        }
        $redirect = redirect()->to(site_url('account/password'));
        if (! service('throttler')->check('hrm-password-' . $user->id, 6, MINUTE)) {
            return $redirect->with('admin_error', 'Too many attempts. Try again in a minute.');
        }
        try {
            (new AccountPassword(db_connect()))->change(
                $user,
                $this->field('current_password'),
                $this->field('new_password'),
                $this->field('confirm_password'),
            );
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (Throwable $error) {
            log_message('error', 'Password update failed ({type}).', ['type' => $error::class]);
            return $redirect->with('admin_error', 'Unable to change your password. Please try again.');
        }

        return $redirect->with('admin_notice', 'Password changed. Other sessions will require a new sign-in.');
    }

    private function field(string $name): string
    {
        $value = $this->request->getPost($name);
        return is_string($value) ? $value : '';
    }
}
