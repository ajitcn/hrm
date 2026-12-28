<?php if ($filterError !== null): ?><p class="feedback error" role="alert"><?= esc($filterError) ?></p><?php endif ?>
<?php ob_start(); ?>
<details class="filter-panel">
    <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount, 'context' => ''], ['saveData' => false]) ?>
    <?= form_open($path, ['method' => 'get', 'aria-label' => $changes ? 'Filter change reasons' : 'Filter access history'], $changes ? ['view' => 'changes'] : []) ?>
        <label><?= esc(workspace_text($changes ? 'Area' : 'Event')) ?>
            <select name="event">
                <option value=""><?= $changes ? 'All areas' : 'All events' ?></option>
                <?php foreach ($eventTypes as $value => $label): ?>
                    <option value="<?= esc($value, 'attr') ?>"<?= $filters['event'] === $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <label>Actor<input type="search" name="actor" placeholder="Employee name or user ID" maxlength="120" value="<?= esc($filters['actor'], 'attr') ?>"></label>
        <label>Branch
            <select name="branch">
                <option value="">All scopes</option>
                <?php if ($canFilterCompanyWide): ?>
                    <option value="organization"<?= $filters['branch'] === 'organization' ? ' selected' : '' ?>>Organization-wide</option>
                <?php endif ?>
                <?php foreach ($branches as $id => $name): ?>
                    <option value="<?= (int) $id ?>"<?= $filters['branch'] === (string) $id ? ' selected' : '' ?>><?= esc($name) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <label>From<input type="text" data-date-picker="date" name="from" value="<?= esc($filters['from'], 'attr') ?>"></label>
        <label>To<input type="text" data-date-picker="date" name="to" value="<?= esc($filters['to'], 'attr') ?>"></label>
        <div class="workspace-actions">
            <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
            <?php if ($activeFilterCount > 0): ?><a class="button quiet" href="<?= esc(site_url($path) . ($changes ? '?view=changes' : ''), 'attr') ?>">Reset</a><?php endif ?>
        </div>
    <?= form_close() ?>
</details>
<?php $controls = ob_get_clean(); ?>
<?php ob_start(); ?>
<?php if ($historyTabs !== []): ?>
    <nav class="page-tabs" aria-label="Audit history views">
        <?php foreach ($historyTabs as $tab): ?>
            <a href="<?= esc($tab['href'], 'attr') ?>"<?= $tab['current'] ? ' aria-current="page"' : '' ?>><?= esc($tab['label']) ?></a>
        <?php endforeach ?>
    </nav>
<?php endif ?>
<?php $historyNavigation = ob_get_clean(); ?>
<div class="access-history">
    <?= view('components/record_collection', ['collection' => $collection + ['filters' => $controls, 'afterToolbar' => $historyNavigation]], ['saveData' => false]) ?>
    <?php if ($filterError === null): ?><?= view('components/pager', $pager, ['saveData' => false]) ?><?php endif ?>
</div>
