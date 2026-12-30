<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?>Email & SMTP<?= $this->endSection() ?>
<?= $this->section('page_description') ?>One outgoing sender for all organizations. Sign-in verification uses the separate authentication sender.<?= $this->endSection() ?>
<?= $this->section('page_actions') ?>
    <a class="button quiet" href="<?= esc(site_url('admin/delivery'), 'attr') ?>">Delivery settings</a>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<section class="card record-panel">
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Outgoing email', 'meta' => $smtp['revision'] ? 'Settings saved' : 'Not configured',
        'controls' => $warning ? '' : view('components/record_action', ['recordAction' => [
            'label' => $smtp['revision'] ? 'Edit SMTP' : 'Set up SMTP', 'icon' => 'edit', 'href' => '#smtp-settings', 'editor' => true,
        ]], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?php if ($warning): ?>
        <p class="feedback error" role="alert"><?= esc($warning) ?></p>
    <?php elseif ($smtp['revision']): ?>
        <dl class="configuration-facts">
            <div><dt>Sender</dt><dd><?= esc($smtp['sender_name']) ?> · <?= esc($smtp['sender']) ?></dd></div>
            <div><dt>Server</dt><dd><?= esc($smtp['host']) ?> · <?= (int) $smtp['port'] ?></dd></div>
            <div><dt>Invitations</dt><dd><?= ! empty($smtp['invitations']) ? 'Automatic email' : 'Manual sharing' ?></dd></div>
            <div><dt>Announcements</dt><dd><?= ! empty($smtp['announcements']) ? 'Use this SMTP sender' : 'Use existing server configuration' ?></dd></div>
        </dl>
        <?= form_open('admin/delivery/smtp/test', ['class' => 'workspace-actions']) ?>
            <button type="submit" class="quiet">Send test email</button>
            <span class="muted">To your account · <?= esc($testAddress) ?></span>
        <?= form_close() ?>
    <?php else: ?>
        <p>Save your provider settings and send a test to yourself before enabling automatic invitations.</p>
    <?php endif ?>
    <p class="muted">For important messages, publish an announcement. Email notifications follow tenant settings and employee preferences.</p>
</section>
<?php if (! $warning): ?>
<section id="smtp-settings" class="card org-editor" data-record-editor tabindex="-1">
    <h2>SMTP settings</h2>
    <?= form_open('admin/delivery/smtp', ['class' => 'stack', 'autocomplete' => 'off'], ['revision' => (string) $smtp['revision']]) ?>
        <label>Email provider<select data-smtp-provider aria-describedby="smtp-provider-help">
            <option value="">Choose provider</option>
            <?php foreach ($providers as $key => $preset): ?>
                <option value="<?= esc($key, 'attr') ?>" data-host="<?= esc($preset['host'], 'attr') ?>"
                    data-port="<?= (int) $preset['port'] ?>" data-hint="<?= esc($preset['hint'], 'attr') ?>"<?= $provider === $key ? ' selected' : '' ?>><?= esc($preset['label']) ?></option>
            <?php endforeach ?>
        </select></label>
        <small class="muted" id="smtp-provider-help" aria-live="polite"><?= esc($providers[$provider]['hint'] ?? 'Choose a provider to fill the server, port and encryption.') ?></small>
        <div class="field-pair">
            <label>SMTP server
                <input type="text" name="host" list="smtp-servers" required maxlength="253" autocomplete="off"
                    autocapitalize="none" spellcheck="false" placeholder="Type or select a server"
                    value="<?= esc($smtp['host'] ?? '', 'attr') ?>" aria-describedby="smtp-server-help">
                <small id="smtp-server-help" class="muted">Only approved servers can be saved.</small>
            </label>
            <datalist id="smtp-servers">
                <?php foreach ($hosts as $host => $owner): ?>
                    <option value="<?= esc($host, 'attr') ?>" data-provider="<?= esc($owner, 'attr') ?>"></option>
                <?php endforeach ?>
            </datalist>
            <label>Port and encryption<select name="port" required>
                <option value="587"<?= (int) $smtp['port'] === 587 ? ' selected' : '' ?>>587 · STARTTLS</option>
                <option value="465"<?= (int) $smtp['port'] === 465 ? ' selected' : '' ?>>465 · Implicit TLS</option>
            </select></label>
            <label>SMTP username<input name="username" maxlength="254" required value="<?= esc($smtp['username'] ?? '', 'attr') ?>"></label>
            <label>SMTP password or app password<input type="password" name="smtp_password" autocomplete="new-password" maxlength="1024"<?= $smtp['revision'] ? ' placeholder="Leave blank to keep saved password"' : ' required' ?>></label>
            <label>Sender name<input name="sender_name" maxlength="100" required value="<?= esc($smtp['sender_name'], 'attr') ?>"></label>
            <label>Verified sender email<input name="sender" type="email" maxlength="254" required value="<?= esc($smtp['sender'] ?? '', 'attr') ?>"></label>
        </div>
        <fieldset class="stack">
            <legend>Use this sender for</legend>
            <label class="check"><input name="invitations" type="checkbox" value="1"<?= ! empty($smtp['invitations']) ? ' checked' : '' ?>> Email new employee, user and administrator invitations</label>
            <label class="check"><input name="announcements" type="checkbox" value="1"<?= ! empty($smtp['announcements']) ? ' checked' : '' ?>> Send announcement notifications through this server</label>
        </fieldset>
        <button type="submit">Save SMTP settings</button>
    <?= form_close() ?>
</section>
<?php endif ?>
<?= $this->endSection() ?>
