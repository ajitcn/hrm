<?php if (isset($runNavigation)): ?>
    <?= view('App\Modules\Payroll\Views\payroll_run_navigation', ['runNavigation' => $runNavigation], ['saveData' => false]) ?>
<?php endif ?>
<section class="card record-panel">
    <?php ob_start(); ?>
        <a class="button quiet" href="<?= esc($calculationUrl, 'attr') ?>">Saved calculation</a>
        <?php if ($subject === null): ?>
            <a class="button quiet" href="<?= esc($policyUrl, 'attr') ?>"><?= esc(workspace_text('Withholding policies')) ?></a>
            <a class="button quiet" href="<?= esc($finalUrl, 'attr') ?>"><?= esc(workspace_text('Final payroll')) ?></a>
            <?php if ($exportUrl !== null): ?><a class="button quiet" href="<?= esc($exportUrl, 'attr') ?>"><?= esc(workspace_text('Download approved review CSV')) ?></a><?php endif ?>
        <?php else: ?>
            <a class="button quiet" href="<?= esc(site_url($path), 'attr') ?>"><?= esc(workspace_text('All employees')) ?></a>
            <?php if ($decisions !== []): ?>
                <?= view('components/record_action', ['recordAction' => ['label' => 'Review workpaper', 'href' => '#bangladesh-review',
                    'editor' => true, 'icon' => 'edit']], ['saveData' => false]) ?>
            <?php endif ?>
        <?php endif ?>
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => $subject['name'] ?? 'Bangladesh reconciliation',
        'meta' => $period, 'controls' => ob_get_clean()]], ['saveData' => false]) ?>
    <p class="muted">Record verified taxable pay and the withholding basis for independent review.</p>
    <?php if ($policy !== null): ?>
        <p class="muted">Approved policy #<?= (int) $policy['id'] ?> · <?= esc($policy['reference']) ?></p>
    <?php else: ?>
        <p class="muted"><?= esc(workspace_text('Final payroll requires a saved calculation with an approved withholding policy.')) ?></p>
    <?php endif ?>
    <?php if ($subject !== null): ?>
        <dl class="configuration-facts">
            <div><dt><?= esc(workspace_text('Draft balance before withholding')) ?></dt><dd><?= esc($employeeBalance) ?></dd></div>
            <div><dt><?= esc(workspace_text('Branch')) ?></dt><dd><?= esc($subject['branch']) ?></dd></div>
        </dl>
        <?php if ($versions === []): ?><p class="empty-state">No amounts submitted.</p><?php else: ?>
            <ul class="history"><?php foreach ($versions as $version): ?>
                <li><div class="heading-row"><strong>Revision <?= (int) $version['revision'] ?></strong>
                    <?= view('components/record_cell', ['recordCell' => $version['status']], ['saveData' => false]) ?></div>
                    <dl class="configuration-facts">
                        <?php foreach ($version['amounts'] as $label => $value): ?><div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div><?php endforeach ?>
                        <div><dt><?= esc(workspace_text('Policy version')) ?></dt><dd><?= esc($version['policy_reference']) ?></dd></div>
                        <div><dt><?= esc(workspace_text('Evidence reference')) ?></dt><dd><?= esc($version['evidence_reference']) ?></dd></div>
                    </dl>
                    <?php if ($version['review_reason'] !== null): ?><p><?= esc($version['review_reason']) ?></p><?php endif ?>
                </li>
            <?php endforeach ?></ul>
        <?php endif ?>
    <?php endif ?>
</section>
<?php if ($subject === null): ?>
    <?= view('components/record_collection', ['collection' => $collection + [
        'filters' => view('components/record_search', compact('recordSearch'), ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?= view('components/pager', $pager, ['saveData' => false]) ?>
<?php endif ?>
<?php if ($canPrepare): ?>
    <section id="bangladesh-submit" class="card org-editor" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Submit payroll withholding for review')) ?></h2>
        <?= form_open($writePath, ['class' => 'stack'], ['request_key' => $requestKey, 'previous_id' => (string) ($current['id'] ?? 0)]) ?>
            <div class="field-pair">
                <label><?= esc(workspace_text('Taxable pay (BDT)')) ?><input name="taxable" type="number" min="0" step="0.01" required></label>
                <label><?= esc(workspace_text('Manual withholding (BDT)')) ?><input name="withholding" type="number" min="0" step="0.01"<?= isset($policy['formula']) ? '' : ' required' ?>></label>
            </div>
            <?php if ($policy === null): ?>
                <label><?= esc(workspace_text('Approved policy reference')) ?><input name="policy_reference" minlength="3" maxlength="100" required></label>
            <?php else: ?>
                <label><?= esc(workspace_text('Expected payment date')) ?><input name="payment_date" type="text" data-date-picker="date" required></label>
            <?php endif ?>
            <?php if (isset($policy['formula'])): ?>
                <details>
                    <summary>Calculate withholding from the approved policy</summary>
                    <label><input type="checkbox" name="method" value="calculated"> <?= esc(workspace_text('Use the approved formula')) ?></label>
                    <div class="field-pair">
                        <label><?= esc(workspace_text('Projected annual taxable income (BDT)')) ?><input name="taxable_income" type="number" min="0" step="0.01"></label>
                        <label><?= esc(workspace_text('Prior withholding (BDT)')) ?><input name="prior_withholding" type="number" min="0" step="0.01"></label>
                        <label><?= esc(workspace_text('Remaining payments, including this run')) ?><input name="remaining_payments" type="number" min="1" max="12"></label>
                        <?php if (isset($policy['formula']['regimes'])): ?>
                            <label>Approved tax schedule<select name="regime"><option value="">Choose a schedule</option>
                                <?php foreach ($policy['formula']['regimes'] as $code => $terms): ?>
                                    <option value="<?= esc($code, 'attr') ?>"><?= esc($code) ?></option>
                                <?php endforeach ?>
                            </select></label>
                        <?php endif ?>
                    </div>
                </details>
            <?php endif ?>
            <label><?= esc(workspace_text('Independent calculation reference')) ?><input name="evidence_reference" minlength="3" maxlength="100" required></label>
            <div><button type="submit"><?= esc(workspace_text('Submit for review')) ?></button></div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($decisions !== []): ?>
    <section id="bangladesh-review" class="card org-editor" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Review payroll withholding')) ?></h2>
        <?= form_open($writePath, ['class' => 'stack'], ['entry_id' => (string) $current['id']]) ?>
            <label><?= esc(workspace_text('Decision')) ?><select name="decision" required>
                <?php foreach ($decisions as $value => $label): ?><option value="<?= esc($value, 'attr') ?>"><?= esc($label) ?></option><?php endforeach ?>
            </select></label>
            <label><?= esc(workspace_text('Review reason')) ?><textarea name="reason" rows="2" minlength="3" maxlength="160" required></textarea></label>
            <div><button type="submit"><?= esc(workspace_text('Save decision')) ?></button></div>
        <?= form_close() ?>
    </section>
<?php endif ?>
