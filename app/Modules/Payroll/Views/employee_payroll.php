<div class="employee-section-layout">
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>
    <?= view('components/record_collection', ['collection' => $collection], ['saveData' => false]) ?>
</div>
<?php foreach ($profiles as $profile): ?>
    <section class="card org-editor" id="salary-version-<?= (int) $profile['id'] ?>" data-record-editor tabindex="-1">
        <h2>Salary breakdown · <?= esc($profile['month']) ?></h2>
        <dl class="configuration-facts">
            <?php foreach ($profile['fields'] as $label => $value): ?>
                <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
            <?php endforeach ?>
        </dl>
    </section>
<?php endforeach ?>
<?php if ($canManage): ?>
    <section class="card org-editor" id="salary-structure" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Add salary structure')) ?></h2>
        <?= form_open($path . '/payroll', ['class' => 'stack', 'autocomplete' => 'off'], $fromDeductionPlans ? ['return_to' => 'deductions'] : []) ?>
            <div class="field-pair">
                <label>Effective month<input type="text" data-date-picker="month" name="salary_month" value="<?= esc($salaryMonth, 'attr') ?>" required></label>
                <label>Monthly fixed pay (<?= esc($currency) ?>)<input name="monthly_salary" inputmode="decimal" required></label>
                <label>Annual CTC (<?= esc($currency) ?>)<input name="annual_ctc" inputmode="decimal"></label>
                <?php foreach ($components as $key => $label): ?>
                    <label><?= esc($label) ?><input name="<?= esc($key, 'attr') ?>" inputmode="decimal" value="0" required></label>
                <?php endforeach ?>
            </div>
            <fieldset class="stack"><legend><?= esc(workspace_text('Statutory applicability')) ?></legend>
                <?php foreach ($applicability as $key => $label): ?>
                    <label><?= esc($label) ?><select name="<?= esc($key, 'attr') ?>">
                        <option value="">Requires review</option><option value="yes">Applies</option><option value="no">Does not apply</option>
                    </select></label>
                <?php endforeach ?>
            </fieldset>
            <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="200" required></label>
            <button type="submit"><?= esc(workspace_text($fromDeductionPlans ? 'Save and continue to deduction plan' : 'Save salary structure')) ?></button>
        <?= form_close() ?>
    </section>
<?php endif ?>
