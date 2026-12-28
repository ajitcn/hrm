<section class="card record-panel">
    <?php ob_start(); ?>
        <?php if ($download !== null): ?><a class="button" href="<?= esc($download, 'attr') ?>" download><?= esc(workspace_text('Download workpaper CSV')) ?></a><?php endif ?>
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Filing workpapers', 'controls' => ob_get_clean()]], ['saveData' => false]) ?>
    <?= form_open($path, ['method' => 'get', 'class' => 'stack']) ?>
        <div class="field-pair">
            <label><?= esc(workspace_text('Scheme')) ?><select name="scheme">
                <?php foreach ($schemes as $code => $label): ?>
                    <option value="<?= esc($code, 'attr') ?>"<?= $scheme === $code ? ' selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select></label>
            <label><?= esc(workspace_text($isBangladesh ? 'Salary payment month' : 'Payroll month or a month in the TDS quarter')) ?><input name="period" type="text" data-date-picker="month" value="<?= esc($period, 'attr') ?>" required></label>
            <?php if (! $isBangladesh): ?>
            <label>Branch for monthly filings<select name="branch">
                <option value=""><?= esc(workspace_text('Choose a branch')) ?></option>
                <?php foreach ($branches as $id => $name): ?><option value="<?= (int) $id ?>"<?= (int) $id === $branch ? ' selected' : '' ?>><?= esc($name) ?></option><?php endforeach ?>
            </select></label>
            <?php endif ?>
        </div>
        <div class="workspace-actions">
            <button type="submit"><?= esc(workspace_text('Open workpaper')) ?></button>
        </div>
    <?= form_close() ?>
    <?php if ($block !== null): ?><p role="status"><?= esc($block) ?></p><?php endif ?>
    <?php if ($report !== null): ?>
        <h3><?= esc($report['form']) ?> · <?= esc($report['periodLabel']) ?></h3>
        <dl class="attendance-dashboard-facts">
            <div><dt>Rows</dt><dd><?= (int) $report['rows'] ?></dd></div>
            <div><dt>Employee total</dt><dd><?= esc($report['employeeLabel']) ?></dd></div>
            <div><dt>Employer total</dt><dd><?= esc($report['employerLabel']) ?></dd></div>
        </dl>
        <?php if ($isBangladesh): ?>
            <p class="muted">Reconcile this payment-month workpaper with the applicable NBR return before recording submission.</p>
            <?php if ($report['paymentMonthChanges'] > 0): ?>
                <p role="status"><?= (int) $report['paymentMonthChanges'] ?> payments fell in a different month from the withholding estimate. Reconcile the tax before filing.</p>
            <?php endif ?>
        <?php elseif ($scheme === 'tds'): ?>
            <p class="muted">This quarter includes salary with a recorded payment date. Add any payroll completed outside this workspace when preparing the authority return.</p>
        <?php endif ?>
        <?php if ($report['missingIdentifiers'] > 0): ?><p role="status"><?= (int) $report['missingIdentifiers'] ?> rows need a filing identifier.</p><?php endif ?>
        <?php if ($report['unverifiedBasis'] > 0): ?><p role="status"><?= (int) $report['unverifiedBasis'] ?> rows need the scheme wage basis added in the filing utility.</p><?php endif ?>
        <?php if ($report['taxYearMismatch'] > 0): ?><p role="status"><?= (int) $report['taxYearMismatch'] ?> rows used a different projected tax year. Reconcile tax before submitting.</p><?php endif ?>
        <p class="muted">Complete establishment details and validate the return in the authority’s filing utility or portal.</p>
    <?php endif ?>
</section>
<?php if ($ecr !== null): ?>
    <section class="card record-panel">
        <h2>EPFO regular monthly ECR</h2>
        <p>Choose the branch or company scope for one establishment, then add the verified wages, pension contribution, NCP days and refund for each member.</p>
        <a class="button quiet" href="<?= esc($ecr['template'], 'attr') ?>" download><?= esc(workspace_text('Download supplement template')) ?></a>
        <?= form_open_multipart($ecr['destination'], ['class' => 'stack', 'data-native-submit' => ''], $ecr['form']) ?>
            <label>Completed supplement<input type="file" name="supplement" accept=".csv,text/csv" required></label>
            <button type="submit"><?= esc(workspace_text('Download ECR text file')) ?></button>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($history !== []): ?>
    <section class="card record-panel">
        <h2><?= esc(workspace_text('Filing history')) ?></h2>
        <ul class="history">
            <?php foreach ($history as $event): ?>
                <li><strong><?= esc(ucfirst($event['state'])) ?> · <?= esc($event['reference']) ?></strong>
                    <span><?= esc(display_date($event['recorded_at'])) ?> · Account #<?= (int) $event['actor_id'] ?></span>
                    <span><?= esc($event['note']) ?></span>
                    <?php if ($event['state'] === 'submitted'): ?>
                        <a href="<?= esc(site_url($path . '/' . $event['id'] . '/workpaper'), 'attr') ?>" download>Download submitted workpaper</a>
                    <?php endif ?>
                </li>
            <?php endforeach ?>
        </ul>
    </section>
<?php endif ?>
<?php if ($form !== null): ?>
    <section class="card org-editor" id="record-filing" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Record filing status')) ?></h2>
        <?= form_open($path, ['class' => 'stack'], $form) ?>
            <label><?= esc(workspace_text('Authority status')) ?><select name="state" required>
                <?php foreach ($options as $value => $label): ?><option value="<?= esc($value, 'attr') ?>"><?= esc($label) ?></option><?php endforeach ?>
            </select></label>
            <label>Submission or acknowledgement reference<input name="reference" maxlength="200" required></label>
            <label><?= esc(workspace_text('Filing note')) ?><textarea name="note" rows="3" maxlength="200" required></textarea></label>
            <button type="submit"><?= esc(workspace_text('Save status')) ?></button>
        <?= form_close() ?>
    </section>
<?php endif ?>
