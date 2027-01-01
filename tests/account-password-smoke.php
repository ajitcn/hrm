<?php

declare(strict_types=1);

use App\Modules\Access\Controllers\PasswordController;
use App\Modules\Access\Controllers\SignIn;
use App\Modules\Access\Filters\CredentialSession;
use App\Modules\Access\Services\AccountPassword;
use App\Modules\Access\Services\MonthlyLogin;

foreach (['GET' => 'index', 'POST' => 'update'] as $verb => $method) {
    $router = new CodeIgniter\Router\Router($routes, $request->setMethod($verb));
    $router->handle('account/password');
    check($router->methodName() === $method && in_array('session', $router->getFilters(), true), 'Password route requires session');
}

$passwordPage = new PasswordController();
$passwordPage->initController($request, service('response', null, false), service('logger'));
foreach ([$adminUser, $orgAdmin, $staff] as $account) {
    $switchCaseActor($account);
    $markup = $passwordPage->index()->getBody();
    check(str_contains($markup, 'Change password') && substr_count($markup, 'type="password"') === 3,
        'Password form is available across workspaces');
}
auth()->logout();
check($passwordPage->update()->getHeaderLine('Location') === site_url('login'), 'Signed-out users cannot change passwords');

$accountEmail = 'account-password@example.test';
$currentSecret = bin2hex(random_bytes(18));
$newSecret = bin2hex(random_bytes(18));
$users->save(new CodeIgniter\Shield\Entities\User(['email' => $accountEmail, 'password' => $currentSecret, 'active' => 1]));
$login = new SignIn();
$login->initController($request, service('response', null, false), service('logger'));
$request->setGlobal('post', ['email' => $accountEmail, 'password' => $newSecret]);
$login->loginAction();
check(! auth()->loggedIn() && session('_ci_old_input') === null, 'Failed login does not flash credentials');
$request->setGlobal('post', ['email' => $accountEmail, 'password' => $currentSecret, 'remember_month' => '1']);
$passwordLogin = $login->loginAction();
check(! empty($passwordLogin->getCookie(MonthlyLogin::COOKIE)?->getValue()), 'Remembered login requested before password change');
check(auth()->loggedIn() && AccountPassword::matches(auth()->user()), 'Login binds the session to its password version');
$oldBinding = session('hrm_credential');
$accountId = (int) auth()->id();
$payload = ['current_password' => $currentSecret, 'new_password' => $newSecret, 'confirm_password' => $newSecret, 'user_id' => $adminId];
$originalAdminHash = $users->findById($adminId)->getPasswordHash();
foreach ([
    ['current_password' => 'wrong'],
    ['confirm_password' => 'mismatch'],
    ['new_password' => 'short', 'confirm_password' => 'short'],
    ['new_password' => $currentSecret, 'confirm_password' => $currentSecret],
    ['new_password' => ['invalid']],
] as $invalid) {
    $request->setGlobal('post', $invalid + $payload);
    $passwordPage->update();
    check(session()->getFlashdata('admin_error') && service('passwords')->verify($currentSecret, $users->findById($accountId)->getPasswordHash()),
        'Invalid password changes leave the credential intact');
    session()->remove('admin_error');
}
$request->setGlobal('post', $payload);
$request->setHeader('X-HRM-Form', '1');
$changed = $formFilter->after($request, $passwordPage->update());
$request->removeHeader('X-HRM-Form');
$freshAccount = $users->findById($accountId);
check($db->table(config('Auth')->tables['remember_tokens'])->where('user_id', $accountId)->countAllResults() === 0,
    'Changing a password revokes remembered logins');
check(json_decode($changed->getBody(), true)['location'] === site_url('account/password')
    && session()->getFlashdata('admin_notice') && AccountPassword::matches($freshAccount)
    && service('passwords')->verify($newSecret, $freshAccount->getPasswordHash())
    && ! service('passwords')->verify($currentSecret, $freshAccount->getPasswordHash())
    && $users->findById($adminId)->getPasswordHash() === $originalAdminHash, 'AJAX change updates only the signed-in identity');
$accountAudit = $db->table('hr_admin_audit')->where(['actor_id' => $accountId, 'action' => 'account.password_changed'])->get()->getResultArray();
check(count($accountAudit) === 1 && ! str_contains(json_encode($accountAudit), $newSecret), 'Password audit excludes credentials');
$switchCaseActor($freshAccount);
session()->set(MonthlyLogin::DEADLINE, MonthlyLogin::deadline());
session()->set('hrm_credential', $oldBinding);
check((new CredentialSession())->before($request)?->getHeaderLine('Location') === site_url('login') && ! auth()->loggedIn(),
    'A stale session loses access on its next request');
echo "Passed account password, failed login privacy, role access, shared AJAX, audit and stale session checks.\n";

$emailPage = new App\Modules\Access\Controllers\EmailController();
$emailPage->initController($request, service('response', null, false), service('logger'));
check($emailPage->update()->getHeaderLine('Location') === site_url('login'), 'Email changes require authentication');
$request->setGlobal('post', ['email' => $accountEmail, 'password' => $newSecret]);
$login->loginAction();
check(str_contains(html_entity_decode($emailPage->index()->getBody()), $accountEmail), 'Owner sees their sign-in email');
$newLoginEmail = 'updated-owner@example.test';
$emailPost = ['new_email' => $newLoginEmail, 'confirm_email' => $newLoginEmail,
    'current_password' => $newSecret, 'user_id' => $adminId];
foreach ([['current_password' => 'wrong'], ['confirm_email' => 'other@example.test'],
    ['new_email' => $orgAdmin->email, 'confirm_email' => $orgAdmin->email]] as $invalid) {
    $request->setGlobal('post', $invalid + $emailPost);
    $emailPage->update();
    check($users->findById($accountId)->email === $accountEmail, 'Invalid email changes leave login intact');
}
$request->setGlobal('post', $emailPost);
$request->setHeader('X-HRM-Form', '1');
$emailReply = $formFilter->after($request, $emailPage->update());
$request->removeHeader('X-HRM-Form');
$emailAuth = auth('session')->getAuthenticator();
check(json_decode($emailReply->getBody(), true)['location'] === site_url('account/email')
    && AccountPassword::matches($users->findById($accountId))
    && $emailAuth->check(['email' => $newLoginEmail, 'password' => $newSecret])->isOK()
    && ! $emailAuth->check(['email' => $accountEmail, 'password' => $newSecret])->isOK()
    && $db->table('hr_admin_audit')->where(['actor_id' => $accountId, 'action' => 'account.email_changed'])->countAllResults() === 1,
    'Account owner changes only their own email and Shield accepts only the new login');
auth()->logout();
echo "Passed owner-only email change and old/new sign-in checks.\n";
require __DIR__ . '/monthly-login-smoke.php';
require __DIR__ . '/password-recovery-smoke.php';
