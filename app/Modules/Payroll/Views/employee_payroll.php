<div class="employee-section-layout">
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>
    <div class="stack compensation-body">
        <section class="card record-panel">
            <?php ob_start(); ?>
                <?= form_open($path . '/payroll', ['method' => 'get', 'class' => 'payroll-period-form']) ?>
                    <label>Payroll month<input type="text" name="month" data-date-picker="month" value="<?= esc($compensation['month'], 'attr') ?>" required></label>
                    <button type="submit" class="quiet">Apply month</button>
                <?= form_close() ?>
                <?php if ($canManage): ?>
                    <?= view('components/record_action', ['recordAction' => $salaryAction], ['saveData' => false]) ?>
                <?php endif ?>
                <?= view('components/record_actions', ['actions' => $compensation['actions'], 'recordName' => 'salary'], ['saveData' => false]) ?>
            <?= view('components/record_toolbar', ['toolbar' => [
                'heading' => 'Overview · ' . $compensation['period'], 'controls' => ob_get_clean(),
            ]], ['saveData' => false]) ?>
            <?php if ($compensation['fields']): ?>
                <?php if (isset($compensation['editNote'])): ?>
                    <small class="muted"><?= esc($compensation['editNote']) ?></small>
                <?php endif ?>
                <?= view('App\Modules\Payroll\Views\compensation_facts', ['facts' => $compensation['facts']], ['saveData' => false]) ?>
                <?php if (isset($compensation['deductions'])): ?>
                    <div class="salary-rule-heading">
                        <h3>Salary Deductions</h3>
                        <?php if ($compensation['deductions']['action']): ?>
                            <?= view('components/record_action', ['recordAction' => $compensation['deductions']['action']], ['saveData' => false]) ?>
                        <?php endif ?>
                    </div>
                    <dl class="salary-rule-summary salary-estimate">
                        <div><dt>Total deductions</dt><dd><?= esc($compensation['deductions']['total']) ?></dd></div>
                        <div><dt>Estimated take-home salary</dt><dd><?= esc($compensation['deductions']['net']) ?></dd></div>
                    </dl>
                    <small class="muted">Full month at fixed pay, including configured employee deductions and approved plan installments. Excludes employer contributions, attendance adjustments, loans and one-time inputs.
                        <?php if ($compensation['deductions']['missing']): ?>
                            <strong>Partial estimate. Unset amounts and unresolved coverage are excluded.</strong>
                        <?php endif ?>
                    </small>
                    <dl class="salary-rule-summary">
                        <?php foreach ($compensation['deductions']['rows'] as $deduction): ?>
                            <div>
                                <dt><?= esc($deduction['label']) ?></dt>
                                <dd><?= esc($deduction['amount'] ?? $deduction['value']) ?></dd>
                                <?php if ($deduction['amount'] !== null && $deduction['amount'] !== $deduction['value']): ?>
                                    <dd class="muted"><?= esc($deduction['value']) ?></dd>
                                <?php endif ?>
                                <?php if ($deduction['employer']): ?><dd class="muted">Employer only</dd><?php endif ?>
                                <?php if ($deduction['source']): ?>
                                    <dd class="badge employee-status-badge" data-status-tone="<?= $deduction['override'] ? 'info' : 'success' ?>"><?= esc($deduction['source']) ?></dd>
                                <?php endif ?>
                            </div>
                        <?php endforeach ?>
                    </dl>
                <?php endif ?>
                <?php if (isset($compensation['pt'])): ?>
                    <div class="compensation-pt">
                        <div>
                            <strong>Monthly professional tax · <?= esc($compensation['pt']['value']) ?></strong>
                            <small><?= esc($compensation['pt']['hint']) ?></small>
                        </div>
                        <?php if ($compensation['pt']['action']): ?>
                            <?= view('components/record_action', ['recordAction' => $compensation['pt']['action']], ['saveData' => false]) ?>
                        <?php endif ?>
                    </div>
                <?php endif ?>
            <?php else: ?>
                <p class="muted">No salary is effective for this month.</p>
            <?php endif ?>
        </section>
        <?= view('components/record_collection', ['collection' => $collection], ['saveData' => false]) ?>
    </div>
</div>
<?php foreach ($editors as $editor): ?>
    <?= view('App\Modules\Payroll\Views\applicability_editor', ['editor' => $editor], ['saveData' => false]) ?>
<?php endforeach ?>
<?php foreach ($profiles as $profile): ?>
    <section class="card org-editor" id="salary-version-<?= (int) $profile['id'] ?>" data-record-editor tabindex="-1">
        <h2>Salary breakdown · <?= esc(display_month($profile['month'])) ?></h2>
        <?= view('App\Modules\Payroll\Views\compensation_facts', ['facts' => $profile['facts']], ['saveData' => false]) ?>
    </section>
<?php endforeach ?>
<?php if ($canManage): ?>
    <?php if (isset($compensation['edit'])): ?>
        <section class="card org-editor" id="edit-salary-structure" data-record-editor tabindex="-1">
            <h2>Edit salary structure · <?= esc($employee['name']) ?> · <?= esc($compensation['edit']['from']) ?></h2>
            <?= form_open($path . '/payroll', ['class' => 'stack', 'autocomplete' => 'off'], $compensation['edit']['hidden']) ?>
                <p>Correct this structure from <?= esc($compensation['edit']['from']) ?>. Deduction rules stay unchanged.
                    For a raise from a later month, use Revise salary or Add salary structure.</p>
                <?= view('App\Modules\Payroll\Views\salary_amounts', [
                    'components' => $components, 'currency' => $currency, 'values' => $compensation['edit']['values'],
                ], ['saveData' => false]) ?>
                <label>Reason for correction<input name="reason" maxlength="200" required></label>
                <button type="submit">Save salary changes</button>
            <?= form_close() ?>
        </section>
    <?php endif ?>
    <section class="card org-editor" id="salary-structure" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Add salary structure')) ?> · <?= esc($employee['name']) ?></h2>
        <?= form_open($path . '/payroll', ['class' => 'stack', 'autocomplete' => 'off'], $fromDeductionPlans ? ['return_to' => 'deductions'] : []) ?>
            <p class="muted">Choose the first month for this salary. Earlier salary records remain in history. Annual CTC is separate from the monthly breakdown.</p>
            <label>Effective month<input type="text" data-date-picker="month" name="salary_month" value="<?= esc($salaryMonth, 'attr') ?>" required></label>
            <?= view('App\Modules\Payroll\Views\salary_amounts', [
                'components' => $components, 'currency' => $currency, 'values' => [], 'baseline' => $compensation['baseline'],
            ], ['saveData' => false]) ?>
            <fieldset class="stack"><legend><?= esc(workspace_text('Statutory applicability')) ?></legend>
                <?= view('App\Modules\Payroll\Views\applicability_fields', ['labels' => $applicability, 'values' => $defaults], ['saveData' => false]) ?>
            </fieldset>
            <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="200" required></label>
            <button type="submit"><?= esc(workspace_text($fromDeductionPlans ? 'Save and continue to deduction plan' : 'Save salary structure')) ?></button>
        <?= form_close() ?>
    </section>
<?php endif ?>
