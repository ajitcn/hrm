<section class="card record-panel org-records attendance-branch-summary" aria-labelledby="branch-attendance-summary">
    <?php ob_start(); ?>
        <?= view('components/record_action', ['recordAction' => [
            'label' => 'Open sessions across dates', 'href' => $openSessionsUrl, 'quiet' => true, 'icon' => 'clock',
        ]], ['saveData' => false]) ?>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Today by branch',
        'headingId' => 'branch-attendance-summary',
        'icon' => 'building',
        'meta' => 'Counts use each branch’s local work date.',
        'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
    <?php if ($todayByBranch === []): ?>
        <p class="empty-state">No active branches in your attendance scope.</p>
    <?php else: ?>
        <ul class="attendance-branch-grid">
            <?php foreach ($todayByBranch as $branch): ?>
                <li>
                    <div class="attendance-branch-identity">
                        <strong><?= esc($branch['name']) ?></strong>
                        <time datetime="<?= esc($branch['date'], 'attr') ?>"><?= esc(display_date($branch['date'])) ?></time>
                    </div>
                    <div class="attendance-branch-counts">
                        <a href="<?= esc($branch['allUrl'], 'attr') ?>">
                            <strong><?= $branch['recorded'] ?></strong><span>Employees with taps</span>
                        </a>
                        <a<?= $branch['openCount'] > 0 ? ' class="attendance-branch-open"' : '' ?> href="<?= esc($branch['openUrl'], 'attr') ?>">
                            <strong><?= $branch['openCount'] ?></strong><span>Open sessions</span>
                        </a>
                    </div>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>

<?php ob_start(); ?>
    <?php if ($exportUrl !== null): ?>
        <?= view('components/record_action', ['recordAction' => [
            'label' => 'Export CSV', 'href' => $exportUrl, 'quiet' => true, 'icon' => 'file',
        ]], ['saveData' => false]) ?>
    <?php endif ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', [
            'activeFilterCount' => $activeFilterCount, 'context' => $filterContext,
        ], ['saveData' => false]) ?>
        <form method="get" action="<?= esc(site_url($path), 'attr') ?>" aria-label="Filter attendance sessions">
            <?php if ($selectedEmployee !== ''): ?>
                <input type="hidden" name="employee" value="<?= (int) $attendanceFilters['employee'] ?>">
                <div><strong><?= esc($selectedEmployee) ?></strong>
                    <a href="<?= esc($clearEmployeeUrl, 'attr') ?>">Show all employees</a>
                </div>
            <?php else: ?>
                <label>Employee
                    <input name="q" type="search" value="<?= esc($attendanceFilters['q'], 'attr') ?>" placeholder="Name or employee number" maxlength="100">
                </label>
            <?php endif ?>
            <label>Branch
                <select name="branch">
                    <option value="">All authorized branches</option>
                    <?php foreach ($attendanceBranches as $branch): ?>
                        <option value="<?= (int) $branch['id'] ?>"<?= $attendanceFilters['branch'] === (int) $branch['id'] ? ' selected' : '' ?>>
                            <?= esc($branch['name']) ?><?= $branch['archived_at'] === null ? '' : ' (archived)' ?>
                        </option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Work date
                <input name="date" type="text" data-date-picker="date" value="<?= esc($attendanceFilters['date'], 'attr') ?>">
            </label>
            <label>Status
                <select name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($statusOptions as $value => $label): ?>
                        <option value="<?= esc($value, 'attr') ?>"<?= $attendanceFilters['status'] === $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <div class="workspace-actions">
                <button type="submit">Apply filters</button>
                <?php if ($activeFilterCount > 0): ?><a class="button quiet" href="<?= esc(site_url($path), 'attr') ?>">Reset</a><?php endif ?>
            </div>
        </form>
    </details>
<?php $controls = ob_get_clean(); ?>

<?php ob_start(); ?>
    <nav class="page-tabs attendance-status-tabs" aria-label="Attendance session status">
        <?php foreach ($statusTabs as $tab): ?>
            <a href="<?= esc($tab['href'], 'attr') ?>"<?= $tab['current'] ? ' aria-current="page"' : '' ?>><?= esc($tab['label']) ?></a>
        <?php endforeach ?>
    </nav>
<?php $statusNavigation = ob_get_clean(); ?>

<div class="attendance-session-directory">
    <?= view('components/record_collection', ['collection' => $collection + [
        'filters' => $controls, 'afterToolbar' => $statusNavigation,
    ]], ['saveData' => false]) ?>
    <?php if ($collection['rows'] !== []): ?>
        <p class="muted attendance-session-note">Elapsed time includes breaks and uses approved times when available.</p>
    <?php endif ?>
    <?= view('components/pager', ['page' => $attendancePage, 'more' => $attendanceHasMore, 'filters' => $attendanceFilters], ['saveData' => false]) ?>
</div>

<?= view('App\Modules\Attendance\Views\resolution_forms', ['forms' => $resolutionForms ?? []], ['saveData' => false]) ?>
<?php foreach ($reports as $report): ?>
    <section class="card org-editor" id="<?= esc($report['id'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2>Work report</h2>
        <div class="attendance-report-context">
            <?= view('components/icon', ['icon' => 'file'], ['saveData' => false]) ?>
            <div><strong><?= esc($report['name']) ?></strong><small><?= esc($report['date']) ?></small></div>
        </div>
        <p class="attendance-work-report attendance-report-content"><?= esc($report['text']) ?></p>
        <?= view('App\Modules\Work\Views\report_updates', ['updates' => $report['updates']], ['saveData' => false]) ?>
    </section>
<?php endforeach ?>
