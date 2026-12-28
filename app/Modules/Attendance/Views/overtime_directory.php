<div class="attendance-review-directory">
    <?= view('components/record_collection', ['collection' => $collection + [
        'filters' => view('components/record_search', ['recordSearch' => $search], ['saveData' => false]),
        'afterToolbar' => view('components/record_status_tabs', ['tabs' => $tabs, 'label' => 'Overtime request status'], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?= view('components/pager', $pager, ['saveData' => false]) ?>
</div>
<?php if ($primaryRecordAction !== null): ?>
    <section class="card org-editor" id="request-overtime" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Request overtime')) ?></h2>
        <?= form_open($path, ['class' => 'stack'], ['request_key' => $requestKey]) ?>
            <div class="field-pair">
                <label><?= esc(workspace_text('Work date')) ?><input type="text" data-date-picker="date" name="work_date" required></label>
                <label><?= esc(workspace_text('Overtime minutes')) ?><input type="number" name="minutes" min="1" max="1440" required></label>
            </div>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="3" minlength="3" maxlength="200" required></textarea></label>
            <div><button type="submit"><?= esc(workspace_text('Submit for review')) ?></button></div>
        <?= form_close() ?>
    </section>
<?php endif ?>
