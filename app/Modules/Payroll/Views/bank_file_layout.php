<section class="card record-panel">
    <a class="button quiet" href="<?= esc(site_url($back), 'attr') ?>"><?= esc(workspace_text('Bank layouts')) ?></a>
    <p><?= esc(ucfirst($row['state'])) ?> · <?= esc($row['reference']) ?></p>
    <pre><?= esc($specification) ?></pre>
    <?php if ($row['decision_reason'] !== null): ?><p><?= esc($row['decision_reason']) ?></p><?php endif ?>
</section>
<?php if ($canDecide): ?>
    <section class="card org-editor" id="review-bank-layout" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Review bank layout')) ?></h2>
        <?= form_open($path, ['class' => 'stack']) ?>
            <label><?= esc(workspace_text('Decision')) ?><select name="decision"><option value="approved"><?= esc(workspace_text('Approve for generation')) ?></option><option value="returned">Return</option></select></label>
            <label><?= esc(workspace_text('Review reason')) ?><textarea name="reason" rows="3" maxlength="200" required></textarea></label>
            <button type="submit"><?= esc(workspace_text('Save decision')) ?></button>
        <?= form_close() ?>
    </section>
<?php endif ?>
