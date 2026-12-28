<?= $this->extend('App\Modules\Access\Views\auth_shell') ?>
<?= $this->section('title') ?><?= esc(workspace_text('Enter your code')) ?><?= $this->endSection() ?>
<?= $this->section('auth_form') ?>
<h1><?= esc(workspace_text('Enter your code')) ?></h1>
<p class="muted">Enter the verification code sent to your work email. Verification codes are valid for five minutes.</p>
<?php if ($error = session('error')): ?><p class="feedback error" role="alert"><?= esc($error) ?></p><?php endif ?>
<form class="stack" action="<?= esc(url_to('auth-action-verify'), 'attr') ?>" method="post" data-sign-in-landing="<?= esc(site_url('/'), 'attr') ?>">
    <?= csrf_field() ?>
    <label><?= esc(workspace_text('Verification code')) ?><input name="token" inputmode="numeric" pattern="[0-9]+" autocomplete="one-time-code" required></label>
    <button type="submit"><?= esc(workspace_text('Verify and sign in')) ?></button>
</form>
<?= $this->endSection() ?>
