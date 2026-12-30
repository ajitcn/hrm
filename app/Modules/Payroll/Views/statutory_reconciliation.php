<?php if (isset($runNavigation)): ?>
    <?= view('App\Modules\Payroll\Views\payroll_run_navigation', ['runNavigation' => $runNavigation], ['saveData' => false]) ?>
<?php endif ?>
<section class="card record-panel payroll-stage-summary">
    <?php ob_start(); ?>
        <a class="button quiet" href="<?= esc($workspace['back'], 'attr') ?>">Saved calculation</a>
        <?php if (isset($workspace['finalUrl'])): ?>
            <a class="button" href="<?= esc($workspace['finalUrl'], 'attr') ?>"><?= esc(workspace_text('Final payroll')) ?></a>
        <?php endif ?>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => $workspace['month'], 'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
    <p class="muted"><?= (int) $workspace['counts']['approved'] ?> of <?= (int) $workspace['counts']['employees'] ?> employees approved</p>
    <?php if ($workspace['outstanding']): ?>
        <nav class="payroll-checks" aria-label="Outstanding statutory checks for all employees">
            <?php foreach ($workspace['outstanding'] as $item): ?>
                <a class="badge employee-status-badge" data-status-tone="<?= esc($item['tone'], 'attr') ?>"
                   href="<?= esc($item['href'], 'attr') ?>"<?= $item['current'] ? ' aria-current="page"' : '' ?>>
                    <?= esc($item['badge']) ?> · <?= (int) $item['count'] ?>
                </a>
            <?php endforeach ?>
        </nav>
    <?php endif ?>
    <?php if ($workspace['block'] !== null): ?>
        <p role="status"><?= esc($workspace['block']) ?></p>
    <?php endif ?>
    <?php if ($workspace['totals'] !== []): ?>
        <?= view('App\Modules\Payroll\Views\payroll_metrics', ['metrics' => $workspace['totals']], ['saveData' => false]) ?>
    <?php endif ?>
</section>
<?php ob_start(); ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', ['activeFilterCount' => $workspace['activeCount'], 'context' => ''], ['saveData' => false]) ?>
        <?= form_open($workspace['path'], ['method' => 'get', 'aria-label' => 'Filter statutory reconciliation']) ?>
            <label><?= esc(workspace_text('Search')) ?><input type="search" name="q" maxlength="120" value="<?= esc($workspace['filter']['q'], 'attr') ?>"></label>
            <label><?= esc(workspace_text('Status')) ?>
                <select name="status">
                    <option value=""><?= esc(workspace_text('All statuses')) ?></option>
                    <?php foreach ($workspace['states'] as $key => $label): ?>
                        <option value="<?= esc($key, 'attr') ?>"<?= $workspace['filter']['status'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <div class="workspace-actions">
                <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                <?php if ($workspace['activeCount'] > 0): ?>
                    <a class="button quiet" href="<?= esc(site_url($workspace['path']), 'attr') ?>">Reset</a>
                <?php endif ?>
            </div>
        <?= form_close() ?>
    </details>
<?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $workspace['collection'] + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>
<?= view('components/pager', $workspace['pager'], ['saveData' => false]) ?>
