<nav class="payroll-metrics final-run-shortcuts" aria-label="Final payroll status">
    <?php foreach ($register['shortcuts'] as $tab): ?>
        <a href="<?= esc($tab['href'], 'attr') ?>" data-payroll-tone="<?= esc($tab['tone'], 'attr') ?>"<?= $tab['current'] ? ' aria-current="page"' : '' ?>>
            <span><?= esc($tab['label']) ?></span>
            <strong><?= (int) $tab['count'] ?></strong>
        </a>
    <?php endforeach ?>
</nav>
<?php if ($register['chips']): ?>
    <nav class="salary-active-filters" aria-label="Applied payroll filters">
        <?php foreach ($register['chips'] as $chip): ?>
            <a href="<?= esc($chip['href'], 'attr') ?>" aria-label="Remove filter <?= esc($chip['label'], 'attr') ?>"><?= esc($chip['label']) ?> ×</a>
        <?php endforeach ?>
        <a href="<?= esc(site_url($register['path']), 'attr') ?>">Clear filters</a>
    </nav>
<?php endif ?>
<?php ob_start(); ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', ['activeFilterCount' => $register['activeCount'], 'context' => ''], ['saveData' => false]) ?>
        <?= form_open($register['path'], ['method' => 'get', 'aria-label' => 'Filter final payroll runs']) ?>
            <label>Month<input type="text" data-date-picker="month" name="month" value="<?= esc($register['filter']['month'], 'attr') ?>"></label>
            <label><?= esc(workspace_text('Status')) ?>
                <select name="state">
                    <option value=""><?= esc(workspace_text('All statuses')) ?></option>
                    <?php foreach ($register['states'] as $key => $label): ?>
                        <option value="<?= esc($key, 'attr') ?>"<?= $register['filter']['state'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <div class="workspace-actions">
                <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                <?php if ($register['activeCount'] > 0): ?>
                    <a class="button quiet" href="<?= esc(site_url($register['path']), 'attr') ?>">Reset</a>
                <?php endif ?>
            </div>
        <?= form_close() ?>
    </details>
<?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $register['collection'] + [
    'filters' => ob_get_clean(),
]], ['saveData' => false]) ?>
<?= view('components/pager', $register['pager'], ['saveData' => false]) ?>
