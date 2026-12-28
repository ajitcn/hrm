<?= view('App\Modules\Leave\Views\holiday_month', compact('calendar', 'canCreate'), ['saveData' => false]) ?>

<?php ob_start(); ?>
    <?php if (in_array('leave', $permissions, true)): ?><a class="button quiet" href="<?= esc(site_url($base . '/leave'), 'attr') ?>">Leave approvals</a><?php endif ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount, 'context' => (string) $year], ['saveData' => false]) ?>
        <?= form_open($path, ['method' => 'get', 'aria-label' => 'Filter calendar entries'], ['month' => (string) $month]) ?>
            <label>Search holidays and events<input name="q" type="search" maxlength="120" value="<?= esc($search, 'attr') ?>"></label>
            <label>Year<input name="year" type="number" min="2000" max="9998" value="<?= (int) $year ?>" required></label>
            <label><?= esc(workspace_text('Scope')) ?>
                <select name="scope">
                    <option value="">All scopes</option>
                    <option value="0"<?= $selectedBranch === '0' ? ' selected' : '' ?>>Company-wide only</option>
                    <?php foreach ($branchNames as $id => $name): ?>
                        <option value="<?= (int) $id ?>"<?= $selectedBranch === (string) $id ? ' selected' : '' ?>><?= esc($name) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <div class="workspace-actions">
                <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                <?php if ($activeFilterCount > 0): ?><a class="button quiet" href="<?= esc(site_url($path), 'attr') ?>">Reset</a><?php endif ?>
            </div>
        <?= form_close() ?>
    </details>
<?= view('components/record_collection', ['collection' => $collection + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>

<?php $return = ['year' => (string) $year, 'month' => (string) $month, 'return_scope' => $selectedBranch, 'return_q' => $search]; ?>
<?php if ($canCreate): ?>
    <section class="card org-editor" id="holiday-form" data-record-editor tabindex="-1">
        <h2>Add calendar entry</h2>
        <?= form_open($path, ['class' => 'stack'], $return + ['request_key' => $requestKey]) ?>
            <label>Entry type
                <select name="entry_type">
                    <option value="holiday"><?= esc(workspace_text('Holiday')) ?></option>
                    <option value="event"><?= esc(workspace_text('Event')) ?></option>
                </select>
            </label>
            <p class="muted calendar-holiday-help">A holiday is used by leave and attendance. Select Event for an informational date.</p>
            <?= view('App\Modules\Leave\Views\calendar_entry_fields', compact('year', 'canUseCompanyScope') + [
                'branchNames' => $createBranchNames,
                'entry' => ['date' => $calendar['defaultDate'], 'branchId' => (int) $selectedBranch], 'newEntry' => true,
            ], ['saveData' => false]) ?>
            <div><button type="submit"><?= esc(workspace_text('Save entry')) ?></button></div>
        <?= form_close() ?>
    </section>
<?php endif ?>
    <?php foreach ($editors as $entry): ?>
        <?php if ($entry['type'] === 'Holiday'): ?>
            <section class="card org-editor" id="archive-holiday-<?= (int) $entry['id'] ?>" data-record-editor tabindex="-1">
                <h2><?= esc($entry['name']) ?></h2>
                <?= form_open($path, ['class' => 'stack'], $return + ['action' => 'archive', 'holiday_id' => (string) $entry['id']]) ?>
                    <p class="muted"><?= esc(display_date($entry['date']) . ' · ' . $entry['branchName']) ?></p>
                    <label><?= esc(workspace_text('Reason for archiving')) ?><textarea name="reason" rows="2" maxlength="200" required></textarea></label>
                    <div><button type="submit">Archive holiday</button></div>
                <?= form_close() ?>
            </section>
        <?php else: ?>
            <section class="card org-editor stack" id="<?= esc(substr($entry['editor'], 1), 'attr') ?>" data-record-editor tabindex="-1">
                <h2><?= esc(workspace_text($entry['canUpdate'] ? 'Edit event' : 'Archive event')) ?></h2>
                <?php if ($entry['canUpdate']): ?>
                <?= form_open($path, ['class' => 'stack'], $return + [
                    'action' => 'edit-event', 'event_id' => (string) $entry['id'], 'revision' => (string) $entry['revision'],
                ]) ?>
                    <?= view('App\Modules\Leave\Views\calendar_entry_fields', compact('year', 'entry') + [
                        'branchNames' => $entry['editBranchNames'], 'canUseCompanyScope' => $entry['canUseCompanyScope'],
                        'newEntry' => false,
                    ], ['saveData' => false]) ?>
                    <div><button type="submit"><?= esc(workspace_text('Save event')) ?></button></div>
                <?= form_close() ?>
                <?php endif ?>
                <?php if ($entry['canArchive']): ?>
                <?php if ($entry['canUpdate']): ?><details><summary><?= esc(workspace_text('Archive event')) ?></summary><?php endif ?>
                    <?= form_open($path, ['class' => 'stack'], $return + [
                        'action' => 'archive-event', 'event_id' => (string) $entry['id'], 'revision' => (string) $entry['revision'],
                    ]) ?>
                        <label><?= esc(workspace_text('Reason for archiving')) ?><textarea name="reason" rows="2" maxlength="200" required></textarea></label>
                        <div><button type="submit"><?= esc(workspace_text('Archive event')) ?></button></div>
                    <?= form_close() ?>
                <?php if ($entry['canUpdate']): ?></details><?php endif ?>
                <?php endif ?>
            </section>
        <?php endif ?>
    <?php endforeach ?>
