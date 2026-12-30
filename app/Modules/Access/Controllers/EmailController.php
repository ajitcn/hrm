<?php

declare(strict_types=1);

namespace App\Modules\Access\Controllers;

use App\Controllers\BaseController;
use App\Modules\Access\Services\AccountEmail;
use CodeIgniter\HTTP\RedirectResponse;
use DomainException;
use Throwable;

final class EmailController extends BaseController
{
    public function index()
    {
        helper('form');
        return $this->response->noCache()->setBody(view('App\Modules\Access\Views\email', [
            'currentEmail' => auth()->user()->email,
        ]));
    }

    public function update(): RedirectResponse
    {
        $actor = (int) auth()->id();
        if (! $actor) {
            return redirect()->route('login');
        }
        $redirect = redirect()->to(site_url('account/email'));
        if (! service('throttler')->check('hrm-email-' . $actor, 6, MINUTE)) {
            return $redirect->with('admin_error', 'Too many attempts. Try again in a minute.');
        }
        try {
            (new AccountEmail(db_connect()))->change(
                $this->field('new_email'),
                $this->field('confirm_email'),
                $this->field('current_password'),
            );
        } catch (DomainException $error) {
            return $redirect->with('admin_error', $error->getMessage());
        } catch (Throwable $error) {
            log_message('error', 'Email update failed ({type}).', ['type' => $error::class]);
            return $redirect->with('admin_error', 'Unable to change your email. Check the address and try again.');
        }
        return $redirect->with('admin_notice', 'Work and sign-in email updated. Use the new email with your existing password.');
    }

    private function field(string $name): string
    {
        $value = $this->request->getPost($name);
        return is_string($value) ? $value : '';
    }
}
