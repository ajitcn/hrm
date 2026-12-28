<details class="filter-panel">
    <?= view('components/filter_summary', ['activeFilterCount' => $workbook['q'] === '' ? 0 : 1, 'context' => ''], ['saveData' => false]) ?>
    <?= form_open($workbook['path'], ['method' => 'get', 'aria-label' => 'Filter payroll attendance reconciliation'], $workbook['params']) ?>
        <label><?= esc(workspace_text('Search')) ?><input type="search" name="q" maxlength="120" value="<?= esc($workbook['q'], 'attr') ?>"></label>
        <div class="workspace-actions">
            <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
            <?php if ($workbook['q'] !== ''): ?><a class="button quiet" href="<?= esc($workbook['reset'], 'attr') ?>">Reset</a><?php endif ?>
        </div>
    <?= form_close() ?>
</details>
