<?= view('components/record_status_tabs', ['tabs' => $reportTabs, 'label' => 'Report type'], ['saveData' => false]) ?>
<section class="card record-panel operations-report-panel">
    <?php ob_start(); ?>
        <details class="filter-panel">
            <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount, 'context' => display_date($start) . ' to ' . display_date($end)], ['saveData' => false]) ?>
            <form method="get" action="<?= esc(site_url($path), 'attr') ?>" aria-label="Filter operations report">
                <input type="hidden" name="report" value="<?= esc($report, 'attr') ?>">
                <label>From<input type="text" data-date-picker="date" name="from" value="<?= esc($start, 'attr') ?>" required></label>
                <label>To<input type="text" data-date-picker="date" name="to" value="<?= esc($end, 'attr') ?>" required></label>
                <label><?= esc(workspace_text('Branch')) ?><select name="branch">
                    <option value=""><?= esc(workspace_text('All authorized branches')) ?></option>
                    <?php foreach ($branches as $location): ?><option value="<?= (int) $location['id'] ?>"<?= $branch === (int) $location['id'] ? ' selected' : '' ?>><?= esc($location['name']) ?></option><?php endforeach ?>
                </select></label>
                <label><?= esc(workspace_text('Department')) ?><select name="department">
                    <option value=""><?= esc(workspace_text('All departments')) ?></option>
                    <?php foreach ($departments as $item): ?><option value="<?= (int) $item['id'] ?>"<?= $department === (int) $item['id'] ? ' selected' : '' ?>><?= esc($item['name']) ?></option><?php endforeach ?>
                </select></label>
                <div class="workspace-actions">
                    <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                    <?php if ($activeFilterCount > 0): ?><a class="button quiet" href="<?= esc($resetUrl, 'attr') ?>">Reset</a><?php endif ?>
                </div>
            </form>
        </details>
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => $heading, 'meta' => count($rows) . ' records', 'controls' => ob_get_clean()]], ['saveData' => false]) ?>
    <?php if ($reportNote !== null): ?><p class="muted"><?= esc($reportNote) ?></p><?php endif ?>
    <?php if ($error !== null): ?>
        <p class="feedback error" role="alert"><?= esc($error) ?></p>
    <?php elseif ($rows === []): ?>
        <p class="empty-state">No records match the report filters.</p>
    <?php else: ?>
        <div class="table-wrap" role="region" aria-label="<?= esc($heading, 'attr') ?>" tabindex="0">
            <?= view('App\Modules\Reports\Views\report_table', compact('columns', 'rows'), ['saveData' => false]) ?>
        </div>
    <?php endif ?>
</section>
