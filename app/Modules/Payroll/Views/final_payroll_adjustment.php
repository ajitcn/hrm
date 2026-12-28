<section class="card record-panel">
    <?php ob_start(); ?>
        <a class="button quiet" href="<?= esc($form['back'], 'attr') ?>">Locked run</a>
        <?php if ($form['canCalculateArrears']): ?>
            <?= view('components/record_action', ['recordAction' => ['label' => 'Calculate salary arrears', 'href' => '#calculate-arrears',
                'editor' => true, 'quiet' => true, 'icon' => 'edit']], ['saveData' => false]) ?>
        <?php elseif ($form['arrearsInput'] !== null): ?>
            <a class="button quiet" href="<?= esc($form['arrearsInput'], 'attr') ?>">View calculated arrears</a>
        <?php endif ?>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => $form['employee'], 'meta' => $form['source'], 'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
</section>
<?php if ($form['canCalculateArrears']): ?>
    <section class="card org-editor" id="calculate-arrears" data-record-editor tabindex="-1">
        <h2>Calculate salary arrears</h2>
        <p class="muted">Enter the approved corrected monthly amounts for the locked source period. The calculation uses its payable days and rounding.</p>
        <?= form_open($form['path'], ['class' => 'stack'], ['request_key' => $form['arrearsKey'], 'mode' => 'arrears_calculation']) ?>
            <label>Next open payroll month<input type="text" data-date-picker="month" name="month" data-min="<?= esc($form['minMonth'], 'attr') ?>" required></label>
            <?php foreach ($form['arrearsFields'] as $field): ?>
                <label><?= esc($field['label']) ?> · INR
                    <input name="<?= esc($field['code'], 'attr') ?>" type="number" min="0" max="99999999.99" step="0.01"
                        value="<?= esc($field['amount'], 'attr') ?>" required>
                </label>
            <?php endforeach ?>
            <label>Salary approval reference<input name="approved_reference" maxlength="80" minlength="3" required></label>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="input_reason" maxlength="250" minlength="3" rows="2" required></textarea></label>
            <div><button type="submit">Calculate and draft arrears</button></div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<section class="card org-editor" id="payroll-adjustment" data-record-editor tabindex="-1">
    <h2>Add adjustment</h2>
    <?= form_open($form['path'], ['class' => 'stack', 'autocomplete' => 'off'], ['request_key' => $form['key']]) ?>
        <div class="field-pair">
            <label><?= esc(workspace_text('Payroll month')) ?><input type="text" data-date-picker="month" name="month" data-min="<?= esc($form['minMonth'], 'attr') ?>" required></label>
            <label>Adjustment type
                <select name="category" required>
                    <option value=""><?= esc(workspace_text('Select type')) ?></option>
                    <option value="arrears">Arrears</option>
                    <option value="deduction">Authorized deduction</option>
                </select>
            </label>
        </div>
        <label>Amount (<?= esc($org['currency']) ?>)<input name="amount" maxlength="11" inputmode="decimal" required></label>
        <label><?= esc(workspace_text('Source reference')) ?><input name="reference" maxlength="60" required></label>
        <label><?= esc(workspace_text('Reason')) ?><textarea name="input_reason" maxlength="250" rows="3" required></textarea></label>
        <div class="workspace-actions">
            <button type="button" class="quiet" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
            <button type="submit">Save adjustment draft</button>
        </div>
    <?= form_close() ?>
</section>
