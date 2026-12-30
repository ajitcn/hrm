<details class="filter-panel">
    <?= view('components/filter_summary', ['activeFilterCount' => $monthReport['search']['active'], 'context' => ''], ['saveData' => false]) ?>
    <?= form_open($monthReport['path'], ['method' => 'get', 'aria-label' => 'Filter monthly attendance'], ['view' => $monthReport['view']]) ?>
        <label>Month<input type="text" data-date-picker="month" name="month" value="<?= esc($monthReport['period']['month'], 'attr') ?>" required></label>
        <label><?= esc(workspace_text('Branch')) ?>
            <select name="branch" required>
                <?php foreach ($monthReport['search']['branches'] as $branch): ?>
                    <option value="<?= (int) $branch['id'] ?>"<?= (int) $branch['id'] === $monthReport['period']['branch'] ? ' selected' : '' ?>>
                        <?= esc($branch['name']) ?><?= $branch['archived_at'] !== null ? ' · Archived' : '' ?>
                    </option>
                <?php endforeach ?>
            </select>
        </label>
        <?php if ($monthReport['view'] !== 'history'): ?>
            <label><?= esc(workspace_text('Employee')) ?><input type="search" name="q" placeholder="Name or employee number" maxlength="120" value="<?= esc($monthReport['search']['q'], 'attr') ?>"></label>
        <?php endif ?>
        <?php if ($monthReport['view'] === 'exceptions'): ?>
            <label><?= esc(workspace_text('Issue')) ?>
                <select name="issue">
                    <option value=""><?= esc(workspace_text('All exceptions')) ?></option>
                    <?php foreach ($monthReport['search']['issues'] as $value => $label): ?>
                        <option value="<?= esc($value, 'attr') ?>"<?= $monthReport['search']['issue'] === $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
        <?php endif ?>
        <div class="workspace-actions">
            <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
            <?php if ($monthReport['search']['q'] !== '' || $monthReport['search']['issue'] !== ''): ?>
                <a class="button quiet" href="<?= esc($monthReport['search']['reset'], 'attr') ?>">Clear search</a>
            <?php endif ?>
        </div>
    <?= form_close() ?>
</details>
