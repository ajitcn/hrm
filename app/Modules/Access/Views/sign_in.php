<?= $this->extend('App\Modules\Access\Views\auth_shell') ?>
<?= $this->section('title') ?><?= esc(workspace_text('Sign in')) ?><?= $this->endSection() ?>
<?= $this->section('auth_brand') ?>
    <header class="login-brand" aria-label="New Roots MyHr">
        <?= view('components/brand_art', [], ['saveData' => false]) ?>
    </header>
<?= $this->endSection() ?>
<?= $this->section('auth_form') ?>
    <header class="login-heading">
        <h1><?= esc(workspace_text('Sign in')) ?></h1>
        <p class="muted"><?= esc(workspace_text('Use your New Roots work account.')) ?></p>
    </header>
    <?php if (session()->getFlashdata('invite_accepted')): ?><p class="feedback" role="status"><?= esc(workspace_text('Invitation accepted. Sign in with your work email and new password.')) ?></p><?php endif ?>
    <?php if (session()->getFlashdata('password_reset')): ?><p class="feedback" role="status">Password reset. Sign in with your new password.</p><?php endif ?>
    <?php if (session()->getFlashdata('monthly_login_expired')): ?>
        <p class="feedback" role="status">Please sign in again for the new month.</p>
    <?php elseif (session()->getFlashdata('credentials_expired')): ?>
        <p class="feedback" role="status">Your session has expired. Please sign in again.</p>
    <?php elseif (session()->getFlashdata('error') || session()->getFlashdata('errors')): ?>
        <p class="feedback error" role="alert"><?= esc(workspace_text('Check your email and password and try again.')) ?></p>
    <?php endif ?>
    <?= form_open('login', ['class' => 'stack login-form', 'data-sign-in-landing' => site_url('/')]) ?>
        <div class="login-field">
            <label for="work-email"><?= esc(workspace_text('Email')) ?></label>
            <input id="work-email" name="email" type="email" autocomplete="username" maxlength="254" required>
        </div>
        <div class="login-field">
            <div class="login-password-heading">
                <label for="work-password"><?= esc(workspace_text('Password')) ?></label>
                <a href="<?= esc(site_url('forgot-password'), 'attr') ?>">Forgot password?</a>
            </div>
            <div class="login-input">
                <input id="work-password" name="password" type="password" autocomplete="current-password" required>
                <button type="button" class="quiet login-password-toggle" data-password-toggle aria-controls="work-password" hidden>Show password</button>
            </div>
        </div>
        <label class="login-remember">
            <input type="checkbox" name="remember_month" value="1" aria-describedby="monthly-sign-in">
            <span>Remember me on this device
                <small class="muted" id="monthly-sign-in">Sign in again on the 1st of every month (India time).</small>
            </span>
        </label>
        <button type="submit" class="login-submit">
            <?= esc(workspace_text('Sign in')) ?>
        </button>
    <?= form_close() ?>
    <?= view('components/pwa_actions', [], ['saveData' => false]) ?>
    <div class="login-invitation">
        <a href="<?= esc(site_url('invitation'), 'attr') ?>">
            Accept an invitation
        </a>
    </div>
<?= $this->endSection() ?>
