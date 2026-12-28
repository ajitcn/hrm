<div class="employee-section-layout">
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>

    <section class="card record-panel">
        <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Settlement workpaper']], ['saveData' => false]) ?>
        <?php if ($manualSettlement !== []): ?>
            <dl class="configuration-facts">
                <?php foreach ($manualSettlement as $label => $value): ?>
                    <div><dt><?= esc($label) ?></dt><dd class="record-cell-text"><?= esc($value) ?></dd></div>
                <?php endforeach ?>
            </dl>
        <?php elseif ($summary === []): ?>
            <p class="empty-state">No settlement workpaper has been submitted.</p>
        <?php else: ?>
            <dl class="configuration-facts">
                <?php foreach ($summary as $label => $value): ?>
                    <?php if ($value !== null): ?><div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div><?php endif ?>
                <?php endforeach ?>
            </dl>
            <dl class="configuration-facts">
                <?php foreach ($lines as $line): ?>
                    <div><dt><?= esc($line['label']) ?></dt><dd><?= esc($line['amount']) ?>
                        <?php if ($line['basis'] !== null): ?><small><?= esc($line['basis']) ?></small><?php endif ?>
                    </dd></div>
                <?php endforeach ?>
            </dl>
        <?php endif ?>
    </section>

    <?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $collection], ['saveData' => false]) ?>

    <?php if ($regular !== []): ?>
        <section class="card record-panel">
            <?= view('components/record_toolbar', ['toolbar' => [
                'heading' => 'Unreconciled payroll runs',
                'controls' => view('components/record_actions', [
                    'actions' => $regular, 'recordName' => 'unreconciled payroll runs',
                ], ['saveData' => false]),
            ]], ['saveData' => false]) ?>
            <p class="muted">Review these payroll runs separately before including unpaid earnings in the workpaper.</p>
        </section>
    <?php endif ?>
</div>

<?php if ($canCreate): ?>
    <section class="card org-editor" id="exit-workpaper" data-record-editor tabindex="-1">
        <h2>Prepare exit settlement</h2>
        <p class="muted">Use independently verified component amounts from approved terms. Include only amounts outside regular payroll.</p>
        <?= form_open($path, ['class' => 'stack'], ['version' => (string) ($current['version'] ?? 0), 'action' => 'submit']) ?>
            <div class="field-pair">
                <?php foreach ($lines as $line): ?>
                    <label><?= esc($line['label'] . ' · ' . $currency) ?>
                        <input name="<?= esc($line['key'], 'attr') ?>" type="number" min="0" max="9999999999.99" step="0.01" value="<?= esc($line['value'], 'attr') ?>">
                    </label>
                <?php endforeach ?>
            </div>
            <details class="filter-panel">
                <summary>Calculate from approved units and rates</summary>
                <p class="muted">Use the approved inputs for this exit. Clear the fixed amount above for any component you calculate here.</p>
                <div class="field-pair">
                    <?php foreach ($lines as $line): ?>
                        <?php if ($line['calculation'] !== null): ?>
                            <label><?= esc($line['calculation']['label']) ?>
                                <input type="number" min="0.01" max="99999.99" step="0.01"
                                    name="calculation[<?= esc($line['key'], 'attr') ?>][units]" value="<?= esc($line['calculation']['units'], 'attr') ?>">
                            </label>
                            <label><?= esc($line['label'] . ' rate per unit · ' . $currency) ?>
                                <input type="number" min="0.01" max="99999999.99" step="0.01"
                                    name="calculation[<?= esc($line['key'], 'attr') ?>][rate]" value="<?= esc($line['calculation']['rate'], 'attr') ?>">
                            </label>
                        <?php endif ?>
                    <?php endforeach ?>
                </div>
            </details>
            <label><?= esc(workspace_text('Approval reference')) ?><input name="basis_reference" minlength="3" maxlength="80" required></label>
            <label>Note on terms and reconciliation<textarea name="reason" minlength="3" maxlength="160" rows="2" required></textarea></label>
            <div><button type="submit">Calculate and submit for review</button></div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($actions !== []): ?>
    <section class="card org-editor" id="exit-settlement-action" data-record-editor tabindex="-1">
        <h2><?= isset($actions['settled']) ? 'Record external settlement' : 'Review settlement workpaper' ?></h2>
        <?= form_open($path, ['class' => 'stack'], ['workpaper' => (string) $current['id']]) ?>
            <label><?= esc(workspace_text('Action')) ?><select name="action">
                <?php foreach ($actions as $key => $label): ?><option value="<?= esc($key, 'attr') ?>"><?= esc($label) ?></option><?php endforeach ?>
            </select></label>
            <?php if (isset($actions['settled'])): ?>
                <label><?= esc(workspace_text('External reference')) ?><input name="payment_reference" minlength="3" maxlength="80" required></label>
                <label>Confirmed result<select name="direction"><option value="paid">Paid to employee</option><option value="recovered">Recovered from employee</option><option value="zero">Zero balance</option></select></label>
                <label>Confirmed amount (<?= esc($currency) ?>)<input name="confirmed_amount" inputmode="decimal" placeholder="<?= esc($confirmedAmount, 'attr') ?>" maxlength="13" required></label>
            <?php endif ?>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" minlength="3" maxlength="160" rows="2" required></textarea></label>
            <div><button type="submit"><?= esc(workspace_text('Save decision')) ?></button></div>
        <?= form_close() ?>
    </section>
<?php endif ?>
