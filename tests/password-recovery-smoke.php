<?php

declare(strict_types=1);

use App\Modules\Access\Controllers\PasswordRecoveryController;
use App\Modules\Access\Filters\AuthRate;
use App\Modules\Access\Services\AccountPassword;
use App\Modules\Access\Services\PasswordRecovery;
use App\Modules\Access\Services\PasswordRecoveryMail;
use CodeIgniter\Shield\Entities\User;

(static function () use ($db, $users, $request): void {
    $mail = new class extends PasswordRecoveryMail {
        public array $messages = [];
        public function schedule(string $address, string $subject, string $body): void
        {
            $this->messages[] = [$address, $body];
        }
        public function code(): string
        {
            check(preg_match('/\b[0-9]{8}\b/', end($this->messages)[1], $parts) === 1, 'Eight-digit reset code');
            return $parts[0];
        }
    };
    $service = new PasswordRecovery($db, $mail);
    $email = 'recover@example.test';
    $old = bin2hex(random_bytes(18));
    $next = bin2hex(random_bytes(18));
    $users->save(new User(['email' => $email, 'password' => $old, 'active' => 1]));
    $user = $users->findByCredentials(['email' => $email]);
    $users->save(new User(['email' => 'inactive-recover@example.test', 'password' => $old, 'active' => 0]));
    $db->table(config('Auth')->tables['users'])->where('id', $users->getInsertID())->update(['active' => 0]);
    $reject = static function (callable $operation): void {
        try {
            $operation();
            throw new RuntimeException('Unexpected password recovery success');
        } catch (DomainException) {
        }
    };
    $controller = new PasswordRecoveryController();
    $controller->initController($request, service('response', null, false), service('logger'));
    check(str_contains($controller->index()->getBody(), 'Send reset code'), 'Recovery request renders');
    foreach (['absent@example.test', 'inactive-recover@example.test'] as $address) {
        $service->start($address);
        check($service->pending() && ! $mail->messages, 'Inactive and missing accounts receive no email');
        check(str_contains($controller->reset()->getBody(), 'If the account is eligible'), 'Show the same reset form');
    }
    $service->start(strtoupper($email));
    $code = $mail->code();
    $state = session('hrm_password_recovery');
    $earlierCode = $code;
    check($mail->messages[0][0] === $email && ! str_contains(serialize($state), $code), 'Send to stored email and keep only a hash');
    session()->remove('hrm_password_recovery');
    $reject(fn () => $service->finish($code, $next, $next));
    session()->set('hrm_password_recovery', ['expires' => time() - 1] + $state);
    $reject(fn () => $service->finish($code, $next, $next));
    $service->start($email);
    $code = $mail->code();
    for ($i = 0; $i < 5; $i++) {
        $reject(fn () => $service->finish('00000000', $next, $next));
    }
    $reject(fn () => $service->finish($code, $next, $next));
    $service->start($email);
    $code = $mail->code();
    $reject(fn () => $service->finish($code, $next, $old));
    $reject(fn () => $service->finish($code, 'short', 'short'));
    $reject(fn () => $service->finish($code, $old, $old));
    $remember = config('Auth')->tables['remember_tokens'];
    (new App\Modules\Access\Models\MonthlyLoginModel($db))->rememberUser(
        $user, bin2hex(random_bytes(12)), bin2hex(random_bytes(32)), gmdate('Y-m-d H:i:s', time() + DAY),
    );
    $service->finish($code, $next, $next);
    check(! auth()->loggedIn() && ! $service->pending() && $db->table($remember)->where('user_id', $user->id)->countAllResults() === 0,
        'Reset consumes the code, revokes persistent logins and does not sign in');
    $reject(fn () => $service->finish($code, $next, $next));
    session()->set('hrm_password_recovery', $state);
    $reject(fn () => $service->finish($earlierCode, $old, $old));
    $after = $users->findByCredentials(['email' => $email]);
    AccountPassword::bind((int) $user->id, $user->getPasswordHash(), $email);
    check(! AccountPassword::matches($after) && service('passwords')->verify($next, $after->getPasswordHash())
        && ! service('passwords')->verify($old, $after->getPasswordHash()), 'Old sessions and password expire immediately');
    $audit = $db->table('hr_admin_audit')->where(['action' => 'account.password_reset', 'actor_id' => $user->id])->get()->getResultArray();
    check(count($audit) === 1 && ! str_contains(serialize($audit), $code) && ! str_contains(serialize($audit), $next)
        && str_contains(end($mail->messages)[1], 'was reset'), 'One safe audit record and a change notification');
    $rate = new AuthRate();
    $request->setMethod('POST')->setGlobal('post', ['email' => $email]);
    for ($i = 0; $i < 3; $i++) {
        check($rate->before($request, ['recover']) === null, 'Allow reset requests within budget');
    }
    check($rate->before($request, ['recover'])?->getStatusCode() === 429, 'Limit reset requests');
    echo "Passed password recovery, expiry, guess limits, replay, policy and session revocation checks.\n";
})();
