<div class="attendance-review-directory">
    <?= view('components/record_collection', ['collection' => $collection + [
        'filters' => view('components/record_search', ['recordSearch' => $search], ['saveData' => false]),
        'afterToolbar' => view('components/record_status_tabs', ['tabs' => $tabs, 'label' => 'Work-from-home request status'], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?= view('components/pager', $pager, ['saveData' => false]) ?>
</div>
<?php if ($primaryRecordAction !== null): ?>
    <section class="card org-editor attendance-decision-editor" id="wfh-new" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Request work from home')) ?></h2>
        <?= form_open($path, ['class' => 'stack'], ['request_key' => $key]) ?>
            <div class="field-pair">
                <label><?= esc(workspace_text('Work date')) ?><input type="text" data-date-picker="date" name="work_date" required></label>
                <label><?= esc(workspace_text('Portion')) ?><select name="portion">
                    <?php foreach ($portions as $code => $label): ?><option value="<?= esc($code, 'attr') ?>"><?= esc($label) ?></option><?php endforeach ?>
                </select></label>
            </div>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="3" minlength="3" maxlength="200" required></textarea></label>
            <p class="muted">Use your assigned shift and approved attendance location on the work date.</p>
            <div class="workspace-actions">
                <button type="submit"><?= esc(workspace_text('Submit request')) ?></button>
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php foreach ($editors as $editor): ?>
    <section class="card org-editor attendance-decision-editor" id="wfh-<?= $editor['id'] ?>" data-record-editor tabindex="-1">
        <h2><?= esc($editor['label']) ?></h2>
        <p class="training-editor-context"><?= esc($editor['context']) ?></p>
        <dl class="configuration-facts">
            <div><dt>Portion</dt><dd><?= esc($editor['portion']) ?></dd></div>
            <div><dt>Status</dt><dd><?= view('components/record_cell', ['recordCell' => $editor['state']], ['saveData' => false]) ?></dd></div>
        </dl>
        <?php foreach ($editor['notes'] as $label => $note): ?>
            <div class="attendance-correction-reason"><h3><?= esc($label) ?></h3><p><?= esc($note) ?></p></div>
        <?php endforeach ?>
        <?php if ($editor['actions'] !== []): ?>
            <?= form_open($path . '/' . $editor['id'], ['class' => 'stack'], $returnFilters) ?>
                <label><?= esc(workspace_text('Decision')) ?><select name="decision" required>
                    <option value="">Choose a decision</option>
                    <?php foreach ($editor['actions'] as $code => $label): ?><option value="<?= esc($code, 'attr') ?>"><?= esc($label) ?></option><?php endforeach ?>
                </select></label>
                <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="2" minlength="3" maxlength="200" required></textarea></label>
                <div class="workspace-actions">
                    <button type="submit"><?= esc(workspace_text('Save decision')) ?></button>
                    <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                </div>
            <?= form_close() ?>
        <?php endif ?>
    </section>
<?php endforeach ?>
