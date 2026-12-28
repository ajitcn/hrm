<?php ob_start(); ?>
    <nav class="roster-week" aria-label="Select roster date">
        <div class="roster-date-links">
            <?php foreach ($dateLinks as $link): ?>
                <a href="<?= esc($link['url'], 'attr') ?>"<?= $link['selected'] ? ' aria-current="date"' : '' ?>><?= esc($link['label']) ?></a>
            <?php endforeach ?>
        </div>
        <div class="workspace-actions">
            <?php foreach ($weekLinks as $link): ?>
                <?= view('components/record_action', ['recordAction' => $link], ['saveData' => false]) ?>
            <?php endforeach ?>
        </div>
    </nav>
<?php $week = ob_get_clean(); ?>
<?php ob_start(); ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount, 'context' => display_date($selected)], ['saveData' => false]) ?>
        <form method="get" action="<?= esc(site_url($path), 'attr') ?>" aria-label="Filter shift roster">
            <label><?= esc(workspace_text('Date')) ?><input name="date" type="text" data-date-picker="date" value="<?= esc($selected, 'attr') ?>" data-min="1000-01-07" data-max="9999-12-25" required></label>
            <label><?= esc(workspace_text('Branch')) ?><select name="branch">
                <option value=""><?= esc(workspace_text('All authorized branches')) ?></option>
                <?php foreach ($branches as $location): ?>
                    <option value="<?= (int) $location['id'] ?>"<?= $branch === (int) $location['id'] ? ' selected' : '' ?>><?= esc($location['name']) ?></option>
                <?php endforeach ?>
            </select></label>
            <div class="workspace-actions">
                <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                <?php if ($activeFilterCount > 0): ?><a class="button quiet" href="<?= esc(site_url($path), 'attr') ?>">Reset</a><?php endif ?>
            </div>
        </form>
    </details>
<?= view('components/record_collection', ['collection' => $collection + ['filters' => ob_get_clean(), 'afterToolbar' => $week]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>
<?php foreach ($editors as $editor): ?>
    <section class="card org-editor" id="roster-<?= $editor['id'] ?>" data-record-editor tabindex="-1">
        <h2>Edit roster shift</h2>
        <p class="muted"><?= esc($editor['name'] . ' · ' . display_date($selected)) ?></p>
        <?= form_open($path, ['class' => 'stack'], [
            'employee_id' => (string) $editor['id'], 'revision' => (string) $editor['revision'],
            'work_date' => $selected, 'filter_branch' => (string) $branch,
        ]) ?>
            <label><?= esc(workspace_text('Shift')) ?><select name="shift_id">
                <option value="">Use regular schedule</option>
                <?php foreach ($shifts as $shift): ?>
                    <option value="<?= (int) $shift['id'] ?>"<?= $editor['shiftId'] === (int) $shift['id'] ? ' selected' : '' ?>><?= esc($shift['name'] . ' · ' . $shift['details']) ?></option>
                <?php endforeach ?>
            </select></label>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="2" minlength="3" maxlength="160" required></textarea></label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit">Save shift</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>
