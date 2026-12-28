<?php ob_start(); ?>
    <?= view('App\Modules\Organizations\Views\settings_scope', ['fields' => $postingScope, 'readOnly' => false], ['saveData' => false]) ?>
<?= view('components/record_collection', ['collection' => $collection + ['afterToolbar' => ob_get_clean()]], ['saveData' => false]) ?>

<?php foreach ($postings as $key => $posting): ?>
    <section class="card org-editor" id="leave-credit-<?= esc($key, 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($posting['label']) ?></h2>
        <?= form_open($path, ['class' => 'stack'], ['action' => $key]) ?>
            <div class="field-pair">
                <label><?= esc(workspace_text('Employee')) ?>
                    <select name="employee" required>
                        <option value=""><?= esc(workspace_text('Choose an employee')) ?></option>
                        <?php foreach ($employees as $id => $name): ?>
                            <option value="<?= (int) $id ?>"><?= esc($name) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <label><?= esc(workspace_text('Leave type')) ?>
                    <select name="type_id" required>
                        <option value=""><?= esc(workspace_text('Choose a type')) ?></option>
                        <?php foreach ($types as $id => $name): ?>
                            <option value="<?= (int) $id ?>"><?= esc($name) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
            </div>
            <label><?= esc($posting['field']) ?>
                <input name="period" type="<?= $key === 'carry' ? 'number' : 'text' ?>"
                    <?= $key !== 'carry' ? 'data-date-picker="' . esc($posting['type'], 'attr') . '"' : '' ?>
                    <?= $key === 'carry' ? 'min="2000" max="9998"' : '' ?>
                    aria-describedby="leave-credit-<?= esc($key, 'attr') ?>-hint" required>
            </label>
            <p class="muted" id="leave-credit-<?= esc($key, 'attr') ?>-hint"><?= esc($posting['hint']) ?></p>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="2" maxlength="500" required></textarea></label>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                <button type="submit"><?= esc($posting['label']) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>
