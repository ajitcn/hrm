<?php

namespace App\Modules\Communications\Services;

use Config\Services;

class AnnouncementTransport
{
    private const MESSAGE = 'You have a new announcement. Sign in to your HR workspace and open My notifications.';
    public const CHANNELS = ['email', 'sms', 'whatsapp'];

    public function __construct(private ?SmtpDelivery $smtp = null)
    {
    }

    public function configured(string $channel): bool
    {
        if ($channel === 'email') {
            $this->smtp ??= new SmtpDelivery(db_connect());
            if ($this->smtp->configured('announcements')) {
                return true;
            }
            return config('Email')->protocol === 'smtp' && config('Email')->SMTPHost !== ''
                && filter_var(config('Email')->fromEmail, FILTER_VALIDATE_EMAIL) !== false;
        }
        if (! in_array($channel, self::CHANNELS, true)) {
            return false;
        }
        $account = $this->setting('twilioAccountSid');
        $sender = $this->setting($channel === 'sms' ? 'twilioSmsFrom' : 'twilioWhatsAppFrom');
        return preg_match('/\AAC[0-9a-f]{32}\z/i', $account) === 1 && $this->setting('twilioAuthToken') !== ''
            && preg_match('/\A\+[1-9][0-9]{7,14}\z/', $sender) === 1
            && ($channel === 'sms' || preg_match('/\AHX[0-9a-f]{32}\z/i', $this->setting('twilioWhatsAppContentSid')) === 1)
            && extension_loaded('curl');
    }

    public function send(string $channel, string $destination): bool
    {
        if (! $this->configured($channel)) {
            return false;
        }
        if ($channel === 'email') {
            if ($this->smtp->configured('announcements')) {
                return $this->smtp->send($destination, 'New HR announcement', self::MESSAGE);
            }
            $config = config('Email');
            return Services::email(null, false)
                ->setFrom($config->fromEmail, $config->fromName)->setTo($destination)
                ->setMailType('text')->setSubject('New HR announcement')->setMessage(self::MESSAGE)->send();
        }
        $account = $this->setting('twilioAccountSid');
        $form = $channel === 'sms' ? [
            'To' => $destination, 'From' => $this->setting('twilioSmsFrom'), 'Body' => self::MESSAGE,
        ] : [
            'To' => 'whatsapp:' . $destination, 'From' => 'whatsapp:' . $this->setting('twilioWhatsAppFrom'),
            'ContentSid' => $this->setting('twilioWhatsAppContentSid'),
        ];
        $response = Services::curlrequest(getShared: false)->post("https://api.twilio.com/2010-04-01/Accounts/$account/Messages.json", [
            'form_params' => $form, 'auth' => [$account, $this->setting('twilioAuthToken')],
            'http_errors' => false, 'allow_redirects' => false, 'verify' => true, 'connect_timeout' => 4, 'timeout' => 10,
        ]);
        return $response->getStatusCode() === 201;
    }

    private function setting(string $name): string
    {
        return trim((string) env('notifications.' . $name, ''));
    }
}
