<?php ob_start(); ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount, 'context' => $requestId === null ? '' : 'Selected request'], ['saveData' => false]) ?>
        <form method="get" action="<?= esc(site_url($path), 'attr') ?>" aria-label="Filter timesheets">
            <?php if ($requestId !== null): ?><input type="hidden" name="request" value="<?= (int) $requestId ?>"><?php endif ?>
            <label>Status <select name="status">
                <option value="">All statuses</option>
                <?php foreach ($states as $value => $label): ?>
                    <option value="<?= esc($value, 'attr') ?>"<?= $status === $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                <?php endforeach ?>
            </select></label>
            <div class="workspace-actions">
                <button type="submit">Apply filters</button>
                <?php if ($activeFilterCount > 0): ?><a class="button quiet" href="<?= esc(site_url($path), 'attr') ?>">Reset</a><?php endif ?>
            </div>
        </form>
    </details>
<?= view('components/record_collection', ['collection' => $collection + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>
<?php if (! $team): ?>
    <section class="card org-editor" id="timesheet-new" data-record-editor tabindex="-1">
        <h2>Log time</h2>
        <?= form_open($path, ['class' => 'stack'], ['request_key' => $key]) ?>
            <div class="field-pair">
                <label>Work date <input type="text" data-date-picker="date" name="work_date" value="<?= esc($today, 'attr') ?>" data-max="<?= esc($today, 'attr') ?>" required></label>
                <label>Minutes worked <input type="number" name="minutes" min="1" max="1440" required></label>
            </div>
            <label>Project <select name="project_id">
                <option value="">No project</option>
                <?php foreach ($projects as $project): ?><option value="<?= (int) $project['id'] ?>"><?= esc($project['name']) ?></option><?php endforeach ?>
            </select></label>
            <label>Work summary <textarea name="description" rows="3" minlength="3" maxlength="500" required></textarea></label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit">Submit timesheet</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php foreach ($rows as $row): ?>
    <?php if (! $row['canAct']): ?><?php continue ?><?php endif ?>
    <section class="card org-editor" id="timesheet-<?= (int) $row['id'] ?>" data-record-editor tabindex="-1">
        <h2><?= $team ? 'Review timesheet' : 'Withdraw timesheet' ?></h2>
        <?= form_open($path . '/' . $row['id'] . ($team ? '/decision' : '/withdraw'), ['class' => 'stack']) ?>
            <?php if ($team): ?><label>Decision <select name="decision"><option value="approved">Approve</option><option value="rejected">Reject</option></select></label><?php endif ?>
            <label>Reason <textarea name="reason" rows="2" minlength="3" maxlength="240" required></textarea></label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit"><?= $team ? 'Save decision' : 'Withdraw entry' ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>
