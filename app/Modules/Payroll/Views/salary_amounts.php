<div class="field-pair" data-pay-split>
    <label>Monthly fixed pay (<?= esc($currency) ?>)<input name="monthly_salary" inputmode="decimal" value="<?= esc($values['monthly_salary'] ?? '', 'attr') ?>" required></label>
    <label>Annual CTC (<?= esc($currency) ?>)<input name="annual_ctc" inputmode="decimal" value="<?= esc($values['annual_ctc'] ?? '', 'attr') ?>"></label>
    <?php foreach ($components as $key => $label): ?>
        <label><?= esc($label) ?><input name="<?= esc($key, 'attr') ?>" inputmode="decimal" value="<?= esc($values[$key] ?? '0', 'attr') ?>" required></label>
    <?php endforeach ?>
</div>
<?php if (! empty($baseline) || ! empty($values)): ?>
    <div class="table-wrap" data-salary-comparison hidden>
        <table>
            <caption>Selected salary compared with entered amounts · <?= esc($currency) ?></caption>
            <thead><tr><th>Component</th><th>Selected</th><th>Entered</th><th>Change</th></tr></thead>
            <tbody>
                <?php foreach (['monthly_salary' => 'Fixed pay'] + $components as $field => $label): ?>
                    <tr data-pay-component="<?= esc($field, 'attr') ?>"><th scope="row"><?= esc($label) ?></th>
                        <td><?= esc($baseline[$field] ?? $values[$field] ?? '—') ?></td><td>—</td><td>—</td></tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </div>
<?php endif ?>
<div class="pay-split-check" data-pay-split-check data-currency="<?= esc($currency, 'attr') ?>" role="status">
    <strong>Monthly breakdown</strong>
    <span>Basic pay, housing and other fixed earnings must add up to monthly fixed pay.</span>
</div>
