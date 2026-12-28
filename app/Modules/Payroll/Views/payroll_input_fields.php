<div class="field-pair">
    <label><?= esc(workspace_text('Payroll month')) ?>
        <input type="text" data-date-picker="month" name="month" value="<?= esc($fields['month'], 'attr') ?>"<?= isset($fields['minimumMonth']) ? ' data-min="' . esc($fields['minimumMonth'], 'attr') . '"' : '' ?>
            <?= ! empty($fields['fixedTerms']) ? 'readonly' : 'required' ?>>
    </label>
    <?php if ($fields['lockedCategory'] !== null): ?>
        <input type="hidden" name="category" value="<?= esc($fields['category'], 'attr') ?>">
        <label><?= esc(workspace_text('Input type')) ?><input value="<?= esc($fields['lockedCategory'], 'attr') ?>" readonly></label>
    <?php else: ?>
        <label><?= esc(workspace_text('Input type')) ?>
            <select name="category" required>
                <option value=""><?= esc(workspace_text('Select type')) ?></option>
                <?php foreach ($fields['categories'] as $key => $label): ?>
                    <option value="<?= esc($key, 'attr') ?>"<?= $fields['category'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select>
        </label>
    <?php endif ?>
</div>
<label>Amount (<?= esc($fields['currency']) ?>)
    <input name="amount" inputmode="decimal" maxlength="11" value="<?= esc($fields['amount'], 'attr') ?>"
        <?= ! empty($fields['fixedTerms']) ? 'readonly' : 'required' ?>>
</label>
<label><?= esc(workspace_text('Reason')) ?><textarea name="input_reason" rows="3" maxlength="250" required><?= esc($fields['inputReason']) ?></textarea></label>
