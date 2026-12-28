<section class="card org-editor" id="notification-delivery" data-record-editor tabindex="-1">
    <h2><?= esc(lang('Workspace.deliveryPreferences')) ?></h2>
    <p><?= esc(lang('Workspace.deliveryHelp')) ?></p>
    <?= form_open('my-notifications/delivery', ['class' => 'stack']) ?>
        <fieldset class="org-permissions">
            <legend><?= esc(lang('Workspace.deliveryChannels')) ?></legend>
            <label><input type="checkbox" name="email" value="1"<?= $email ? ' checked' : '' ?>><?= esc(lang('Workspace.email')) ?></label>
            <label><input type="checkbox" name="sms" value="1"<?= $sms ? ' checked' : '' ?>>SMS</label>
            <label><input type="checkbox" name="whatsapp" value="1"<?= $whatsapp ? ' checked' : '' ?>>WhatsApp</label>
        </fieldset>
        <label><?= esc(lang('Workspace.mobileNumber')) ?>
            <input type="tel" name="phone" pattern="\+[1-9][0-9]{7,14}" inputmode="tel" autocomplete="tel" maxlength="16" placeholder="+91…">
        </label>
        <?php if ($phoneOnFile): ?><p class="muted"><?= esc(lang('Workspace.keepMobile')) ?></p><?php endif ?>
        <div><button type="submit"><?= esc(lang('Workspace.savePreferences')) ?></button></div>
    <?= form_close() ?>
</section>
