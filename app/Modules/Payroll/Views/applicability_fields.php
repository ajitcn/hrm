<div class="field-pair payroll-coverage">
    <?php foreach ($labels as $key => $label): ?>
        <label><?= esc($label) ?> (<?= esc(strtoupper($key)) ?>)
            <select name="<?= esc($key, 'attr') ?>">
                <option value="">Requires review</option>
                <option value="yes"<?= $values[$key] === 'yes' ? ' selected' : '' ?>>Applies</option>
                <option value="no"<?= $values[$key] === 'no' ? ' selected' : '' ?>>Does not apply</option>
            </select>
        </label>
    <?php endforeach ?>
</div>
