<?= $this->extend('App\Modules\Access\Views\auth_shell') ?>
<?= $this->section('title') ?><?= esc($heading) ?><?= $this->endSection() ?>
<?= $this->section('auth_brand') ?>
    <header class="login-brand" aria-label="New Roots MyHr">
        <?= view('components/brand_art', [], ['saveData' => false]) ?>
    </header>
<?= $this->endSection() ?>
<?= $this->section('auth_form') ?>
    <header class="login-heading">
        <h1><?= esc($heading) ?></h1>
        <?php if ($reset): ?>
            <p class="muted">If the account is eligible, we’ll email an eight-digit code. Enter it here within 10 minutes.</p>
        <?php else: ?>
            <p class="muted">Enter your sign-in email to request a password reset code.</p>
        <?php endif ?>
    </header>
    <?php if ($error): ?><p class="feedback error" role="alert"><?= esc($error) ?></p><?php endif ?>
    <?php if ($reset): ?>
        <?= form_open('reset-password', ['class' => 'stack login-form']) ?>
            <div class="login-field">
                <label for="reset-code">Reset code</label>
                <input id="reset-code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{8}" maxlength="8" required>
            </div>
            <?php foreach (['new_password' => 'New password', 'confirm_password' => 'Confirm new password'] as $name => $label): ?>
                <div class="login-field">
                    <label for="<?= esc($name) ?>"><?= esc($label) ?></label>
                    <div class="login-input">
                        <input id="<?= esc($name) ?>" name="<?= esc($name) ?>" type="password" autocomplete="new-password" minlength="12" maxlength="72" required aria-describedby="reset-help">
                        <button class="quiet login-password-toggle" type="button" data-password-toggle aria-controls="<?= esc($name) ?>" hidden>Show password</button>
                    </div>
                </div>
            <?php endforeach ?>
            <small class="muted" id="reset-help">Use at least 12 characters and at most 72 bytes. Avoid common passwords and personal details.</small>
            <button type="submit" class="login-submit">Reset password</button>
        <?= form_close() ?>
        <div class="login-invitation"><a href="<?= esc(site_url('forgot-password'), 'attr') ?>">Request a new code</a></div>
    <?php else: ?>
        <?= form_open('forgot-password', ['class' => 'stack login-form']) ?>
            <div class="login-field">
                <label for="recovery-email">Sign-in email</label>
                <input id="recovery-email" name="email" type="email" autocomplete="username" maxlength="254" required>
            </div>
            <button type="submit" class="login-submit">Send reset code</button>
        <?= form_close() ?>
    <?php endif ?>
    <div class="login-invitation"><a href="<?= esc(site_url('login'), 'attr') ?>">Back to sign in</a></div>
<?= $this->endSection() ?>
