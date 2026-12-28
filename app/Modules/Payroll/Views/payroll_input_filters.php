<details class="filter-panel">
    <?= view('components/filter_summary', ['activeFilterCount' => $queue['activeCount'], 'context' => ''], ['saveData' => false]) ?>
    <?= form_open($queue['path'], ['method' => 'get', 'aria-label' => 'Filter one-time payroll inputs']) ?>
        <label><?= esc(workspace_text('Payroll month')) ?><input type="text" data-date-picker="month" name="month" value="<?= esc($queue['month'], 'attr') ?>" required></label>
        <label>Recorded branch
            <select name="branch_id">
                <option value=""><?= esc(workspace_text('All branches')) ?></option>
                <?php foreach ($queue['branches'] as $branch): ?>
                    <option value="<?= (int) $branch['id'] ?>"<?= (int) $branch['id'] === $queue['filters']['branch_id'] ? ' selected' : '' ?>><?= esc($branch['name']) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <label><?= esc(workspace_text('Input type')) ?>
            <select name="category">
                <option value="">All types</option>
                <?php foreach ($queue['categories'] as $key => $label): ?>
                    <option value="<?= esc($key, 'attr') ?>"<?= $queue['filters']['category'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <label><?= esc(workspace_text('Status')) ?>
            <select name="state">
                <option value=""><?= esc(workspace_text('All statuses')) ?></option>
                <?php foreach ($queue['states'] as $key => $label): ?>
                    <option value="<?= esc($key, 'attr') ?>"<?= $queue['filters']['state'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <label><?= esc(workspace_text('Search')) ?>
            <input type="search" name="q" maxlength="120" placeholder="Employee or source reference" value="<?= esc($queue['filters']['q'], 'attr') ?>">
        </label>
        <div class="workspace-actions">
            <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
            <?php if ($queue['activeCount'] > 0): ?><a class="button quiet" href="<?= esc(site_url($queue['path']), 'attr') ?>">Reset</a><?php endif ?>
        </div>
    <?= form_close() ?>
</details>
