<?php

declare(strict_types=1);

use App\Modules\Access\Controllers\SignIn;
use App\Modules\Access\Filters\CredentialSession;
use App\Modules\Access\Services\MonthlyLogin;

foreach ([
    '2026-01-31 18:29:59' => '2026-01-31 18:30:00',
    '2026-01-31 18:30:00' => '2026-02-28 18:30:00',
    '2028-02-01 00:00:00' => '2028-02-29 18:30:00',
    '2026-12-31 18:30:00' => '2027-01-31 18:30:00',
] as $instant => $boundary) {
    check(MonthlyLogin::deadline(new DateTimeImmutable($instant . ' UTC')) === strtotime($boundary . ' UTC'),
        'Monthly sign-in uses the first day at midnight in India');
}

$monthlyPassword = bin2hex(random_bytes(18));
$monthlyPost = ['email' => 'monthly@example.test', 'password' => $monthlyPassword];
$users->save(new CodeIgniter\Shield\Entities\User($monthlyPost + ['active' => 1]));
$monthlyUser = (int) $users->getInsertID();
$monthlyLogin = new SignIn();
$monthlyLogin->initController($request, service('response', null, false), service('logger'));
$request->setMethod('POST')->setGlobal('post', $monthlyPost);
$monthlyLogin->loginAction();
$rememberTable = config('Auth')->tables['remember_tokens'];
check(auth()->loggedIn() && session(MonthlyLogin::DEADLINE) === MonthlyLogin::deadline()
    && $db->table($rememberTable)->where('user_id', $monthlyUser)->countAllResults() === 0,
    'Default login sets a monthly cutoff without a persistent token');
$monthlyFilter = new CredentialSession();
session()->set(MonthlyLogin::DEADLINE, time() - 1);
check($monthlyFilter->before($request)?->getHeaderLine('Location') === site_url('login')
    && ! session(config('Auth')->sessionConfig['field']), 'An active session cannot cross the monthly cutoff');
Config\Services::resetSingle('auth');
$request->setGlobal('post', $monthlyPost + ['remember_month' => '1']);
$request->setHeader('X-HRM-Form', '1');
$monthlyResponse = $formFilter->after($request, $monthlyLogin->loginAction());
$request->removeHeader('X-HRM-Form');
$rememberCookie = $monthlyResponse->getCookie(MonthlyLogin::COOKIE);
check($rememberCookie && $rememberCookie->isHTTPOnly() && $rememberCookie->getExpiresTimestamp() === MonthlyLogin::deadline(),
    'AJAX sign-in issues a private cookie with a fixed expiry');
$rememberValue = $rememberCookie->getValue();
session()->remove(array_keys(session()->get()));
Config\Services::resetSingle('auth');
$request->setMethod('POST')->setGlobal('cookie', [MonthlyLogin::COOKIE => $rememberValue]);
$monthlyFilter->before($request);
check(! auth()->loggedIn(), 'A remembered cookie cannot authenticate a POST');
$request->setMethod('GET');
$monthlyFilter->before($request);
$monthlyRedirect = Config\Services::redirectresponse(null, false)->to('/');
$monthlyFilter->after($request, $monthlyRedirect);
$renewed = $monthlyRedirect->getCookie(MonthlyLogin::COOKIE);
check((int) auth()->id() === $monthlyUser && $renewed && $renewed->getValue() !== $rememberValue
    && $renewed->getExpiresTimestamp() === MonthlyLogin::deadline()
    && ! MonthlyLogin::restore($rememberValue, $monthlyRedirect), 'Restoration rotates the cookie without extending its lifetime');
// A second tab sent the original cookie before the first response arrived.
$restoredSession = session()->get();
session()->remove(array_keys($restoredSession));
Config\Services::resetSingle('auth');
Config\Services::resetSingle('response');
$monthlyFilter->before($request);
check(! auth()->loggedIn() && ! service('response')->hasCookie(MonthlyLogin::COOKIE),
    'A parallel stale GET cannot authenticate or overwrite the rotated cookie');
session()->set($restoredSession);
Config\Services::resetSingle('auth');
$request->setMethod('POST')->setGlobal('cookie', []);
$monthlyLogin->logoutAction();
check(! MonthlyLogin::restore($renewed->getValue(), $monthlyRedirect), 'Sign-out revokes remembered access');
echo "Passed monthly login cutoff, opt-in, AJAX restoration, rotation and logout checks.\n";

Config\Services::resetSingle('response');
config('Auth')->actions['login'] = \App\Modules\Access\Authentication\ExpiringEmail2FA::class;
Config\Services::resetSingle('auth');
Config\Services::resetSingle('redirectresponse');
$request->setGlobal('post', $monthlyPost + ['remember_month' => '1']);
$pendingLogin = $monthlyLogin->loginAction();
check(auth('session')->getAuthenticator()->isPending() && ! $pendingLogin->hasCookie(MonthlyLogin::COOKIE),
    'Remember me waits for email verification');
$challenge = new \App\Modules\Access\Authentication\ExpiringEmail2FA();
$rate = new \App\Modules\Access\Filters\AuthRate();
$checkLimit = static function (string $name, int $allowed) use ($request, $rate): void {
    for ($i = 0; $i < $allowed; $i++) {
        check($rate->before($request, [$name]) === null, "Allow $name within its budget");
    }
    $limited = $rate->before($request, [$name]);
    check($limited?->getStatusCode() === 429 && (int) $limited->getHeaderLine('Retry-After') > 0,
        "Limit $name with retry guidance");
    Config\Services::resetSingle('response');
};
$checkLimit('login', 5);
\App\Modules\Access\Services\AuthLimits::loginSucceeded($request->getIPAddress(), strtoupper($monthlyPost['email']));
check($rate->before($request, ['login']) === null, 'Successful login clears the normalized account limit');
$checkLimit('invite', 10);
$checkLimit('show', 3);
$checkLimit('send', 3);
// Let the shared challenge IP bucket refill before isolating the per-code checks.
service('throttler')->setTestTime(time() + MINUTE);
$code = $challenge->createIdentity(auth('session')->getAuthenticator()->getPendingUser());
$checkLimit('verify', 5);
$code = $challenge->createIdentity(auth('session')->getAuthenticator()->getPendingUser());
check($rate->before($request, ['verify']) === null, 'A replacement challenge has its own verification counter');
$request->setGlobal('post', ['token' => $code]);
$verifiedLogin = $challenge->verify($request);
check(auth()->loggedIn() && $verifiedLogin->hasCookie(MonthlyLogin::COOKIE), 'Verified credentials issue a monthly token');
$checkLimit('email', 6);
$checkLimit('password', 6);
Config\Services::resetSingle('throttler');
$db->table($rememberTable)->where('user_id', $monthlyUser)->update(['expires' => gmdate('Y-m-d H:i:s', time() - 1)]);
check(! MonthlyLogin::restore($verifiedLogin->getCookie(MonthlyLogin::COOKIE)->getValue(), $verifiedLogin),
    'Expired tokens fail even when the browser still presents the cookie');
auth()->logout();
config('Auth')->actions['login'] = null;
echo "Passed sign-in and challenge limits.\n";
echo "Passed email challenge and stale cookie checks.\n";
