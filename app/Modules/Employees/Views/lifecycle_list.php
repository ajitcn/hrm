<?php if ($tabs !== []): ?>
    <nav class="page-tabs lifecycle-view-tabs" aria-label="<?= esc($tabLabel, 'attr') ?>">
        <?php foreach ($tabs as $tab): ?>
            <a href="<?= esc($tab['url'], 'attr') ?>"<?= $tab['current'] ? ' aria-current="page"' : '' ?>>
                <?= esc($tab['label']) ?>
                <?php if ($tab['count'] !== null): ?>
                    <span class="badge badge-neutral"><?= esc((string) $tab['count']) ?></span>
                <?php endif ?>
            </a>
        <?php endforeach ?>
    </nav>
<?php endif ?>
<?php ob_start(); ?>
        <a class="button quiet" href="<?= esc(site_url($action), 'attr') ?>"><?= esc(workspace_text('Employee directory')) ?></a>
        <details class="filter-panel">
            <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount, 'context' => ''], ['saveData' => false]) ?>
            <?= form_open($path, ['method' => 'get', 'aria-label' => 'Filter employees']) ?>
                <label>Employee name or number
                    <input type="search" name="q" maxlength="120" value="<?= esc($reviewFilters['q'], 'attr') ?>">
                </label>
                <label><?= esc(workspace_text('Branch')) ?><select name="branch">
                    <option value=""><?= esc(workspace_text('All branches')) ?></option>
                    <?php foreach ($branches as $id => $branch): ?>
                        <option value="<?= (int) $id ?>"<?= $branchId === (int) $id ? ' selected' : '' ?>><?= esc($branch['name']) ?></option>
                    <?php endforeach ?>
                </select></label>
                <?php if ($tabFilter !== null): ?>
                    <input type="hidden" name="view" value="<?= esc($tabFilter, 'attr') ?>">
                <?php endif ?>
                <?php if ($reviewStatuses !== []): ?>
                    <label>Probation status<select name="status">
                        <option value="">Any open status</option>
                        <?php foreach ($reviewStatuses as $value => $label): ?>
                            <option value="<?= esc($value, 'attr') ?>"<?= $reviewFilters['status'] === $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select></label>
                <?php endif ?>
                <?php if ($reviewView !== null): ?>
                    <label>Filter dates by<select name="date_field">
                        <option value=""><?= esc($dateLabel) ?></option>
                        <option value="start"<?= $dateField === 'start' ? ' selected' : '' ?>>Probation start date</option>
                    </select></label>
                <?php endif ?>
                <label><?= esc($dateFilterLabel) ?> from<input type="text" data-date-picker="date" name="from" value="<?= esc($from, 'attr') ?>"<?= $to === '' ? '' : ' data-max="' . esc($to, 'attr') . '"' ?>></label>
                <label><?= esc($dateFilterLabel) ?> through<input type="text" data-date-picker="date" name="to" value="<?= esc($to, 'attr') ?>"<?= $from === '' ? '' : ' data-min="' . esc($from, 'attr') . '"' ?>></label>
                <div class="workspace-actions">
                    <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                    <?php if ($activeFilterCount > 0): ?><a class="button quiet" href="<?= esc($clearUrl, 'attr') ?>">Clear</a><?php endif ?>
                </div>
            <?= form_close() ?>
        </details>
<?php $controls = ob_get_clean(); ?>
<?= view('components/record_collection', ['collection' => $collection + ['filters' => $controls]], ['saveData' => false]) ?>
<?php foreach ($decisionEditors as $editor): ?>
    <?= view('App\Modules\Employees\Views\probation_decision_editors', compact('editor'), ['saveData' => false]) ?>
<?php endforeach ?>
