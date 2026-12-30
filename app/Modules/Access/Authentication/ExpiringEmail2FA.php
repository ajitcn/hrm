<?php

declare(strict_types=1);

namespace App\Modules\Access\Authentication;

use App\Modules\Access\Services\MonthlyLogin;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\I18n\Time;
use CodeIgniter\Shield\Authentication\Actions\Email2FA;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserIdentityModel;

final class ExpiringEmail2FA extends Email2FA
{
    private const CODE_MINUTES = 5;

    public function createIdentity(User $user): string
    {
        $identities = model(UserIdentityModel::class);
        $identities->deleteIdentitiesByType($user, $this->getType());

        return $identities->createCodeIdentity($user, [
            'type' => $this->getType(),
            'name' => 'login',
            'extra' => lang('Auth.need2FA'),
            'expires' => Time::now()->addMinutes(self::CODE_MINUTES)->toDateTimeString(),
        ], static fn (): string => random_string('nozero', 6));
    }

    public function handle(IncomingRequest $request): RedirectResponse|string
    {
        return $this->restartExpiredChallenge() ?? parent::handle($request);
    }

    public function verify(IncomingRequest $request): RedirectResponse|string
    {
        $result = $this->restartExpiredChallenge() ?? parent::verify($request);
        if ($result instanceof RedirectResponse && auth('session')->loggedIn()) {
            MonthlyLogin::finish($result);
        }
        return $result;
    }

    private function restartExpiredChallenge(): ?RedirectResponse
    {
        $user = auth('session')->getAuthenticator()->getPendingUser();
        $identity = $user === null ? null : model(UserIdentityModel::class)->getIdentityByType($user, $this->getType());
        if ($identity?->expires?->isAfter(Time::now())) {
            return null;
        }

        return redirect()->route('auth-action-show')
            ->with('error', 'This verification code expired. Request a new code.');
    }
}
