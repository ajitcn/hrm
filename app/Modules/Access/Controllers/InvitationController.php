<?php

namespace App\Modules\Access\Controllers;

use App\Controllers\BaseController;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Organizations\Services\Administration;
use CodeIgniter\Database\Exceptions\DatabaseException;
use DomainException;

final class InvitationController extends BaseController
{
    public function invitation()
    {
        return $this->response->setHeader('Cache-Control', 'no-store')->setBody(view('App\Modules\Access\Views\invitation'));
    }

    public function redeem()
    {
        $address = hash('sha256', $this->request->getIPAddress());
        if (! service('throttler')->check('hrm-invite-' . $address, 10, MINUTE)) {
            return $this->response->setStatusCode(429)->setBody('Too many attempts. Try again in a minute.');
        }
        $code = $this->request->getPost('code');
        $password = $this->request->getPost('password');
        try {
            if (! is_string($code) || ! preg_match('/^[a-f0-9]{64}$/D', trim($code))) {
                throw new DomainException('Enter a valid invitation code.');
            }
            (new Administration(db_connect()))->accept(trim($code), auth()->user(), is_string($password) ? $password : '');
        } catch (DomainException $error) {
            return redirect()->to(site_url('invitation'))->with('invite_error', $error->getMessage());
        } catch (DatabaseException) {
            return redirect()->to(site_url('invitation'))->with('invite_error', 'Unable to accept this invitation. Sign in if you already have an account and try again.');
        }
        return redirect()->to(site_url(auth()->loggedIn() ? '/' : 'login'))->with('invite_accepted', true);
    }
}
