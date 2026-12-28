<nav class="page-tabs document-queue-tabs" aria-label="Document queue">
    <a href="<?= esc($expiryUrl, 'attr') ?>"<?= ! $retention ? ' aria-current="page"' : '' ?>>Document expiry</a>
    <a href="<?= esc($retentionUrl, 'attr') ?>"<?= $retention ? ' aria-current="page"' : '' ?>>Retention review</a>
</nav>
<?= view('components/record_queue_links', ['links' => $links, 'label' => 'Document status'], ['saveData' => false]) ?>

<?php ob_start(); ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', compact('activeFilterCount') + ['context' => ''], ['saveData' => false]) ?>
        <?= form_open($path, ['method' => 'get', 'aria-label' => 'Filter documents']) ?>
            <?php if ($retention): ?>
                <input type="hidden" name="view" value="retention">
            <?php endif ?>
            <?php if ($filters['status'] !== ''): ?>
                <input type="hidden" name="status" value="<?= esc($filters['status'], 'attr') ?>">
            <?php endif ?>
            <label>Employee name, number or document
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
            <label>Category
                <select name="category">
                    <option value="">All categories</option>
                    <?php foreach ($categories as $id => $label): ?>
                        <option value="<?= (int) $id ?>"<?= $filters['category'] === (string) $id ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <div class="workspace-actions">
                <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                <?php if ($activeFilterCount > 0): ?>
                    <a class="button quiet" href="<?= esc($resetUrl, 'attr') ?>">Clear</a>
                <?php endif ?>
            </div>
        <?= form_close() ?>
    </details>
<?php $filterControls = ob_get_clean(); ?>
<?= view('components/record_collection', ['collection' => $collection + ['filters' => $filterControls]], ['saveData' => false]) ?>

<?php foreach ($editors as $editor): ?>
    <section id="<?= esc($editor['id'], 'attr') ?>" class="card org-editor" data-record-editor tabindex="-1">
        <h2><?= esc($editor['label']) ?></h2>
        <p class="muted"><?= esc($editor['name']) ?> · <?= esc($editor['employee']) ?></p>
        <?php $fields = $editor['fields'] + ['action' => $editor['action']]; ?>
        <?php if ($editor['replacement']): ?>
            <?= form_open_multipart($editor['path'], ['class' => 'stack'], $fields) ?>
                <p>The previous document will be archived. The new PDF will use the same title and category and start as private.</p>
                <label>Replacement PDF (up to 2 MB)
                    <input type="file" name="document" accept="application/pdf,.pdf" required>
                </label>
        <?php else: ?>
            <?= form_open($editor['path'], ['class' => 'stack'], $fields) ?>
        <?php endif ?>
            <label>New expiry date
                <input type="text" data-date-picker="date" name="expires_on"
                    value="<?= esc($editor['replacement'] ? '' : $editor['expiry'], 'attr') ?>" required>
            </label>
            <label>Reason<textarea name="reason" rows="2" maxlength="500" required></textarea></label>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                <button type="submit"><?= $editor['replacement'] ? 'Upload replacement' : 'Save expiry date' ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>
