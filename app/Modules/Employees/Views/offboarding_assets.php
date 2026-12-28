<?php ob_start(); ?>
    <?php if ($assets['canAssign']): ?>
        <?= view('components/record_action', ['recordAction' => [
            'label' => 'Assign asset', 'href' => '#assign-asset', 'editor' => true, 'icon' => 'plus',
        ]], ['saveData' => false]) ?>
    <?php endif ?>
    <?= view('components/record_search', ['recordSearch' => $assets['searchForm']], ['saveData' => false]) ?>
<?= view('components/record_collection', ['collection' => $assets['collection'] + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>

<?php if ($assets['canAssign']): ?>
    <section class="card org-editor" id="assign-asset" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Assign asset')) ?></h2>
        <?= form_open($assets['assignmentPath'], ['class' => 'stack'], ['request_key' => $assets['assignmentKey']]) ?>
            <div class="field-pair">
                <label><?= esc(workspace_text('Asset name')) ?><input name="asset_name" maxlength="100" placeholder="e.g. Clinic laptop" required></label>
                <label><?= esc(workspace_text('Asset tag')) ?><input name="asset_tag" maxlength="40" placeholder="e.g. IT-024" required></label>
            </div>
            <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="200" required></label>
            <button type="submit"><?= esc(workspace_text('Save assignment')) ?></button>
        <?= form_close() ?>
    </section>
<?php endif ?>

<?php foreach ($assets['returnEditors'] as $return): ?>
    <section class="card org-editor" id="<?= esc($return['editor'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Record asset return')) ?></h2>
        <p class="offboarding-form-note"><?= esc($return['asset']) ?></p>
        <?= form_open($return['path'], ['class' => 'stack']) ?>
            <label>Return note<input name="reason" maxlength="200" placeholder="e.g. Received in good condition" required></label>
            <button type="submit"><?= esc(workspace_text('Confirm return')) ?></button>
        <?= form_close() ?>
    </section>
<?php endforeach ?>
