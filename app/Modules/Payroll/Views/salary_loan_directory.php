<section class="card record-panel">
    <header class="record-toolbar">
        <div class="record-toolbar-copy">
            <h2><?= $employeeName === '' ? 'Employee deductions and advances' : esc($employeeName) ?></h2>
            <p class="muted">Approved plans apply automatically. Review monthly loan recoveries and one-time deductions separately.</p>
        </div>
        <div class="record-toolbar-actions">
            <?php if ($employeeName !== ''): ?>
                <a class="button quiet" href="<?= esc($salaryDirectory, 'attr') ?>">Salary &amp; Compensation</a>
                <a class="button quiet" href="<?= esc($allLoans, 'attr') ?>">All loans</a>
            <?php else: ?>
                <a class="button quiet" href="<?= esc($salaryDirectory, 'attr') ?>">Employee plans &amp; advances</a>
                <a class="button quiet" href="<?= esc($inputDirectory, 'attr') ?>">Review recoveries</a>
            <?php endif ?>
        </div>
    </header>
</section>
<?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $collection + [
    'filters' => view('components/record_search', ['recordSearch' => $search], ['saveData' => false]),
]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>
<?php if ($employeeName === ''): ?>
<section class="card org-editor" id="loan-month" data-record-editor tabindex="-1">
    <h2>Draft monthly recoveries</h2>
    <p class="muted">Create up to 100 drafts from installments scheduled for this payroll month. Review and approval follow in One-time payroll inputs.</p>
    <?= form_open($path . '/month', ['class' => 'stack']) ?>
        <label><?= esc(workspace_text('Payroll month')) ?><input name="month" type="text" data-date-picker="month" value="<?= esc($selectedMonth, 'attr') ?>" required></label>
        <div class="workspace-actions">
            <button type="button" class="quiet" data-record-editor-close>Cancel</button>
            <button type="submit">Create payroll drafts</button>
        </div>
    <?= form_close() ?>
</section>
<?php endif ?>
<?php if ($canCreateLoan): ?>
    <section class="card org-editor" id="loan-new" data-record-editor tabindex="-1">
        <h2>Record an approved, disbursed loan</h2>
        <?= form_open($path, ['class' => 'stack']) ?>
            <label><?= esc(workspace_text('Employee')) ?><select name="employee_id" required>
                <option value=""><?= esc(workspace_text('Select employee')) ?></option>
                <?php foreach ($employees as $employee): ?><option value="<?= (int) $employee['id'] ?>"<?= $employeeName !== '' ? ' selected' : '' ?>><?= esc($employee['name']) ?></option><?php endforeach ?>
            </select></label>
            <div class="field-pair">
                <label>Agreement reference<input name="reference" minlength="3" maxlength="60" required></label>
                <label>Disbursed on<input name="disbursed_on" type="text" data-date-picker="date" required></label>
            </div>
            <div class="field-pair">
                <label>Disbursed principal (<?= esc($currency) ?>)<input name="principal" type="number" min="0.01" max="99999999.99" step="0.01" required></label>
                <label>Total approved recovery (<?= esc($currency) ?>)<input name="recoverable" type="number" min="0.01" max="99999999.99" step="0.01" required></label>
                <label>Regular monthly installment (<?= esc($currency) ?>)<input name="regular" type="number" min="0.01" max="99999999.99" step="0.01" required></label>
                <label>First scheduled month<input name="starts_month" type="text" data-date-picker="month" required></label>
            </div>
            <label>Terms note<textarea name="reason" minlength="3" maxlength="160" rows="2" required></textarea></label>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                <button type="submit">Record loan and schedule</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
