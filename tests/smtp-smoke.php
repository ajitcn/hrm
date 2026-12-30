<?php

use App\Modules\Communications\Services\AnnouncementTransport;
use App\Modules\Communications\Services\PrivateSmtpEmail;
use App\Modules\Communications\Services\SmtpDelivery;
use App\Modules\Organizations\Services\Administration;
use App\Modules\Platform\Controllers\SmtpController;
use App\Modules\Platform\Models\SmtpProfileModel;
use App\Modules\Platform\Services\SmtpSettings;

(static function () use ($db, $request, $adminId, $company, $switchCaseActor, $orgAdmin, $users, $formFilter): void {
    $settings = new SmtpSettings($db);
    $form = [
        'revision' => '0', 'host' => 'smtp.gmail.com', 'port' => '587', 'username' => 'sender@example.test',
        'sender' => 'sender@example.test', 'sender_name' => 'Test HR', 'smtp_password' => bin2hex(random_bytes(20)),
        'invitations' => '1', 'announcements' => '1',
    ];
    $reject = static function (array $values) use ($settings): void {
        try {
            $settings->save($values);
            throw new RuntimeException('Expected SMTP settings to reject the change');
        } catch (DomainException) {
        }
    };
    $switchCaseActor($orgAdmin);
    $reject($form);
    $switchCaseActor($users->findById($adminId));
    $reject(['host' => '127.0.0.1'] + $form);
    $reject(['host' => 'smtp.hostinger.com.example.test'] + $form);
    $reject(['port' => '25'] + $form);
    $settings->save($form);
    $reject($form);
    $profile = (new SmtpProfileModel($db))->current();
    $page = new SmtpController();
    $page->initController($request, service('response', null, false), service('logger'));
    $html = $page->index()->getBody();
    check(str_contains($html, 'data-smtp-provider') && str_contains($html, 'selected>Gmail</option>')
        && str_contains($html, 'name="host" list="smtp-servers"')
        && str_contains($html, 'value="smtp.hostinger.com" data-provider="hostinger"')
        && str_contains($html, 'data-host="smtp.office365.com"') && str_contains($html, 'data-port="465"')
        && SmtpDelivery::providerFor('smtp.zoho.in') === 'zoho'
        && SmtpDelivery::providerFor('smtp.sendgrid.net') === 'custom',
        'SMTP provider presets render and recognize saved regional and custom relays');
    $audit = $db->table('hr_admin_audit')->where('action', 'smtp.updated')->get()->getRowArray();
    check($audit && str_contains($html, 'Send test email') && str_contains($html, 'data-editor-trigger')
        && ! str_contains($html . $audit['after_json'], $profile['password_cipher'])
        && ! str_contains($html . $audit['after_json'] . $profile['password_cipher'], $form['smtp_password']),
        'SMTP secrets stay out of the settings page, audit and plaintext storage');
    $smtp = new class ($db) extends SmtpDelivery {
        public array $messages = [];
        public array $recipients = [];
        public bool $accept = true;

        public function send(string $recipient, string $subject, string $body): bool
        {
            $this->recipients[] = $recipient;
            return parent::send($recipient, $subject, $body);
        }

        protected function transmit(PrivateSmtpEmail $email): bool
        {
            $this->messages[] = $email;
            return $this->accept;
        }
    };
    $admin = new Administration($db, $smtp);
    $sent = $admin->inviteWithDelivery($adminId, $company, null, 'org_admin', 'invite-smtp@example.test');
    check(! isset($sent['invite_code']) && count($smtp->messages) === 1
        && $smtp->messages[0]->SMTPPass === $form['smtp_password'] && $smtp->messages[0]->SMTPCrypto === 'tls',
        'Invitation uses the decrypted credential and hides the accepted code');
    check((new AnnouncementTransport($smtp))->send('email', 'notice@example.test') && count($smtp->messages) === 2,
        'Announcement notifications use the configured relay');
    $smtp->accept = false;
    $failed = $admin->inviteWithDelivery($adminId, $company, null, 'org_admin', 'fallback-smtp@example.test');
    check(isset($failed['invite_code']) && $db->table('hr_invites')->where('token_hash', hash('sha256', $failed['invite_code']))
        ->countAllResults() === 1, 'Failed SMTP preserves the original manual code');
    $controller = new SmtpController($smtp);
    $controller->initController($request, service('response', null, false), service('logger'));
    $request->setMethod('POST')->setHeader('X-HRM-Form', '1');
    $request->setGlobal('post', ['recipient' => 'ignored@example.test']);
    foreach ([true, false] as $accepted) {
        $smtp->accept = $accepted;
        $response = $formFilter->after($request, $controller->test());
        $notice = session()->getFlashdata($accepted ? 'admin_notice' : 'admin_error');
        check($response->getStatusCode() === 200
            && json_decode($response->getBody(), true)['location'] === site_url('admin/delivery/smtp')
            && str_contains((string) $notice, $accepted ? 'SMTP accepted' : 'SMTP did not confirm')
            && end($smtp->recipients) === auth()->user()->email,
            'SMTP test returns AJAX feedback and only targets the current platform account');
    }
    $request->removeHeader('X-HRM-Form')->setMethod('GET');
    $request->setGlobal('post', []);
    session()->remove(['admin_error', 'admin_notice']);
    check($db->table('hr_admin_audit')->where('action', 'smtp.test')->countAllResults() === 2,
        'SMTP test audits acceptance and failure');
    $form = ['revision' => '1', 'smtp_password' => '', 'announcements' => '', 'invitations' => ''] + $form;
    $reject(['username' => 'changed@example.test'] + $form);
    $settings->save($form);
    check((new SmtpProfileModel($db))->current()['password_cipher'] === $profile['password_cipher']
        && (new SmtpDelivery($db))->invitation('manual@example.test', 'test') === 'manual',
        'Blank credential retains the secret and disabled invitations stay manual');
    $hostinger = ['revision' => '2', 'host' => ' SMTP.HOSTINGER.COM ', 'port' => '465'] + $form;
    $reject($hostinger);
    $settings->save(['smtp_password' => bin2hex(random_bytes(20))] + $hostinger);
    $saved = (new SmtpProfileModel($db))->current();
    check($saved['host'] === 'smtp.hostinger.com' && (int) $saved['port'] === 465
        && SmtpDelivery::providerFor($saved['host']) === 'hostinger', 'Typed Hostinger settings save with implicit TLS');
})();
