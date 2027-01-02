<?php if (! empty($reviewHistory) || ! empty($choices) || ! empty($approvalSettingsUrl)): ?>
    <div class="workspace-actions inbox-shortcuts">
        <?php if (! empty($choices)): ?>
            <a class="button" href="#inbox-decisions" data-editor-trigger>Quick review</a>
        <?php endif ?>
        <?php if (! empty($approvalSettingsUrl)): ?>
            <a class="button quiet" href="<?= esc($approvalSettingsUrl, 'attr') ?>">Approval settings</a>
        <?php endif ?>
        <?php foreach ($reviewHistory ?? [] as $label => $url): ?>
            <a class="button quiet" href="<?= esc($url, 'attr') ?>"><?= esc($label) ?></a>
        <?php endforeach ?>
    </div>
<?php endif ?>
<?= view('components/record_queue_links', ['links' => $queueLinks ?? [], 'label' => 'Pending requests by type'], ['saveData' => false]) ?>
<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('App\Modules\Approvals\Views\request_filters', ['search' => $search], ['saveData' => false]),
]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>
<?php if (! empty($correctionEditors)): ?>
    <?= view('App\Modules\Attendance\Views\correction_editors', $correctionEditors, ['saveData' => false]) ?>
<?php endif ?>

<?php if (! empty($choices)): ?>
    <section class="card org-editor" id="inbox-decisions" data-record-editor tabindex="-1">
        <h2>Quick review</h2>
        <p>Approve one or more requests, or reject one. Open the full request in the inbox for supporting details.</p>
        <?= form_open($path, ['class' => 'stack'], $fields) ?>
            <fieldset class="stack assignment-options">
                <legend>Eligible requests on this page</legend>
                <?php foreach ($choices as $key => $choice): ?>
                    <label class="check">
                        <input type="checkbox" name="selected[]" value="<?= esc($key, 'attr') ?>">
                        <span><strong><?= esc($choice['label']) ?></strong><br><?= esc($choice['summary']) ?></span>
                    </label>
                <?php endforeach ?>
            </fieldset>
            <label>Decision reason<input name="reason" minlength="3" maxlength="200" required></label>
            <div class="workspace-actions">
                <button type="submit" name="decision" value="approve">Approve selected</button>
                <button type="submit" name="decision" value="reject" data-action-tone="danger">Reject one</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
