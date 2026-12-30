<div class="field-pair">
    <label>Monthly salary (<?= esc($salaryCurrency) ?>)
        <input type="text" name="monthly_salary" inputmode="decimal" maxlength="11"
            pattern="[0-9]{1,8}(\.[0-9]{1,2})?" value="<?= esc($startingSalary['amount'] ?? '', 'attr') ?>"<?= $required ? ' required' : '' ?>>
    </label>
    <label>Salary effective month
        <input type="text" data-date-picker="month" name="salary_month"
            value="<?= esc($startingSalary['month'] ?? '', 'attr') ?>"<?= $required ? ' required' : '' ?>>
    </label>
</div>
<?php if (isset($startingSetup)): ?>
    <div class="stack starting-payroll">
        <strong>Salary structure</strong>
        <small>Basic, housing and other earnings must equal monthly salary. Leave all fields blank for salary only.</small>
        <div class="field-pair">
            <?php foreach ($startingSetup['fields'] as $key => $label): ?>
                <label><?= esc($label) ?>
                    <input name="<?= esc($key, 'attr') ?>" inputmode="decimal" pattern="[0-9]{1,10}([.][0-9]{1,2})?"
                        value="<?= esc($startingSetup['amounts'][$key] ?? '', 'attr') ?>">
                </label>
            <?php endforeach ?>
        </div>
        <small data-salary-balance="<?= esc($salaryCurrency, 'attr') ?>" role="status" hidden></small>
        <strong>Coverage and deductions</strong>
        <small>Coverage uses the salary effective month. Enter basic pay to save a structure with these settings.</small>
        <div class="field-pair">
            <?php foreach ($startingSetup['coverage'] as $key => $label): ?>
                <label><?= esc($label) ?>
                    <select name="<?= esc($key, 'attr') ?>">
                        <option value="" data-applies="<?= esc($startingSetup['inherited'][$key], 'attr') ?>">Default · <?= esc($startingSetup['defaults'][$key]) ?></option>
                        <option value="yes"<?= ($startingSetup['values'][$key] ?? '') === 'yes' ? ' selected' : '' ?>>Applies</option>
                        <option value="no"<?= ($startingSetup['values'][$key] ?? '') === 'no' ? ' selected' : '' ?>>Does not apply</option>
                    </select>
                </label>
            <?php endforeach ?>
        </div>
        <details>
            <summary>EPF, ESI, PT, TDS and other deductions</summary>
            <?= view('App\Modules\Payroll\Views\salary_deductions', $startingSetup['rules'], ['saveData' => false]) ?>
        </details>
    </div>
<?php endif ?>
