<?php if (isset($runNavigation)): ?>
    <?= view('App\Modules\Payroll\Views\payroll_run_navigation', ['runNavigation' => $runNavigation], ['saveData' => false]) ?>
<?php endif ?>
<section class="card record-panel">
    <?php ob_start(); ?>
        <?= view('components/record_cell', ['recordCell' => $entry['status']], ['saveData' => false]) ?>
        <a class="button quiet" href="<?= esc($entry['back'], 'attr') ?>"><?= esc(workspace_text('All employees')) ?></a>
        <?php foreach (array_slice($entry['actions'], 1) as $action): ?>
            <?= view('components/record_action', ['recordAction' => $action + ['quiet' => true]], ['saveData' => false]) ?>
        <?php endforeach ?>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Reconciliation details', 'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
    <?php if ($entry['block'] !== null): ?><p role="status"><?= esc($entry['block']) ?></p><?php endif ?>
    <dl class="attendance-dashboard-facts">
        <div><dt>Balance before statutory deductions</dt><dd><?= esc($entry['before']) ?></dd></div>
        <?php if ($entry['balance'] !== ''): ?>
            <div><dt>Employee deductions</dt><dd><?= esc($entry['employeeDeduction']) ?></dd></div>
            <div><dt><?= esc(workspace_text('Employer contributions')) ?></dt><dd><?= esc($entry['employerContribution']) ?></dd></div>
            <div><dt>Draft balance after statutory deductions</dt><dd><?= esc($entry['balance']) ?></dd></div>
        <?php endif ?>
        <?php if ($entry['reference'] !== null): ?>
            <div><dt>Reconciliation reference</dt><dd><?= esc($entry['reference']) ?></dd></div>
        <?php endif ?>
    </dl>
    <div class="table-wrap">
        <table class="payroll-amounts">
            <thead><tr><th scope="col"><?= esc(workspace_text('Scheme')) ?></th><th scope="col">Policy</th><th scope="col"><?= esc(workspace_text('Treatment')) ?></th><th scope="col"><?= esc(workspace_text('Employee')) ?></th><th scope="col">Employer</th></tr></thead>
            <tbody>
                <?php foreach ($entry['schemes'] as $scheme): ?>
                    <tr>
                        <th scope="row"><?= esc($scheme['label']) ?></th>
                        <td data-caption="Policy"><?= esc($scheme['policyLabel']) ?></td>
                        <td data-caption="Treatment">
                            <?= esc($scheme['applicability']) ?>
                            <?php if ($scheme['calculation'] !== []): ?>
                                <details><summary>Calculation inputs</summary><dl>
                                    <?php foreach ($scheme['calculation'] as $label => $value): ?>
                                        <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
                                    <?php endforeach ?>
                                </dl></details>
                            <?php endif ?>
                        </td>
                        <td data-caption="Employee"><?= esc($scheme['employeeAmount']) ?></td>
                        <td data-caption="Employer"><?= esc($scheme['employerAmount']) ?></td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    </div>
</section>
<?php if ($entry['history'] !== []): ?>
    <section class="card record-panel">
        <h2>Revision history</h2>
        <?php foreach ($entry['history'] as $item): ?>
            <details>
                <summary><?= esc($item['title']) ?> · <?= esc($item['submitted']) ?></summary>
                <p><?= esc($item['reference']) ?></p>
                <?php if ($item['decision'] !== null): ?>
                    <p><?= esc($item['decision']['actor']) ?> · <?= esc($item['decision']['reason']) ?></p>
                <?php endif ?>
                <?php if ($item['void'] !== null): ?>
                    <p><?= esc($item['void']['actor']) ?> · <?= esc($item['void']['reason']) ?></p>
                <?php endif ?>
                <ul>
                    <?php foreach ($item['lines'] as $line): ?>
                        <li><?= esc($line['name']) ?> · <?= esc($line['policy']) ?> · Employee <?= esc($line['employee']) ?> · Employer <?= esc($line['employer']) ?></li>
                    <?php endforeach ?>
                </ul>
            </details>
        <?php endforeach ?>
    </section>
<?php endif ?>
<?php foreach ($entry['actions'] as $action): ?>
    <section class="card org-editor" id="<?= esc($action['id'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($action['label']) ?></h2>
        <?php if ($action['key'] === 'submit'): ?>
            <?= form_open($entry['path'], ['class' => 'stack', 'autocomplete' => 'off'], ['action' => 'submit'] + $entry['form']) ?>
                <p>Use an approved calculation or enter verified INR amounts. Enter zero when a scheme applies with no amount due.</p>
                <?php foreach ($entry['schemes'] as $key => $scheme): ?>
                    <?php if ($scheme['employee']): ?>
                        <fieldset class="stack">
                            <legend><?= esc($scheme['label']) ?> · <?= esc($scheme['policyLabel']) ?></legend>
                            <?php if (isset($scheme['computed'])): ?>
                                <strong><?= esc($scheme['employeeAmount']) ?></strong>
                                <small><?= esc($scheme['applicability']) ?> · Included once in employee deductions</small>
                            <?php else: ?>
                            <div class="field-pair">
                                <label>Employee deduction<input name="amounts[<?= esc($key, 'attr') ?>][employee]" inputmode="decimal" maxlength="12" value="<?= esc($scheme['employeeInput'], 'attr') ?>"<?= isset($scheme['policy']['formula']) ? '' : ' required' ?>></label>
                                <?php if ($scheme['employer']): ?>
                                    <label>Employer contribution<input name="amounts[<?= esc($key, 'attr') ?>][employer]" inputmode="decimal" maxlength="12" value="<?= esc($scheme['employerInput'], 'attr') ?>"<?= isset($scheme['policy']['formula']) ? '' : ' required' ?>></label>
                                <?php endif ?>
                            </div>
                            <?php if (isset($scheme['policy']['formula'])): ?>
                                <details>
                                    <summary>Use approved calculation</summary>
                                    <label><input type="checkbox" name="automatic[<?= esc($key, 'attr') ?>][use]" value="1"> Calculate this amount</label>
                                    <?php if ($key === 'tds'): ?>
                                        <div class="field-pair">
                                            <label>Projected taxable income for tax year<input name="automatic[tds][taxable_income]" inputmode="decimal" maxlength="12"></label>
                                            <label>Tax already withheld for tax year<input name="automatic[tds][prior_withholding]" inputmode="decimal" maxlength="12"></label>
                                            <label><?= esc(workspace_text('Expected payment date')) ?><input type="text" data-date-picker="date" name="automatic[tds][payment_date]"></label>
                                            <label>Remaining payments including this run<input type="number" name="automatic[tds][remaining_payments]" min="1" max="12"></label>
                                            <?php if (isset($scheme['policy']['formula']['regimes'])): ?>
                                                <label>Tax regime<select name="automatic[tds][regime]">
                                                    <option value="">Select a regime</option>
                                                    <?php foreach ($scheme['policy']['formula']['regimes'] as $regime => $terms): ?>
                                                        <option value="<?= esc($regime, 'attr') ?>"><?= esc(ucfirst($regime)) ?></option>
                                                    <?php endforeach ?>
                                                </select></label>
                                            <?php endif ?>
                                        </div>
                                    <?php elseif ($scheme['policy']['formula']['basis'] === 'verified_wage'): ?>
                                        <label>Verified contribution or tax wages<input name="automatic[<?= esc($key, 'attr') ?>][wage]" inputmode="decimal" maxlength="12"></label>
                                    <?php endif ?>
                                    <?php if (isset($scheme['policy']['formula']['employeeExemptThrough'])): ?>
                                        <label>Verified average daily wage<input name="automatic[esi][daily_wage]" inputmode="decimal" maxlength="12"></label>
                                    <?php endif ?>
                                </details>
                            <?php endif ?>
                            <?php endif ?>
                        </fieldset>
                    <?php endif ?>
                <?php endforeach ?>
                <label>Reconciliation reference<input name="reference" maxlength="250" value="<?= esc($entry['reference'] ?? '', 'attr') ?>" required></label>
                <?php if ($entry['canApproveNow']): ?>
                    <?= view('App\Modules\Payroll\Views\submission_choice', ['canApproveNow' => true, 'allowDraft' => false], ['saveData' => false]) ?>
                <?php endif ?>
                <div class="workspace-actions">
                    <button type="button" class="quiet" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                    <button type="submit">Save reconciliation</button>
                </div>
            <?= form_close() ?>
        <?php else: ?>
            <?= form_open($entry['path'], ['class' => 'stack', 'autocomplete' => 'off'], ['action' => $action['key'], 'entry_id' => $entry['entryId']]) ?>
                <p><?= esc($entry['name']) ?> · <?= esc($entry['reference']) ?></p>
                <dl class="attendance-dashboard-facts">
                    <?php foreach ($entry['submitted'] as $label => $amount): ?>
                        <div><dt><?= esc($label) ?></dt><dd><?= esc($amount) ?></dd></div>
                    <?php endforeach ?>
                </dl>
                <label><?= esc(workspace_text('Decision reason')) ?><textarea name="reason" rows="3" maxlength="250" required></textarea></label>
                <div class="workspace-actions">
                    <button type="button" class="quiet" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                    <button type="submit"><?= esc($action['label']) ?></button>
                </div>
            <?= form_close() ?>
        <?php endif ?>
    </section>
<?php endforeach ?>
