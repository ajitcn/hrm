<section class="card org-editor" id="<?= esc($editor['confirmId'], 'attr') ?>" data-record-editor tabindex="-1">
    <h2><?= esc(workspace_text('Confirm probation')) ?></h2>
    <p class="muted"><?= esc($editor['employeeName']) ?></p>
    <?= form_open($editor['url'], ['class' => 'stack'], ['action' => 'confirm'] + $editor['fields']) ?>
        <label>Reason for confirmation<textarea name="reason" rows="2" maxlength="200" required></textarea></label>
        <button type="submit"><?= esc(workspace_text('Confirm probation')) ?></button>
    <?= form_close() ?>
</section>
<section class="card org-editor" id="<?= esc($editor['extendId'], 'attr') ?>" data-record-editor tabindex="-1">
    <h2><?= esc(workspace_text('Extend probation')) ?></h2>
    <p class="muted"><?= esc($editor['employeeName']) ?></p>
    <?= form_open($editor['url'], ['class' => 'stack'], ['action' => 'extend'] + $editor['fields']) ?>
        <label>New review date<input type="text" data-date-picker="date" name="next_review_date" data-min="<?= esc($editor['firstExtensionDate'], 'attr') ?>" required></label>
        <label>Reason for extension<textarea name="reason" rows="2" maxlength="200" required></textarea></label>
        <button type="submit"><?= esc(workspace_text('Save extension')) ?></button>
    <?= form_close() ?>
</section>
