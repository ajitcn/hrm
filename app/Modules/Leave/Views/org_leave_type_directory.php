<?php ob_start(); ?>
    <a class="button quiet" href="<?= esc(site_url($base . '/leave'), 'attr') ?>">Leave approvals</a>
    <?= view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]) ?>
<?= view('components/record_collection', ['collection' => $typeCollection + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>

<?php foreach ($typeEditors as $editor): ?>
    <section class="card org-editor" id="<?= esc($editor['editorId'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($editor['label']) ?></h2>
        <?= form_open($path, ['class' => 'stack'], [
            'action' => $editor['action'], 'type_id' => $editor['id'], 'return_view' => 'types',
            'return_q' => $filters['q'], 'return_status' => $filters['status'],
        ]) ?>
            <?php if ($editor['action'] === 'opening'): ?>
                <label><?= esc($editor['name']) ?> · Opening days
                    <input name="opening_defaults[<?= esc($editor['id'], 'attr') ?>]" type="number" min="0" max="999.5"
                        step="0.5" value="<?= esc($editor['days'], 'attr') ?>">
                </label>
                <p class="muted">Use whole or half days. Leave blank for no default. Changes apply to new onboarding records.</p>
                <div class="workspace-actions">
                    <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                    <button type="submit">Save opening balance</button>
                </div>
            <?php else: ?>
                <p><?= esc($editor['name']) ?></p>
                <div class="workspace-actions">
                    <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                    <button type="submit"><?= esc($editor['label']) ?></button>
                </div>
            <?php endif ?>
        <?= form_close() ?>
    </section>
<?php endforeach ?>

<section class="card org-editor" id="leave-type-form" data-record-editor tabindex="-1">
    <h2><?= esc(workspace_text('Add leave type')) ?></h2>
    <?= form_open($path, ['class' => 'stack'], ['action' => 'create', 'return_view' => 'types']) ?>
        <label><?= esc(workspace_text('Name')) ?><input name="name" maxlength="80" required></label>
        <fieldset class="stack">
            <legend>Balance tracking</legend>
            <label><input name="tracked" type="checkbox" value="1" checked> Require available balance</label>
            <p class="muted field-help">With balance tracking on, a request needs enough available days.</p>
            <label>Default opening days
                <input name="opening_days" type="number" min="0" max="999.5" step="0.5">
                <small class="muted">Optional when balance tracking is on. Used for new employees.</small>
            </label>
        </fieldset>
        <div class="workspace-actions">
            <button type="button" class="quiet" data-record-editor-close>Cancel</button>
            <button type="submit"><?= esc(workspace_text('Add leave type')) ?></button>
        </div>
    <?= form_close() ?>
</section>
