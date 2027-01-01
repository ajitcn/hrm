<?php

declare(strict_types=1);

namespace App\Modules\Access\Services;

use App\Modules\Communications\Services\PrivateSmtpEmail;
use Throwable;

class PasswordRecoveryMail
{
    public function schedule(string $address, #[\SensitiveParameter] string $subject, #[\SensitiveParameter] string $body): void
    {
        // Keep delivery outside the HTTP response on PHP-FPM. No reset secrets in URLs or job logs.
        $config = clone config('Email');
        register_shutdown_function(static function () use ($config, $address, $subject, $body): void {
            session_write_close();
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            try {
                if ($config->protocol === 'smtp' && $config->SMTPHost !== '' && $config->fromEmail !== '') {
                    $config->recipients = '';
                    $config->SMTPKeepAlive = false;
                    $config->newline = $config->CRLF = "\r\n";
                    if ((new PrivateSmtpEmail($config))->setFrom($config->fromEmail, $config->fromName)
                        ->setTo($address)->setMailType('text')->setSubject($subject)->setMessage($body)->send()) {
                        return;
                    }
                }
            } catch (Throwable) {
                // SMTP exceptions can contain credentials, addresses and the message itself.
            }
            log_message('error', 'Password recovery email delivery was not confirmed. Check the server SMTP configuration.');
        });
    }
}
