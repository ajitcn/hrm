<div class="field-pair">
    <label>Monthly fixed pay (<?= esc($currency) ?>)<input name="monthly_salary" inputmode="decimal" value="<?= esc($values['monthly_salary'] ?? '', 'attr') ?>" required></label>
    <label>Annual CTC (<?= esc($currency) ?>)<input name="annual_ctc" inputmode="decimal" value="<?= esc($values['annual_ctc'] ?? '', 'attr') ?>"></label>
    <?php foreach ($components as $key => $label): ?>
        <label><?= esc($label) ?><input name="<?= esc($key, 'attr') ?>" inputmode="decimal" value="<?= esc($values[$key] ?? '0', 'attr') ?>" required></label>
    <?php endforeach ?>
</div>
<small class="muted">Basic pay, housing and other fixed earnings must add up to monthly fixed pay.</small>
