<?php if (isset($review)): ?>
    <?= view('components/record_collection', ['collection' => $review], ['saveData' => false]) ?>
    <section class="card bulk-review-summary">
        <div>
            <h2>Confirm the proposed changes</h2>
            <p><strong>Reason</strong> <?= esc($reason) ?></p>
        </div>
        <?= form_open($path . '/apply', ['class' => 'workspace-actions'], ['token' => $token]) ?>
            <a class="button quiet" href="<?= esc($back, 'attr') ?>">Back to selection</a>
            <button type="submit">Apply changes</button>
        <?= form_close() ?>
    </section>
<?php else: ?>
    <div class="bulk-workspace" data-employee-bulk>
        <?php if ($collection['rows'] !== [] && $operations !== []): ?>
            <section class="card bulk-change-details">
                <h2>Change details</h2>
                <?= form_open($path . '/preview', ['id' => 'employee-bulk-preview', 'class' => 'stack', 'data-employee-bulk-form' => ''], $form['fields']) ?>
                    <div class="bulk-fields">
                        <label>Action
                            <select name="operation" required>
                                <?php foreach ($operations as $key => $label): ?>
                                    <option value="<?= esc($key, 'attr') ?>"<?= $form['operation'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                                <?php endforeach ?>
                            </select>
                        </label>
                        <?php if (isset($operations['shift'])): ?>
                            <label data-bulk-operation="shift">New shift
                                <select name="shift_id">
                                    <option value="">Choose a shift</option>
                                    <?php foreach ($shifts as $shift): ?>
                                        <option value="<?= (int) $shift['id'] ?>"<?= $form['operation'] === 'shift' && (int) $form['target'] === (int) $shift['id'] ? ' selected' : '' ?>><?= esc($shift['name']) ?></option>
                                    <?php endforeach ?>
                                </select>
                            </label>
                            <label data-bulk-operation="shift">Effective date
                                <input type="text" data-date-picker="date" name="effective_date" value="<?= esc($form['date'], 'attr') ?>">
                            </label>
                        <?php endif ?>
                        <?php if (isset($operations['branch'])): ?>
                            <label data-bulk-operation="branch">Destination branch
                                <select name="branch_id">
                                    <option value="">Choose a branch</option>
                                    <?php foreach ($destinations as $target): ?>
                                        <option value="<?= (int) $target['id'] ?>"<?= $form['operation'] === 'branch' && (int) $form['target'] === (int) $target['id'] ? ' selected' : '' ?>><?= esc($target['name']) ?></option>
                                    <?php endforeach ?>
                                </select>
                            </label>
                        <?php endif ?>
                    </div>
                    <label>Reason<input name="reason" maxlength="200" value="<?= esc($form['reason'], 'attr') ?>" required></label>
                <?= form_close() ?>
            </section>
        <?php elseif ($operations === []): ?>
            <p class="card muted">Set up a shift or an available destination branch to prepare a bulk change.</p>
        <?php endif ?>
        <?php ob_start(); ?>
            <details class="filter-panel">
                <?= view('components/filter_summary', compact('activeFilterCount') + ['context' => ''], ['saveData' => false]) ?>
                <?= form_open($path, ['method' => 'get', 'aria-label' => 'Filter bulk employees']) ?>
                    <label>Employee name or number<input type="search" name="q" maxlength="120" value="<?= esc($search, 'attr') ?>"></label>
                    <label>Home branch
                        <select name="branch">
                            <option value="">All branches</option>
                            <?php foreach ($branches as $id => $record): ?>
                                <option value="<?= (int) $id ?>"<?= $branch === (int) $id ? ' selected' : '' ?>><?= esc($record['name']) ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                    <div class="workspace-actions">
                        <button type="submit">Apply filters</button>
                        <?php if ($activeFilterCount > 0): ?><a class="button quiet" href="<?= esc(site_url($path), 'attr') ?>">Clear</a><?php endif ?>
                    </div>
                <?= form_close() ?>
            </details>
        <?php $filters = ob_get_clean(); ?>
        <?php ob_start(); ?>
            <?php if ($operations !== []): ?>
                <div class="bulk-selection-bar">
                    <div class="bulk-selection-status">
                        <label hidden data-bulk-select-page><input type="checkbox"> Select this page</label>
                        <span class="badge" data-bulk-count role="status" hidden></span>
                    </div>
                    <button type="submit" form="employee-bulk-preview" data-bulk-preview>Preview changes</button>
                </div>
            <?php endif ?>
        <?php $selection = ob_get_clean(); ?>
        <?= view('components/record_collection', ['collection' => $collection + compact('filters', 'selection')], ['saveData' => false]) ?>
        <?php if ($previous !== '' || $next !== ''): ?>
            <nav class="workspace-actions bulk-pagination" aria-label="Employee pages">
                <?php if ($previous !== ''): ?><a class="button quiet" href="<?= esc($previous, 'attr') ?>">Previous</a><?php endif ?>
                <span>Page <?= (int) $page ?></span>
                <?php if ($next !== ''): ?><a class="button quiet" href="<?= esc($next, 'attr') ?>">Next</a><?php endif ?>
            </nav>
        <?php endif ?>
    </div>
<?php endif ?>
