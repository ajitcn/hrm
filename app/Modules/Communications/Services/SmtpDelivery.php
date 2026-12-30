<?php

namespace App\Modules\Communications\Services;

use App\Modules\Platform\Models\SmtpProfileModel;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Encryption\Encryption;
use Throwable;

class SmtpDelivery
{
    public const PROVIDERS = [
        'hostinger' => ['label' => 'Hostinger Email', 'host' => 'smtp.hostinger.com', 'port' => '465',
            'hint' => 'Use your full Hostinger mailbox address and mailbox password.'],
        'gmail' => ['label' => 'Gmail', 'host' => 'smtp.gmail.com', 'port' => 587,
            'hint' => 'Use your full Gmail address and a Google app password.'],
        'outlook' => ['label' => 'Outlook (Microsoft 365)', 'host' => 'smtp.office365.com', 'port' => 587,
            'hint' => 'Requires a Microsoft 365 mailbox allowing password-based SMTP AUTH. Personal Outlook.com requires OAuth and is unsupported.'],
        'zoho' => ['label' => 'Zoho', 'host' => 'smtp.zoho.com', 'port' => 465,
            'hint' => 'Check your Zoho data center. For India, choose smtp.zoho.in if specified by Zoho.'],
        'custom' => ['label' => 'Custom SMTP', 'host' => '', 'port' => 587,
            'hint' => 'Choose an approved relay and secure port. Additional servers require notifications.smtpAllowedHosts in the deployment environment.'],
    ];

    public static function providerFor(string $host): string
    {
        if ($host === 'smtp.zoho.in') {
            return 'zoho';
        }
        foreach (self::PROVIDERS as $key => $preset) {
            if ($preset['host'] === $host) {
                return $key;
            }
        }
        return 'custom';
    }

    private ?array $profile;

    public function __construct(BaseConnection $db)
    {
        $this->profile = (new SmtpProfileModel($db))->current();
    }

    public static function hosts(): array
    {
        // Custom relays are explicitly trusted by the deployment operator.
        $hosts = array_merge(array_filter(array_column(self::PROVIDERS, 'host')), [
            'smtp.zoho.in', 'smtp.sendgrid.net', 'smtp-relay.brevo.com', 'smtp.mailgun.org', 'smtp.postmarkapp.com',
        ]);
        foreach (explode(',', (string) env('notifications.smtpAllowedHosts', '')) as $entry) {
            $host = strtolower(trim($entry));
            if (str_contains($host, '.') && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                $hosts[] = $host;
            }
        }
        return array_unique($hosts);
    }

    public function configured(string $purpose): bool
    {
        return in_array($purpose, ['invitations', 'announcements'], true)
            && ! empty($this->profile[$purpose]);
    }

    public function invitation(string $recipient, string $code): string
    {
        if (! $this->configured('invitations')) {
            return 'manual';
        }
        $app = config('App');
        $url = rtrim($app->baseURL, '/') . '/' . ($app->indexPage ? $app->indexPage . '/' : '') . 'invitation';
        $body = "You have been invited to New Roots HRM.\n\nOpen $url\n\nYour one-time invitation code:\n$code\n\n"
            . "The code expires in 48 hours. If you have an account, sign in first, then open the invitation page.\n"
            . 'If you did not expect this invitation, ignore this email and contact your HR team.';
        return $this->send($recipient, 'Your New Roots HRM invitation', $body) ? 'accepted' : 'failed';
    }

    public function send(string $recipient, string $subject, string $body): bool
    {
        $profile = $this->profile;
        if (! $profile || ! in_array($profile['host'], self::hosts(), true)
            || ! filter_var($recipient, FILTER_VALIDATE_EMAIL) || ! in_array((int) $profile['port'], [465, 587], true)) {
            return false;
        }
        try {
            $config = clone config('Email');
            $config->protocol = 'smtp';
            $config->SMTPHost = $profile['host'];
            $config->SMTPPort = (int) $profile['port'];
            $config->SMTPCrypto = $config->SMTPPort === 465 ? '' : 'tls';
            $config->SMTPTimeout = 8;
            $config->SMTPKeepAlive = false;
            $config->SMTPUser = $profile['username'];
            $config->SMTPPass = (new Encryption())->initialize(config('Encryption'))
                ->decrypt(base64_decode($profile['password_cipher'], true));
            $config->fromEmail = $profile['sender'];
            $config->fromName = $profile['sender_name'];
            $config->recipients = '';
            $config->newline = $config->CRLF = "\r\n";
            $email = (new PrivateSmtpEmail($config))->setFrom($config->fromEmail, $config->fromName)
                ->setTo($recipient)->setMailType('text')->setSubject($subject)->setMessage($body);
            return $this->transmit($email);
        } catch (Throwable) {
            return false;
        }
    }

    protected function transmit(#[\SensitiveParameter] PrivateSmtpEmail $email): bool
    {
        return $email->send();
    }
}
