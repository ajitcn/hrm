<fieldset class="salary-rule-fields"<?= $organization ? ' data-default-rules' : '' ?>>
    <legend><?= $organization ? 'Salary Deductions' : 'Employee overrides' ?></legend>
    <p class="muted">
        <?= $organization ? 'Choose a fixed monthly amount or a percentage. Clear a value to remove its default.' : 'Choose Fixed INR to set a monthly amount for this employee. Leave blank to inherit or enter 0 to override with zero.' ?>
        Percentages use earned pay for the month. Automatic PT slabs take priority.
    </p>
    <?php if (! $organization): ?>
        <small>Organization defaults shown for <?= esc($referenceMonth) ?>. Payroll uses the defaults effective each month.</small>
    <?php endif ?>
    <?php foreach ($rows as $key => $item): ?>
        <?php if ($key === 'pf_employer'): ?>
            <small>Use Other only for a separate recurring deduction. Do not repeat loans, existing plans or one-time inputs.</small>
            <strong class="employer-contributions">Employer contributions</strong>
            <small>These amounts do not reduce take-home pay.</small>
        <?php endif ?>
        <div class="salary-rule-row" data-rule-coverage="<?= esc($item['coverage'], 'attr') ?>">
            <?php if (! $organization): ?>
                <small class="salary-rule-name">Organization default · <?= esc($item['defaultLabel']) ?></small>
            <?php endif ?>
            <label><span><?= esc($item['label']) ?></span>
                <select name="<?= esc($item['methodName'], 'attr') ?>">
                    <?php foreach ($bases as $basis => $label): ?>
                        <option value="<?= esc($basis, 'attr') ?>"<?= $basis === $item['basis'] ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label><span data-rule-unit><?= $item['basis'] === 'fixed' ? 'Amount (INR)' : 'Rate (%)' ?></span>
                <input data-rule-value name="<?= esc($item['valueName'], 'attr') ?>" inputmode="decimal" maxlength="12"
                    aria-label="<?= esc($item['label'] . ' value', 'attr') ?>" pattern="[0-9]{1,9}([.][0-9]{1,2})?"
                    value="<?= esc($item['value'], 'attr') ?>" placeholder="<?= $organization ? 'Not set' : 'Use default' ?>">
            </label>
            <?php if ($key === 'other'): ?>
                <label class="salary-rule-name">Deduction name
                    <input name="deductions[other][name]" maxlength="60" value="<?= esc($item['name'], 'attr') ?>">
                </label>
            <?php endif ?>
        </div>
    <?php endforeach ?>
</fieldset>
