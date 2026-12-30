<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?>Change email<?= $this->endSection() ?>
<?= $this->section('page_description') ?>This changes your work and sign-in email across all organizations linked to your account.<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
    <?= form_open('account/email', ['class' => 'card stack password-settings']) ?>
        <p>Current email <strong><?= esc($currentEmail) ?></strong></p>
        <label>New email<input type="email" name="new_email" maxlength="254" autocomplete="off" required></label>
        <label>Confirm new email<input type="email" name="confirm_email" maxlength="254" autocomplete="off" required></label>
        <label>Current password<input type="password" name="current_password" autocomplete="current-password" required></label>
        <small class="muted">Check the address carefully. Other sessions will require a new sign-in.</small>
        <button type="submit">Change email</button>
    <?= form_close() ?>
<?= $this->endSection() ?>
