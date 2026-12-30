<?php

namespace App\Modules\Platform\Controllers;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Communications\Services\SmtpDelivery;
use App\Modules\Platform\Models\SmtpProfileModel;
use App\Modules\Platform\Services\SmtpSettings;
use DomainException;

final class SmtpController extends PlatformController
{
    public function __construct(private ?SmtpDelivery $delivery = null)
    {
    }

    public function index()
    {
        $model = new SmtpProfileModel();
        $profile = $model->current();
        $warning = match (true) {
            ! $model->ready() => 'Run php spark migrate --all to install SMTP settings.',
            strlen(config('Encryption')->key) < 32 => 'Configure the application encryption key before saving SMTP credentials.',
            default => '',
        };
        $hosts = [];
        foreach (SmtpDelivery::hosts() as $host) {
            $hosts[$host] = SmtpDelivery::providerFor($host);
        }
        return $this->page('smtp', [
            'smtp' => array_intersect_key($profile ?? [], array_flip([
                'revision', 'host', 'port', 'username', 'sender', 'sender_name', 'invitations', 'announcements',
            ])) + ['revision' => 0, 'port' => 587, 'sender_name' => 'New Roots HRM'],
            'hosts' => $hosts, 'warning' => $warning,
            'providers' => SmtpDelivery::PROVIDERS,
            'provider' => $profile ? SmtpDelivery::providerFor($profile['host']) : '',
            'testAddress' => auth()->user()->email,
        ]);
    }

    public function save()
    {
        return $this->change('admin/delivery/smtp', fn () => (new SmtpSettings(db_connect()))->save($this->request->getPost()));
    }

    public function test()
    {
        return $this->change('admin/delivery/smtp', function ($admin): string {
            $user = auth()->user();
            if (! AdminAccess::platform($user) || ! service('throttler')->check('smtp-test-' . $user->id, 3, MINUTE)) {
                throw new DomainException('Test unavailable. Check platform access or wait a minute.');
            }
            $sent = ($this->delivery ?? new SmtpDelivery(db_connect()))->send((string) $user->email, 'New Roots HRM email test',
                'Your New Roots HRM SMTP server delivered this test message. No employee data is included.');
            $admin->record((int) $user->id, 'smtp.test', 1, [], null, ['accepted' => $sent]);
            if (! $sent) {
                throw new DomainException('SMTP did not confirm delivery. Check the server, credentials, TLS and verified sender.');
            }
            return 'SMTP accepted the test email. Check your inbox and spam folder.';
        });
    }
}
