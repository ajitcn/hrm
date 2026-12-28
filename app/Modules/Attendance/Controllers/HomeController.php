<?php

namespace App\Modules\Attendance\Controllers;

use App\Controllers\BaseController;
use App\Modules\Access\Services\AdminAccess;

final class HomeController extends BaseController
{
    public function home()
    {
        if (AdminAccess::platform(auth()->user())) {
            return redirect()->to(site_url('admin'));
        }
        if (AdminAccess::organizations((int) auth()->id()) !== []) {
            return redirect()->to(site_url('organization'));
        }
        return redirect()->to(site_url('my-attendance'));
    }

}
