<details class="filter-panel">
    <?= view('components/filter_summary', ['activeFilterCount' => $search['activeCount'], 'context' => ''], ['saveData' => false]) ?>
    <?= form_open($search['path'], ['method' => 'get', 'aria-label' => 'Filter requests']) ?>
        <label><?= esc(workspace_text('Search')) ?>
            <input type="search" name="q" maxlength="120" value="<?= esc($search['filters']['q'] ?? '', 'attr') ?>"
                placeholder="<?= esc($search['placeholder'], 'attr') ?>">
        </label>
        <?php if ($search['statuses'] !== []): ?>
            <label>Status
                <select name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($search['statuses'] as $value => $label): ?>
                        <option value="<?= esc($value, 'attr') ?>"<?= $value === ($search['filters']['status'] ?? '') ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
        <?php endif ?>
        <label><?= esc(workspace_text('Request type')) ?>
            <select name="type">
                <option value=""><?= esc(workspace_text('All request types')) ?></option>
                <?php foreach ($search['types'] as $value => $label): ?>
                    <option value="<?= esc($value, 'attr') ?>"<?= $value === ($search['filters']['type'] ?? '') ? ' selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <label>Submitted from<input type="text" data-date-picker="date" name="from" value="<?= esc($search['filters']['from'] ?? '', 'attr') ?>"></label>
        <label>Submitted through<input type="text" data-date-picker="date" name="to" value="<?= esc($search['filters']['to'] ?? '', 'attr') ?>"></label>
        <div class="workspace-actions">
            <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
            <?php if ($search['activeCount'] > 0): ?>
                <a class="button quiet" href="<?= esc($search['resetUrl'], 'attr') ?>">Reset</a>
            <?php endif ?>
        </div>
    <?= form_close() ?>
</details>
