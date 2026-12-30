<?php if (isset($runNavigation)): ?>
    <?= view('App\Modules\Payroll\Views\payroll_run_navigation', ['runNavigation' => $runNavigation], ['saveData' => false]) ?>
<?php endif ?>
<section class="card record-panel payroll-stage-summary">
    <?php ob_start(); ?>
        <?php if ($calculation['status'] !== null): ?><span class="badge badge-neutral"><?= esc($calculation['status']) ?></span><?php endif ?>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => $calculation['title'], 'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
    <?php if ($calculation['money'] !== []): ?>
        <?= view('App\Modules\Payroll\Views\payroll_metrics', ['metrics' => $calculation['money'], 'tones' => [
            'Gross earnings' => 'info', 'Draft balance' => 'success', 'Other deductions' => 'warning',
        ]], ['saveData' => false]) ?>
    <?php endif ?>
    <?php if ($calculation['counts'] !== []): ?>
        <div class="payroll-checks">
            <span class="badge employee-status-badge" data-status-tone="success"><?= (int) $calculation['counts']['calculated'] ?> calculated</span>
            <span class="badge employee-status-badge" data-status-tone="<?= $calculation['counts']['blocked'] ? 'warning' : 'neutral' ?>"><?= (int) $calculation['counts']['blocked'] ?> need review</span>
            <span class="badge employee-status-badge" data-status-tone="neutral"><?= (int) $calculation['counts']['excluded'] ?> excluded</span>
        </div>
    <?php endif ?>
    <?php if ($calculation['block'] !== null): ?><p role="status"><?= esc($calculation['block']) ?></p><?php endif ?>
    <?php if ($calculation['recordedAt'] !== null): ?>
        <p><?= esc($calculation['recordedAt']) ?> · <?= esc($calculation['reason']) ?></p>
    <?php endif ?>
    <?php if ($calculation['hasBalance']): ?>
        <p class="muted">The draft balance adds reimbursements to gross earnings and subtracts approved deductions. Statutory amounts and final pay are calculated in later steps.</p>
    <?php else: ?>
        <p class="muted">Fixed components are prorated by payable days over calendar days.</p>
    <?php endif ?>
</section>

<nav class="page-tabs" aria-label="Draft payroll calculation views">
    <?php foreach ($calculation['tabs'] as $tab): ?>
        <a href="<?= esc($tab['url'], 'attr') ?>"<?= $tab['active'] ? ' aria-current="page"' : '' ?>><?= esc($tab['label']) ?></a>
    <?php endforeach ?>
</nav>

<?php if ($calculation['filter']['view'] !== 'history'): ?>
    <?php ob_start(); ?>
        <details class="filter-panel">
            <?= view('components/filter_summary', ['activeFilterCount' => $calculation['filterCount'], 'context' => ''], ['saveData' => false]) ?>
            <?= form_open($calculation['path'], ['method' => 'get', 'aria-label' => 'Filter draft calculations'], ['view' => $calculation['filter']['view']]) ?>
                <label><?= esc(workspace_text('Search')) ?><input name="q" type="search" maxlength="120" value="<?= esc($calculation['filter']['q'], 'attr') ?>"></label>
                <?php if ($calculation['filter']['view'] === 'employees'): ?>
                    <label><?= esc(workspace_text('Status')) ?>
                        <select name="state">
                            <option value=""><?= esc(workspace_text('All statuses')) ?></option>
                            <?php foreach ($calculation['states'] as $key => $label): ?>
                                <option value="<?= esc($key, 'attr') ?>"<?= $calculation['filter']['state'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                <?php endif ?>
                <div class="workspace-actions">
                    <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                    <?php if ($calculation['filterCount'] > 0): ?>
                        <a class="button quiet" href="<?= esc(site_url($calculation['path']) . '?view=' . $calculation['filter']['view'], 'attr') ?>">Reset</a>
                    <?php endif ?>
                </div>
            <?= form_close() ?>
        </details>
    <?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $calculation['collection'] + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>
<?php else: ?>
    <?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $calculation['collection']], ['saveData' => false]) ?>
<?php endif ?>
<?= view('components/pager', $calculation['pager'], ['saveData' => false]) ?>

<?php if ($statutory !== null): ?>
    <?= view('App\Modules\Payroll\Views\statutory_readiness', ['review' => $statutory], ['saveData' => false]) ?>
<?php endif ?>

<?php if ($calculation['capture'] !== null): ?>
    <section class="card org-editor" id="save-earnings-draft" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Save calculation draft')) ?></h2>
        <?= form_open($calculation['postPath'], ['class' => 'stack', 'autocomplete' => 'off'], $calculation['capture']) ?>
            <p><?= esc($calculation['title']) ?></p>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="3" maxlength="250" required></textarea></label>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                <button type="submit"><?= isset($calculation['capture']['next']) ? 'Save &amp; review statutory amounts' : esc(workspace_text('Save calculation draft')) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
