<?= view('components/record_queue_links', ['links' => $links, 'label' => 'Reporting line status'], ['saveData' => false]) ?>

<?php ob_start(); ?>
<a class="button quiet" href="<?= esc(site_url($action . '/manager-import'), 'attr') ?>">Upload manager assignments</a>
<a class="button quiet" href="<?= esc(site_url($action), 'attr') ?>"><?= esc(workspace_text('Employee directory')) ?></a>
<details class="filter-panel">
    <?= view('components/filter_summary', compact('activeFilterCount') + ['context' => ''], ['saveData' => false]) ?>
    <?= form_open($path, ['method' => 'get', 'aria-label' => 'Filter reporting lines']) ?>
        <?php if ($filters['status'] !== ''): ?>
            <input type="hidden" name="status" value="<?= esc($filters['status'], 'attr') ?>">
        <?php endif ?>
        <label>Employee name, number or manager
            <input type="search" name="q" maxlength="120" value="<?= esc($filters['q'], 'attr') ?>">
        </label>
        <label>Branch
            <select name="branch">
                <option value="">All branches</option>
                <?php foreach ($branches as $id => $label): ?>
                    <option value="<?= (int) $id ?>"<?= $filters['branch'] === (string) $id ? ' selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <label>Reporting manager
            <select name="manager">
                <option value="">All managers</option>
                <?php foreach ($managers as $id => $label): ?>
                    <option value="<?= (int) $id ?>"<?= $filters['manager'] === (string) $id ? ' selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select>
        </label>
        <div class="workspace-actions">
            <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
            <?php if ($activeFilterCount > 0): ?>
                <a class="button quiet" href="<?= esc(site_url($path), 'attr') ?>">Clear</a>
            <?php endif ?>
        </div>
    <?= form_close() ?>
</details>
<?= view('components/record_collection', ['collection' => $collection + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>

<?php foreach ($editors as $editor): ?>
    <section class="card org-editor" id="<?= esc($editor['editorId'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($editor['label']) ?></h2>
        <p class="muted"><?= esc($editor['name']) ?> · Current manager: <?= esc($editor['currentManager']) ?></p>
        <?= form_open($editor['formPath'], ['class' => 'stack'], $editor['fields']) ?>
            <?php if (! empty($editor['remove'])): ?>
                <p>The employee will be listed as Unassigned.</p>
                <label>Reason for removal<textarea name="reason" rows="2" maxlength="200" required></textarea></label>
                <div class="workspace-actions">
                    <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                    <button type="submit" data-action-tone="danger">Remove reporting manager</button>
                </div>
            <?php else: ?>
                <label>Reporting manager
                    <select name="manager_id" required>
                        <option value="">Choose a reporting manager</option>
                        <?php foreach ($editor['options'] as $id => $label): ?>
                            <option value="<?= (int) $id ?>"<?= $editor['managerId'] === (int) $id ? ' selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <label>Reason for change<textarea name="reason" rows="2" maxlength="200" required></textarea></label>
                <button type="submit">Save reporting manager</button>
            <?php endif ?>
        <?= form_close() ?>
    </section>
<?php endforeach ?>
