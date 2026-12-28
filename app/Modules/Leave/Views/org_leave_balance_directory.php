<?php ob_start(); ?>
    <a class="button quiet" href="<?= esc(site_url($base . '/leave/credits'), 'attr') ?>"><?= esc(workspace_text('Post leave credits')) ?></a>
    <details class="filter-panel">
        <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount, 'context' => ''], ['saveData' => false]) ?>
        <?= form_open($path, ['method' => 'get', 'aria-label' => 'Filter employee leave balances'], ['view' => 'balances']) ?>
            <label><?= esc(workspace_text('Employee')) ?>
                <select name="employee" required>
                    <option value=""><?= esc(workspace_text('Choose an employee')) ?></option>
                    <?php foreach ($employeeOptions as $id => $name): ?>
                        <option value="<?= (int) $id ?>"<?= (int) $id === $employeeId ? ' selected' : '' ?>><?= esc($name) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Balance year<input type="number" name="year" min="2000" max="9998" value="<?= (int) $year ?>" required></label>
            <div class="workspace-actions">
                <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                <?php if ($activeFilterCount > 0): ?><a class="button quiet" href="<?= esc($resetUrl, 'attr') ?>">Reset</a><?php endif ?>
            </div>
        <?= form_close() ?>
    </details>
<?= view('components/record_collection', ['collection' => $balanceCollection + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>

<?php if ($ledgerCollection !== null): ?>
    <?= view('components/record_collection', ['collection' => $ledgerCollection], ['saveData' => false]) ?>
<?php endif ?>

<?php if ($canAdjust): ?>
    <section class="card org-editor" id="leave-balance-adjustment" data-record-editor tabindex="-1">
        <h2>Adjust leave balance</h2>
        <p class="muted"><?= esc($balanceCollection['meta']) ?></p>
        <?= form_open($path, ['class' => 'stack'], [
            'action' => 'adjust', 'year' => (string) $year, 'employee' => (string) $employeeId, 'request_key' => $key,
        ]) ?>
            <div class="field-pair">
                <label><?= esc(workspace_text('Leave type')) ?>
                    <select name="type_id" required>
                        <?php foreach ($balanceTypes as $type): ?>
                            <option value="<?= (int) $type['id'] ?>"><?= esc($type['name']) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <label>Days to add or subtract<input name="days" type="number" min="-999" max="999" step="0.5" required></label>
            </div>
            <p class="muted field-help">Enter a positive number to add days or a negative number to subtract them.</p>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="2" maxlength="500" required></textarea></label>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                <button type="submit">Save adjustment</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
