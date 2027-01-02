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
                <?= form_open_multipart($path . '/preview', ['id' => 'employee-bulk-preview', 'class' => 'stack', 'data-employee-bulk-form' => ''], $form['fields']) ?>
                    <?= view('App\Modules\Employees\Views\assignment_fields', compact('targets', 'operations', 'captions', 'form'), ['saveData' => false]) ?>
                    <details>
                        <summary>Choose employees from Excel</summary>
                        <p>Put Employee Number in A1 and up to 50 employee numbers below it as text. Leave other columns and the manual selection empty. The chosen change applies to every matching employee after preview.</p>
                        <label>Employee numbers (.xlsx)<input type="file" accept=".xlsx" name="selection_xlsx"></label>
                    </details>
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
