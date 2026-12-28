<?php
$queue = $record['editorType'] === 'queue';
$context = $record['course_name'];
if ($queue) {
    $context = $record['employee_name'] . ' · ' . $context;
}
$fields = ['revision' => (string) $record['revision']] + ($record['returnFields'] ?? []);
?>
<section class="card org-editor" id="training-manage-<?= (int) $record['id'] ?>" data-record-editor tabindex="-1">
    <h2><?= $queue ? 'Update training progress' : 'Manage assignment' ?></h2>
    <p class="training-editor-context"><?= esc($context) ?></p>
    <?= form_open($record['savePath'], ['class' => 'stack'], ['action' => 'update'] + $fields) ?>
        <div class="field-pair">
            <label><?= esc(workspace_text('Due date')) ?><input name="due_on" type="text" data-date-picker="date" value="<?= esc($record['due_on'], 'attr') ?>" required></label>
            <label><?= esc(workspace_text('Status')) ?>
                <select name="status" required>
                    <option value="assigned"<?= $record['status'] === 'assigned' ? ' selected' : '' ?>>Assigned</option>
                    <option value="in_progress"<?= $record['status'] === 'in_progress' ? ' selected' : '' ?>>In progress</option>
                </select>
            </label>
        </div>
        <label><?= esc(workspace_text('Reason for change')) ?><input name="reason" maxlength="200" required></label>
        <div class="workspace-actions">
            <?php if ($queue): ?><button type="button" class="quiet" data-record-editor-close>Cancel</button><?php endif ?>
            <button type="submit"><?= esc(workspace_text($queue ? 'Save progress' : 'Save assignment')) ?></button>
        </div>
    <?= form_close() ?>
    <?php if (! $queue): ?>
        <?= form_open($record['savePath'], ['class' => 'stack'], ['action' => 'cancel'] + $fields) ?>
            <fieldset class="stack">
                <legend><?= esc(workspace_text('Cancel assignment')) ?></legend>
                <label><?= esc(workspace_text('Cancellation reason')) ?><input name="reason" maxlength="200" required></label>
                <button type="submit" class="quiet"><?= esc(workspace_text('Cancel assignment')) ?></button>
            </fieldset>
        <?= form_close() ?>
    <?php endif ?>
</section>

<section class="card org-editor" id="training-complete-<?= (int) $record['id'] ?>" data-record-editor tabindex="-1">
    <h2>Record training completion</h2>
    <p class="training-editor-context"><?= esc($context) ?></p>
    <?= form_open_multipart($record['savePath'], ['class' => 'stack'], ['action' => 'complete'] + $fields) ?>
        <div class="field-pair">
            <label>Completed on
                <input type="text" data-date-picker="date" name="completed_on" data-min="<?= esc($record['assigned_on'], 'attr') ?>" data-max="<?= esc($record['today'], 'attr') ?>"
                    value="<?= esc($record['today'], 'attr') ?>" required>
            </label>
            <label>Certificate expiry date<input type="text" data-date-picker="date" name="certificate_expires_on"></label>
        </div>
        <?php if ((int) $record['validity_months'] > 0): ?>
            <p class="muted">Leave expiry blank to use the course validity of <?= (int) $record['validity_months'] ?> month(s) from completion.</p>
        <?php endif ?>
        <label>Evidence PDF
            <input name="evidence" type="file" accept=".pdf,application/pdf" <?= (int) $record['validity_months'] > 0 ? 'required' : '' ?>>
        </label>
        <label>Completion evidence note<textarea name="evidence_note" rows="2" maxlength="240"></textarea></label>
        <p class="muted">Provide a note or a PDF up to 2 MB. An expiring certificate requires the PDF.</p>
        <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="200" required></label>
        <div class="workspace-actions">
            <?php if ($queue): ?><button type="button" class="quiet" data-record-editor-close>Cancel</button><?php endif ?>
            <button type="submit">Save completion</button>
        </div>
    <?= form_close() ?>
</section>
