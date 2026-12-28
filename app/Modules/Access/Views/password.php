<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?>Change password<?= $this->endSection() ?>
<?= $this->section('page_description') ?>Other sessions will require a new sign-in after this change.<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
    <?= form_open('account/password', ['class' => 'card stack password-settings']) ?>
        <?php foreach (['current_password' => 'Current password', 'new_password' => 'New password', 'confirm_password' => 'Confirm new password'] as $name => $label): ?>
            <div class="login-field">
                <label for="<?= $name ?>"><?= esc($label) ?></label>
                <div class="login-input">
                    <input id="<?= $name ?>" name="<?= $name ?>" type="password" required
                        <?php if ($name === 'current_password'): ?>autocomplete="current-password"
                        <?php else: ?>autocomplete="new-password" minlength="12" maxlength="72" aria-describedby="password-help"<?php endif ?>>
                    <button class="quiet login-password-toggle" type="button" data-password-toggle aria-controls="<?= $name ?>" hidden>Show password</button>
                </div>
                <?php if ($name === 'new_password'): ?>
                    <small id="password-help" class="muted">Use at least 12 characters, up to 72 bytes. Avoid common passwords and personal details.</small>
                <?php endif ?>
            </div>
        <?php endforeach ?>
        <button type="submit">Change password</button>
    <?= form_close() ?>
<?= $this->endSection() ?>
