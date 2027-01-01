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
check(! $verifiedLogin->hasCookie(MonthlyLogin::VERIFIED_COOKIE), 'Non-admin logins still require email verification each time');
$checkLimit('email', 6);
$checkLimit('password', 6);
Config\Services::resetSingle('throttler');
$db->table($rememberTable)->where('user_id', $monthlyUser)->update(['expires' => gmdate('Y-m-d H:i:s', time() - 1)]);
check(! MonthlyLogin::restore($verifiedLogin->getCookie(MonthlyLogin::COOKIE)->getValue(), $verifiedLogin),
    'Expired tokens fail even when the browser still presents the cookie');
auth()->logout();
$db->table('hr_tenants')->insert(['name' => 'Monthly test']);
$monthlyTenant = (int) $db->insertID();
$db->table('hr_companies')->insert(['name' => 'Monthly test', 'tenant_id' => $monthlyTenant]);
$monthlyCompany = (int) $db->insertID();
$monthlyGrant = ['tenant_id' => $monthlyTenant, 'company_id' => $monthlyCompany, 'user_id' => $monthlyUser,
    'role' => 'org_admin', 'branch_key' => 0, 'granted_at' => gmdate('Y-m-d H:i:s')];
$db->table('hr_access_grants')->insert($monthlyGrant);
$monthlyReset = static function (array $cookies) use ($request, $monthlyPost): void {
    session()->remove(array_keys(session()->get()));
    foreach (['auth', 'response', 'redirectresponse'] as $serviceName) {
        Config\Services::resetSingle($serviceName);
    }
    $request->setMethod('POST')->setGlobal('cookie', $cookies)->setGlobal('post', $monthlyPost);
};
$monthlyReset([]);
$firstAdminLogin = $monthlyLogin->loginAction();
check(auth()->getAuthenticator()->isPending() && ! $firstAdminLogin->hasCookie(MonthlyLogin::VERIFIED_COOKIE),
    'A new browser needs a code before receiving proof');
$code = $challenge->createIdentity(auth()->getAuthenticator()->getPendingUser());
$request->setGlobal('post', ['token' => $code]);
$adminVerified = $challenge->verify($request);
$proof = $adminVerified->getCookie(MonthlyLogin::VERIFIED_COOKIE);
check(auth()->loggedIn() && $proof && $proof->isHTTPOnly() && $proof->getExpiresTimestamp() === MonthlyLogin::deadline()
    && $db->table($rememberTable)->where('user_id', $monthlyUser)->countAllResults() === 0,
    'Email verification without opt-in stores only the monthly email proof');
$proofCookies = [MonthlyLogin::VERIFIED_COOKIE => $proof->getValue()];
$monthlyReset($proofCookies);
$request->setMethod('GET');
$monthlyFilter->before($request);
check(! auth()->loggedIn(), 'Email verification cannot restore a session');
$request->setMethod('POST')->setGlobal('post', $monthlyPost + ['remember_month' => '1']);
$adminAgain = $monthlyLogin->loginAction();
check(auth()->loggedIn() && $adminAgain->hasCookie(MonthlyLogin::COOKIE), 'Same browser can opt in without repeating OTP');
$monthlyReset($proofCookies + [MonthlyLogin::COOKIE => $adminAgain->getCookie(MonthlyLogin::COOKIE)->getValue()]);
$request->setMethod('GET');
$monthlyFilter->before($request);
check((int) auth()->id() === $monthlyUser, 'Opt-in restores the verified admin on GET with production challenge enabled');
$request->setMethod('POST');
$monthlyLogin->logoutAction();
$monthlyReset($proofCookies);
$monthlyLogin->loginAction();
check(auth()->loggedIn(), 'After logout the password is sufficient in the verified browser this month');
$monthlyAdmin = auth()->user();
auth()->logout();
$monthlyReset([MonthlyLogin::VERIFIED_COOKIE => str_repeat('0', 32) . substr($proof->getValue(), 32)]);
check($challenge->appliesTo($monthlyAdmin), 'Modified email proof is rejected');
$monthlyReset($proofCookies);
check(! $challenge->appliesTo($monthlyAdmin), 'Original proof is accepted');
$originalPrefix = config('Cookie')->prefix;
config('Cookie')->prefix = 'nr_';
$originalDefaults = CodeIgniter\Cookie\Cookie::setDefaults(config('Cookie'));
try {
    check($challenge->appliesTo($monthlyAdmin), 'A prefixed application ignores an unprefixed proof');
    $prefixedProof = ['nr_' . MonthlyLogin::VERIFIED_COOKIE => $proof->getValue()];
    $monthlyReset($prefixedProof);
    $request->setGlobal('post', $monthlyPost + ['remember_month' => '1']);
    $prefixedLogin = $monthlyLogin->loginAction();
    $persistent = $prefixedLogin->getCookie(MonthlyLogin::COOKIE);
    check(auth()->loggedIn() && $persistent?->getPrefixedName() === 'nr_hrm_month',
        'A prefixed verification cookie satisfies the email step after logout');
    $monthlyReset($prefixedProof + [$persistent->getPrefixedName() => $persistent->getValue()]);
    $request->setMethod('GET');
    $monthlyFilter->before($request);
    $rotated = service('response')->getCookie(MonthlyLogin::COOKIE);
    check((int) auth()->id() === $monthlyUser && $rotated?->getPrefixedName() === 'nr_hrm_month'
        && $rotated->getValue() !== $persistent->getValue(), 'A prefixed remember cookie restores and rotates after session expiry');
    $request->setMethod('POST');
    $monthlyLogin->logoutAction();
    check(! MonthlyLogin::restore($rotated->getValue(), $prefixedLogin), 'Signing out revokes the prefixed remember token');
} finally {
    config('Cookie')->prefix = $originalPrefix;
    CodeIgniter\Cookie\Cookie::setDefaults($originalDefaults);
    $monthlyReset($proofCookies);
}
$changedAdmin = clone $monthlyAdmin;
$changedAdmin->setEmail('changed-monthly@example.test');
check($challenge->appliesTo($changedAdmin), 'Login email changes require a fresh code');
$changedAdmin = clone $monthlyAdmin;
$changedAdmin->setPasswordHash(bin2hex(random_bytes(32)));
check($challenge->appliesTo($changedAdmin), 'Password changes require a fresh code');
CodeIgniter\I18n\Time::setTestNow(date('Y-m-d H:i:s', MonthlyLogin::deadline()));
try {
    check($challenge->appliesTo($monthlyAdmin), 'A retained verification cookie expires at the India month boundary');
} finally {
    CodeIgniter\I18n\Time::setTestNow();
}
$db->table('hr_access_grants')->where($monthlyGrant)->update(['revoked_at' => gmdate('Y-m-d H:i:s')]);
check($challenge->appliesTo($monthlyAdmin), 'Revoked admin grants invalidate monthly verification');
$monthlyReset([]);
config('Auth')->actions['login'] = null;
echo "Passed monthly organization admin verification and opt-in checks.\n";
echo "Passed sign-in and challenge limits.\n";
echo "Passed email challenge and stale cookie checks.\n";
