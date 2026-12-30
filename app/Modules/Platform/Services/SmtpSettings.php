<?php

namespace App\Modules\Platform\Services;

use App\Modules\Access\Services\AdminAccess;
use App\Modules\Communications\Services\SmtpDelivery;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Platform\Models\SmtpProfileModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Encryption\Encryption;
use DomainException;
use Throwable;

final class SmtpSettings
{
    public function __construct(private BaseConnection $db)
    {
    }

    public function save(#[\SensitiveParameter] array $form): string
    {
        $user = auth()->user();
        if (! AdminAccess::platform($user)) {
            throw new DomainException('Platform access required.');
        }
        $model = new SmtpProfileModel($this->db);
        if (! $model->ready() || strlen(config('Encryption')->key) < 32) {
            throw new DomainException('Apply the SMTP migration and configure the application encryption key first.');
        }
        $before = $model->current();
        $revision = (int) ($before['revision'] ?? 0);
        if (($form['revision'] ?? null) !== (string) $revision) {
            throw new DomainException('Settings changed. Reload before saving.');
        }
        $values = [];
        foreach (['host' => 253, 'username' => 254, 'sender' => 254, 'sender_name' => 100] as $key => $max) {
            $value = $form[$key] ?? null;
            if (! is_string($value) || trim($value) === '' || mb_strlen($value) > $max || preg_match('/[\x00-\x1F\x7F]/', $value)) {
                throw new DomainException('Complete all SMTP server and sender fields using single-line values.');
            }
            $values[$key] = trim($value);
        }
        $values['host'] = strtolower($values['host']);
        if (! in_array($values['host'], SmtpDelivery::hosts(), true)
            || ! in_array($form['port'] ?? '', ['465', '587'], true)
            || ! filter_var($values['sender'], FILTER_VALIDATE_EMAIL)) {
            throw new DomainException('Choose a supported SMTP server, secure port and valid sender email.');
        }
        $password = $form['smtp_password'] ?? '';
        if (! is_string($password) || strlen($password) > 1024 || preg_match('/[\r\n\x00]/', $password)) {
            throw new DomainException('Enter a valid SMTP credential.');
        }
        if ($password === '') {
            if (! $before || $before['host'] !== $values['host'] || $before['username'] !== $values['username']) {
                throw new DomainException('Enter the SMTP password when setting up or changing the server or username.');
            }
            $values['password_cipher'] = $before['password_cipher'];
        } else {
            try {
                $values['password_cipher'] = base64_encode((new Encryption())->initialize(config('Encryption'))->encrypt($password));
            } catch (Throwable) {
                throw new DomainException('Unable to encrypt the SMTP password. Check the application encryption key.');
            }
        }
        $values += [
            'port' => (int) $form['port'], 'updated_at' => Administration::now(),
            'invitations' => (int) (($form['invitations'] ?? '') === '1'),
            'announcements' => (int) (($form['announcements'] ?? '') === '1'),
        ];
        $admin = new Administration($this->db);
        $admin->write(function () use ($admin, $model, $values, $revision, $user, $before): void {
            $model->store($values, $revision);
            $safe = array_flip(['revision', 'port', 'invitations', 'announcements']);
            $admin->record((int) $user->id, 'smtp.updated', 1, [], array_intersect_key($before ?? [], $safe),
                array_intersect_key($values, $safe) + ['revision' => $revision + 1]);
        });
        return 'SMTP settings saved. Send a test email to check delivery.';
    }
}
