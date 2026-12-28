<section class="card record-panel attendance-request-detail">
    <?php ob_start(); ?>
        <?= view('components/record_action', ['recordAction' => ['label' => 'Back to overtime', 'href' => $backUrl, 'quiet' => true]], ['saveData' => false]) ?>
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Overtime details', 'icon' => 'clock', 'meta' => $contextLabel, 'controls' => ob_get_clean()]], ['saveData' => false]) ?>
    <dl class="configuration-facts">
        <div><dt>Status</dt><dd><?= view('components/record_cell', ['recordCell' => $status], ['saveData' => false]) ?></dd></div>
        <?php foreach ($facts as $label => $value): ?>
            <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
        <?php endforeach ?>
    </dl>
    <?php foreach ($notes as $label => $note): ?>
        <div class="attendance-correction-reason"><h3><?= esc($label) ?></h3><p><?= esc($note) ?></p></div>
    <?php endforeach ?>
    <?php if ($reviewNote !== null && $reviewNote !== ''): ?>
        <?= view('components/record_action', ['recordAction' => [
            'label' => 'View HR note', 'href' => '#overtime-review-note', 'editor' => true, 'quiet' => true,
        ]], ['saveData' => false]) ?>
        <?= view('components/request_review_dialog', ['reviewDialog' => [
            'id' => 'overtime-review-note',
            'context' => $contextLabel,
            'notes' => ['Overtime review' => $reviewNote],
        ]], ['saveData' => false]) ?>
    <?php endif ?>
</section>
<?php if ($primaryRecordAction !== null): ?>
    <section class="card org-editor attendance-decision-editor" id="overtime-action" data-record-editor tabindex="-1">
        <h2><?= esc($primaryRecordAction['label']) ?></h2>
        <p class="training-editor-context"><?= esc($contextLabel) ?></p>
        <?php if ($canPay): ?>
            <?= form_open($path, ['class' => 'stack'], $returnFilters + ['revision' => $revision, 'action' => 'payroll']) ?>
                <label><?= esc(workspace_text('Payroll month')) ?><input type="text" data-date-picker="month" name="month" required></label>
                <label><?= esc(workspace_text('Approved hourly rate')) ?><input type="number" name="rate" min="0.01" max="999999.99" step=".01" required></label>
                <label>Rate approval reference or reason<textarea name="reason" rows="2" minlength="3" maxlength="200" required></textarea></label>
                <div class="workspace-actions">
                    <button type="submit">Draft payroll earning</button>
                    <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                </div>
            <?= form_close() ?>
        <?php else: ?>
            <?= form_open($path, ['class' => 'stack'], $returnFilters + ['revision' => $revision]) ?>
                <label><?= esc(workspace_text('Decision')) ?><select name="action" required>
                    <option value="">Choose a decision</option>
                    <?php foreach ($decisions as $key => $value): ?><option value="<?= esc($key, 'attr') ?>"><?= esc($value) ?></option><?php endforeach ?>
                </select></label>
                <label><?= esc(workspace_text('Review reason')) ?><textarea name="reason" rows="2" minlength="3" maxlength="200" required></textarea></label>
                <div class="workspace-actions">
                    <button type="submit"><?= esc(workspace_text('Save decision')) ?></button>
                    <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                </div>
            <?= form_close() ?>
        <?php endif ?>
    </section>
<?php endif ?>
