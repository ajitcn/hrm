<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('components/record_search', ['recordSearch' => $search], ['saveData' => false]),
    'afterToolbar' => view('App\Modules\Helpdesk\Views\status_tabs', ['tabs' => $statusTabs], ['saveData' => false]),
]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>
<?php if ($primaryRecordAction !== null): ?>
    <section class="card org-editor" id="support-new" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Ask HR')) ?></h2>
        <p class="muted">Use <a href="<?= esc(site_url('my-cases'), 'attr') ?>"><?= esc(workspace_text('My confidential cases')) ?></a> for grievances or sensitive concerns.</p>
        <?= form_open($path, ['class' => 'stack'], ['request_key' => $key]) ?>
            <label><?= esc(workspace_text('Category')) ?><select name="category">
                <?php foreach ($categories as $code => $label): ?><option value="<?= esc($code, 'attr') ?>"><?= esc($label) ?></option><?php endforeach ?>
            </select></label>
            <label><?= esc(workspace_text('Subject')) ?><input name="subject" minlength="3" maxlength="120" required></label>
            <label><?= esc(workspace_text('Message')) ?><textarea name="message" rows="4" minlength="3" maxlength="2000" required></textarea></label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit"><?= esc(workspace_text('Send to HR')) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
