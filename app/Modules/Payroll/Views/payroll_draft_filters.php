<details class="filter-panel">
    <?= view('components/filter_summary', ['activeFilterCount' => $draft['filters']['active'], 'context' => ''], ['saveData' => false]) ?>
    <?= form_open($draft['path'], ['method' => 'get', 'aria-label' => 'Filter payroll draft records'], ['view' => $draft['filters']['view']]) ?>
        <?php if (! $draft['saved']): ?>
            <label><?= esc(workspace_text('Payroll month')) ?><input type="text" data-date-picker="month" name="month" value="<?= esc($draft['month'], 'attr') ?>" required></label>
        <?php endif ?>
        <?php if ($draft['filters']['showBranch']): ?>
            <label><?= esc(workspace_text('Branch')) ?>
                <select name="branch">
                    <option value="">All company branches</option>
                    <?php foreach ($draft['filters']['branches'] as $branch): ?>
                        <option value="<?= (int) $branch['id'] ?>"<?= $draft['filters']['branch'] === $branch['id'] ? ' selected' : '' ?>>
                            <?= esc($branch['name']) ?><?= $branch['archived'] ? ' · Archived' : '' ?>
                        </option>
                    <?php endforeach ?>
                </select>
            </label>
        <?php endif ?>
        <?php if ($draft['filters']['showSearch']): ?>
            <label><?= esc(workspace_text('Search')) ?><input type="search" name="q" maxlength="120" value="<?= esc($draft['filters']['q'], 'attr') ?>"></label>
        <?php endif ?>
        <div class="workspace-actions">
            <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
            <?php if ($draft['filters']['active'] > 0): ?><a class="button quiet" href="<?= esc($draft['filters']['resetUrl'], 'attr') ?>">Reset</a><?php endif ?>
        </div>
    <?= form_close() ?>
</details>
