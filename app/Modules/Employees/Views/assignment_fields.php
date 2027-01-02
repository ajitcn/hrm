<div class="bulk-fields">
    <label>Action
        <select name="operation" required>
            <?php foreach ($operations as $key => $label): ?>
                <option value="<?= esc($key, 'attr') ?>"<?= $form['operation'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach ?>
        </select>
    </label>
    <?php foreach ($targets as $kind => $options): ?>
        <label data-bulk-operation="<?= esc($kind, 'attr') ?>"><?= esc($captions[$kind]) ?>
            <select name="<?= esc($kind, 'attr') ?>_id">
                <option value="">Choose an option</option>
                <?php foreach ($options as $id => $name): ?>
                    <option value="<?= (int) $id ?>"<?= $form['operation'] === $kind && (int) $form['target'] === $id ? ' selected' : '' ?>><?= esc($name) ?></option>
                <?php endforeach ?>
            </select>
        </label>
    <?php endforeach ?>
    <label data-bulk-operation="shift weekly_off">Effective date
        <input type="text" data-date-picker="date" name="effective_date" value="<?= esc($form['date'], 'attr') ?>">
    </label>
</div>
<label>Reason<input name="reason" maxlength="200" value="<?= esc($form['reason'], 'attr') ?>" required></label>
