<?php if ($collection['rows'] !== []): ?>
    <section class="card record-panel attendance-daily-summary" aria-labelledby="daily-attendance-summary">
        <header class="record-toolbar">
            <div class="record-toolbar-copy">
                <h2 id="daily-attendance-summary"><?= esc($displayDate) ?> overview</h2>
                <p class="record-toolbar-count">Counts for employees on this page. Late arrivals can also count as present.</p>
            </div>
        </header>
        <dl class="configuration-facts">
            <?php foreach ($metrics as $metric): ?>
                <div data-status-tone="<?= esc($metric['tone'], 'attr') ?>">
                    <dt><?= esc($metric['label']) ?></dt>
                    <dd><?= (int) $metric['value'] ?></dd>
                </div>
            <?php endforeach ?>
        </dl>
    </section>
<?php endif ?>

<?php ob_start(); ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount, 'context' => $displayDate], ['saveData' => false]) ?>
        <form method="get" action="<?= esc(site_url($path), 'attr') ?>" aria-label="Filter daily attendance">
            <label>Work date
                <input type="text" data-date-picker="date" name="date" value="<?= esc($date, 'attr') ?>" required>
            </label>
            <label>Branch
                <select name="branch">
                    <option value="">All authorized branches</option>
                    <?php foreach ($branches as $item): ?>
                        <option value="<?= (int) $item['id'] ?>"<?= (int) $item['id'] === $branch ? ' selected' : '' ?>><?= esc($item['name']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Employee
                <input type="search" name="q" value="<?= esc($search, 'attr') ?>" maxlength="120" placeholder="Name or employee number">
            </label>
            <div class="workspace-actions">
                <button type="submit">Apply filters</button>
                <?php if ($activeFilterCount > 0): ?>
                    <a class="button quiet" href="<?= esc(site_url($path), 'attr') ?>">Reset</a>
                <?php endif ?>
            </div>
        </form>
    </details>
<?php $controls = ob_get_clean(); ?>

<div class="attendance-daily-directory">
    <?= view('components/record_collection', ['collection' => $collection + ['filters' => $controls]], ['saveData' => false]) ?>
    <p class="muted attendance-session-note">Tap In and Tap Out show the first arrival and final departure for the work date. Working hours exclude recorded breaks and use approved corrections. Absences are marked after scheduled work ends.</p>
    <?= view('components/pager', $pager, ['saveData' => false]) ?>
</div>

<?php foreach ($editors as $editor): ?>
    <section class="card org-editor attendance-decision-editor" id="<?= esc($editor['id'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($editor['label']) ?></h2>
        <p class="training-editor-context"><?= esc($editor['name'] . ' · ' . $displayDate) ?></p>
        <?= form_open($path, ['class' => 'stack'], $editor['fields'] + [
            'work_date' => $date, 'branch' => (string) $branch, 'page' => (string) $page, 'q' => $search,
        ]) ?>
            <?php if ($editor['reverse']): ?>
                <label>Reversal reason <textarea name="reason" rows="2" maxlength="500" required></textarea></label>
                <div class="workspace-actions">
                    <button class="quiet" type="submit">Reverse entry</button>
                    <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                </div>
            <?php else: ?>
                <label>Leave portion
                    <select name="portion" required>
                        <?php foreach ($portions as $value => $label): ?>
                            <option value="<?= esc($value, 'attr') ?>"><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <label>Approval reference <input name="reference" maxlength="500" required></label>
                <div class="workspace-actions">
                    <button type="submit">Record approved leave</button>
                    <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                </div>
            <?php endif ?>
        <?= form_close() ?>
    </section>
<?php endforeach ?>
