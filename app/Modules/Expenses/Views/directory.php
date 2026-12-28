<?php if ($invalidRange): ?>
    <p class="feedback error" role="alert">The end date must be on or after the start date.</p>
<?php endif ?>
<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('components/record_search', ['recordSearch' => $search], ['saveData' => false]),
    'afterToolbar' => view('components/record_status_tabs', ['tabs' => $statusTabs, 'label' => 'Expense claim status'], ['saveData' => false]),
]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>

<?php if ($primaryRecordAction !== null): ?>
    <section class="card org-editor" id="expense-new" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('New expense claim')) ?></h2>
        <?= form_open($path, ['class' => 'stack'], ['request_key' => $requestKey]) ?>
            <label>Claim title<input name="title" minlength="3" maxlength="120" required></label>
            <?php if ($duties !== []): ?>
                <label>Related field duty<select name="duty_id">
                    <option value="">No related duty</option>
                    <?php foreach ($duties as $duty): ?>
                        <option value="<?= (int) $duty['id'] ?>"><?= esc($duty['title'] . ' · ' . display_date($duty['ends_on'])) ?></option>
                    <?php endforeach ?>
                </select></label>
            <?php endif ?>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit">Create draft</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
