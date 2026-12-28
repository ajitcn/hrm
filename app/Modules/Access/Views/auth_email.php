<?= $this->extend('App\Modules\Access\Views\auth_shell') ?>
<?= $this->section('title') ?><?= esc(workspace_text('Verify your email')) ?><?= $this->endSection() ?>
<?= $this->section('auth_form') ?>
<h1><?= esc(workspace_text('Verify your email')) ?></h1>
<p class="muted">Confirm your work email to receive a sign-in code.</p>
<?php if ($error = session()->getFlashdata('error')): ?><p class="feedback error" role="alert"><?= esc($error) ?></p><?php endif ?>
<?php if ($error = session('error')): ?><p class="feedback error" role="alert"><?= esc($error) ?></p><?php endif ?>
<form class="stack" action="<?= esc(url_to('auth-action-handle'), 'attr') ?>" method="post">
    <?= csrf_field() ?>
    <label><?= esc(workspace_text('Email')) ?><input name="email" type="email" autocomplete="email" value="<?= esc($user->email, 'attr') ?>" required></label>
    <button type="submit"><?= esc(workspace_text('Send code')) ?></button>
</form>
<?= $this->endSection() ?>
