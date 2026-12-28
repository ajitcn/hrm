<div data-employee-deductions>
    <?php foreach ($salaries as $salary): ?>
        <span hidden data-salary-version="<?= esc($salary['id'], 'attr') ?>"
            data-salary-month="<?= esc($salary['month'], 'attr') ?>"
            data-salary-minor="<?= esc((string) $salary['minor'], 'attr') ?>"></span>
    <?php endforeach ?>

    <?= form_open($action, ['class' => 'stack', 'data-deduction-preview' => '', 'data-currency' => $currency],
        ['action' => 'deduction-plan', 'id' => $employeeId, 'salary_preview_version' => '']) ?>
        <label>Deduction reason or reference<input name="label" maxlength="120" required></label>
        <div class="field-pair deduction-fields">
            <label><?= esc(workspace_text('Salary percentage')) ?><input type="number" name="percentage" min="0.01" max="100" step="0.01" required></label>
            <label>First payroll month<input type="text" data-date-picker="month" name="first_month" data-min="<?= esc($currentMonth, 'attr') ?>" value="<?= esc($firstPayrollMonth, 'attr') ?>" required></label>
        </div>
        <div class="field-pair deduction-fields">
            <label><?= esc(workspace_text('Number of months')) ?><input type="number" name="months" min="1" max="120" value="10" required></label>
            <label>Status
                <select name="plan_status" required>
                    <option value="draft">Draft</option>
                    <?php if ($canApprove): ?><option value="approved">Approved</option><?php endif ?>
                </select>
            </label>
        </div>
        <section class="deduction-preview" aria-label="Deduction estimate" aria-live="polite" aria-atomic="true">
            <p class="muted" data-estimate-status>Enter a percentage to calculate a deduction.</p>
            <?php if ($salaryStructureUrl !== null): ?>
                <p data-salary-setup-link hidden><a href="<?= esc($salaryStructureUrl, 'attr') ?>">Set up salary</a></p>
            <?php endif ?>
            <dl class="onboarding-review" data-estimate-values hidden>
                <div><dt>Monthly salary used</dt><dd data-estimate-salary></dd></div>
                <div><dt><?= esc(workspace_text('Monthly deduction')) ?></dt><dd data-estimate-monthly></dd></div>
                <div><dt data-estimate-total-label><?= esc(workspace_text('Total deduction')) ?></dt><dd data-estimate-total></dd></div>
            </dl>
            <p class="muted">Payroll applies the saved monthly amount automatically when the plan is approved. The amount is based on the salary effective in the first payroll month and stays fixed for the schedule.</p>
        </section>
        <button type="submit">Save deduction plan</button>
    <?= form_close() ?>
</div>
