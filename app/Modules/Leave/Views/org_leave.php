<?php if (! empty($teamCalendar)): ?>
    <details class="card"<?= $teamCalendar['open'] ? ' open' : '' ?>>
        <summary>Team leave calendar</summary>
        <?= form_open($path, ['method' => 'get', 'class' => 'workspace-actions']) ?>
            <label>Branch<select name="calendar_branch">
                <?php foreach ($teamCalendar['branches'] as $id => $name): ?>
                    <option value="<?= (int) $id ?>"<?= $id === $teamCalendar['selected'] ? ' selected' : '' ?>><?= esc($name) ?></option>
                <?php endforeach ?>
            </select></label>
            <label>Month<input type="text" data-date-picker="month" name="calendar_month" value="<?= esc($teamCalendar['month'], 'attr') ?>" required></label>
            <button type="submit">Show leave</button>
        <?= form_close() ?>
        <?php if ($teamCalendar['open'] && ! $teamCalendar['days']): ?><p>No leave recorded for this month.</p><?php endif ?>
        <?php foreach ($teamCalendar['days'] as $date => $names): ?>
            <p><strong><?= esc($date) ?></strong> · <?= esc(implode(' / ', $names)) ?></p>
        <?php endforeach ?>
    </details>
<?php endif ?>
<?php ob_start(); ?>
    <?php if ($focused): ?>
        <a class="button quiet" href="<?= esc($resetUrl, 'attr') ?>">Back to leave approvals</a>
    <?php else: ?>
        <details class="filter-panel">
            <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount], ['saveData' => false]) ?>
            <?= form_open($path, ['method' => 'get', 'aria-label' => 'Filter leave requests'], ['view' => $reviewed ? 'reviewed' : 'pending']) ?>
                <label>Employee or leave type
                    <input type="search" name="q" value="<?= esc($search, 'attr') ?>" maxlength="120" placeholder="Name, employee number or leave type">
                </label>
                <label>Branch
                    <select name="branch">
                        <option value="">All authorized branches</option>
                        <?php foreach ($branchOptions as $option): ?>
                            <option value="<?= (int) $option['id'] ?>"<?= (int) $option['id'] === $branch ? ' selected' : '' ?>>
                                <?= esc($option['name']) ?><?= $option['archived_at'] === null ? '' : ' (archived)' ?>
                            </option>
                        <?php endforeach ?>
                    </select>
                </label>
                <div class="workspace-actions">
                    <button type="submit">Apply filters</button>
                    <?php if ($activeFilterCount > 0): ?><a class="button quiet" href="<?= esc($resetUrl, 'attr') ?>">Reset</a><?php endif ?>
                </div>
            <?= form_close() ?>
        </details>
    <?php endif ?>
<?php $controls = ob_get_clean(); ?>

<?php $navigation = view('components/record_status_tabs', ['label' => 'Leave approval views', 'tabs' => [
    ['label' => 'Awaiting review', 'href' => $pendingUrl, 'current' => ! $reviewed],
    ['label' => 'Reviewed', 'href' => $reviewedUrl, 'current' => $reviewed],
]], ['saveData' => false]); ?>

<div class="attendance-review-directory">
    <?= view('components/record_collection', ['collection' => $collection + [
        'filters' => $controls, 'afterToolbar' => $navigation,
    ]], ['saveData' => false]) ?>
    <?= view('components/pager', $pager, ['saveData' => false]) ?>
</div>

<?php foreach ($editors as $editor): ?>
    <section class="card org-editor attendance-decision-editor" id="<?= esc($editor['editorId'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($editor['title']) ?></h2>
        <p class="training-editor-context"><?= esc($editor['context']) ?></p>
        <dl class="configuration-facts">
            <div><dt>Status</dt><dd><?= view('components/record_cell', ['recordCell' => $editor['status']], ['saveData' => false]) ?></dd></div>
            <div><dt>Duration</dt><dd><?= esc($editor['duration']) ?></dd></div>
            <?php if ($editor['deadline'] !== null): ?><div><dt>Escalates at</dt><dd><?= esc($editor['deadline']) ?></dd></div><?php endif ?>
        </dl>
        <?php foreach ($editor['notes'] as $label => $note): ?>
            <div class="attendance-correction-reason"><h3><?= esc($label) ?></h3><p><?= esc($note) ?></p></div>
        <?php endforeach ?>
        <?php if ($editor['canReview']): ?>
            <?= form_open($path, ['class' => 'stack'], $returnFilters + [
                'leave_id' => (string) $editor['id'], 'expected_status' => $editor['expectedStatus'],
            ]) ?>
                <label>Decision reason <textarea name="reason" rows="3" maxlength="500" required></textarea></label>
                <div class="workspace-actions">
                    <button name="decision" value="approve" type="submit"><?= esc($editor['approve']) ?></button>
                    <button name="decision" value="reject" class="quiet correction-reject" type="submit"><?= esc($editor['reject']) ?></button>
                    <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                </div>
            <?= form_close() ?>
        <?php endif ?>
    </section>
<?php endforeach ?>
