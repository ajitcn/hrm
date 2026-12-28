<?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $collection + [
    'afterToolbar' => '<p class="muted">Use a layout approved for your bank when generating a file from a locked run.</p>',
]], ['saveData' => false]) ?>
<?php if ($form !== null): ?>
    <section class="card org-editor" id="create-bank-layout" data-record-editor tabindex="-1">
        <h2>Propose bank layout</h2>
        <?= form_open($path, ['class' => 'stack'], $form) ?>
            <label><?= esc(workspace_text('Layout name')) ?><input name="name" maxlength="200" required></label>
            <label><?= esc(workspace_text('Bank specification reference')) ?><input name="reference" maxlength="200" required></label>
            <label>Layout specification (JSON)<textarea name="layout" rows="10" maxlength="12000" spellcheck="false" required></textarea></label>
            <p class="muted">Use the column order, encoding and filename from the bank’s approved specification.</p>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                <button type="submit"><?= esc(workspace_text('Submit for review')) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
