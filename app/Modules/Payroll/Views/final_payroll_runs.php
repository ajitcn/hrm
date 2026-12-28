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
    'navigation' => view('components/record_action', ['recordAction' => [
        'label' => 'Open draft runs', 'href' => $register['draftRunsUrl'], 'icon' => 'file', 'quiet' => true,
    ]], ['saveData' => false]),
    'filters' => ob_get_clean(),
    'afterToolbar' => view('components/record_status_tabs', ['tabs' => $register['statusTabs'], 'label' => 'Final payroll status'], ['saveData' => false]),
]], ['saveData' => false]) ?>
<?= view('components/pager', $register['pager'], ['saveData' => false]) ?>
