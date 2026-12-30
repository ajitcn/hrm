<?php

namespace Config;

use App\Modules\Access\Authentication\ExpiringEmail2FA;
use CodeIgniter\Shield\Config\Auth as ShieldAuth;

final class Auth extends ShieldAuth
{
    public function __construct()
    {
        parent::__construct();
        $this->views['action_email_2fa'] = 'App\Modules\Access\Views\auth_email';
        $this->views['action_email_2fa_verify'] = 'App\Modules\Access\Views\auth_code';
        if (ENVIRONMENT === 'production') {
            $this->actions['login'] = ExpiringEmail2FA::class;
        }
    }

    public bool $allowRegistration = false;

    public array $redirects = [
        'register' => '/',
        'login' => '/',
        'logout' => 'login',
        'force_reset' => '/',
        'permission_denied' => '/',
        'group_denied' => '/',
    ];

    public array $sessionConfig = [
        'field' => 'user',
        // MonthlyLogin issues fixed-expiry tokens after verification. Disable Shield's rolling cookies.
        'allowRemembering' => false,
        'rememberCookieName' => 'remember',
        'rememberLength' => 30 * DAY,
    ];
}
