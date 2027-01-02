<?php ob_start(); ?>
<nav class="page-tabs <?= $team ? 'attendance-register-tabs' : 'attendance-history-tabs' ?>" aria-label="Attendance views">
    <?php foreach ($tabs as $tab): ?>
        <a href="<?= esc($tab['href'], 'attr') ?>"<?= $tab['current'] ? ' aria-current="page"' : '' ?>><?= esc($tab['label']) ?></a>
    <?php endforeach ?>
</nav>
<?php $viewTabs = ob_get_clean(); ?>
<div class="<?= $team ? 'attendance-register-workspace' : 'attendance-history' ?>">
<?php if ($error !== null): ?>
    <p class="card empty-state" role="alert"><?= esc($error) ?></p>
<?php else: ?>
    <?= view('App\Modules\Attendance\Views\attendance_verification_summary', [
        'metrics' => $metrics, 'reasons' => $reasons, 'team' => $team, 'verificationLinks' => $verificationLinks,
        'monthLinks' => $monthLinks, 'periodLabel' => $team ? $periodLabel . ' · ' . $selectionLabel : $periodLabel,
        'activeStatus' => $filters['status'] ?? '',
    ], ['saveData' => false]) ?>
<?php endif ?>
<?php ob_start(); ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount], ['saveData' => false]) ?>
        <?= form_open($path, ['method' => 'get', 'aria-label' => 'Filter attendance'], $calendar ? ['view' => 'calendar'] : (isset($matrix) ? ['view' => 'grid'] : [])) ?>
            <label>From <input type="text" data-date-picker="date" name="from" value="<?= esc($filters['from'], 'attr') ?>" required></label>
            <label>To <input type="text" data-date-picker="date" name="to" value="<?= esc($filters['to'], 'attr') ?>" required></label>
            <label>Branch
                <select name="branch">
                    <option value="">All available branches</option>
                    <?php foreach ($branches as $id => $branch): ?>
                        <option value="<?= (int) $id ?>"<?= (int) $id === ($filters['branch'] ?? null) ? ' selected' : '' ?>>
                            <?= esc($branch['name']) ?><?= $branch['archived_at'] === null ? '' : ' (archived)' ?>
                        </option>
                    <?php endforeach ?>
                </select>
            </label>
            <?php if ($team): ?>
                <label>Employee
                    <select name="employee">
                        <option value="">All employees</option>
                        <?php foreach ($employees as $id => $label): ?>
                            <option value="<?= (int) $id ?>"<?= (int) $id === ($filters['employee'] ?? null) ? ' selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
            <?php endif ?>
            <?php if (! $calendar): ?>
                <label>Status
                    <select name="status">
                        <option value="">All attendance records</option>
                        <?php foreach ($statusOptions as $key => $label): ?>
                            <option value="<?= esc($key, 'attr') ?>"<?= $key === ($filters['status'] ?? '') ? ' selected' : '' ?>><?= esc($label) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
            <?php endif ?>
            <div class="workspace-actions">
                <button type="submit">Apply filters</button>
                <?php if ($activeFilterCount > 0 || $error !== null): ?>
                    <a class="button quiet" href="<?= esc(site_url($path) . ($calendar ? '?view=calendar' : ''), 'attr') ?>">Reset</a>
                <?php endif ?>
            </div>
        <?= form_close() ?>
    </details>
<?php $filterControls = ob_get_clean(); ?>
<?php if (isset($matrix)): ?>
    <section class="card record-panel">
        <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Monthly attendance', 'controls' => $viewTabs . $filterControls]], ['saveData' => false]) ?>
        <?= view('App\Modules\Attendance\Views\attendance_matrix', $matrix, ['saveData' => false]) ?>
        <?= view('components/pager', $pager, ['saveData' => false]) ?>
    </section>
<?php elseif ($calendar): ?>
    <section class="card record-panel attendance-calendar">
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'Attendance calendar', 'meta' => $team ? $periodLabel . ' · ' . $selectionLabel : $collection['meta'],
            'controls' => $viewTabs . $filterControls,
        ] + ($team ? ['icon' => 'calendar'] : [])], ['saveData' => false]) ?>
        <?php if ($calendarLegend !== []): ?>
            <ul class="attendance-calendar-legend" aria-label="Calendar status colors">
                <?php foreach ($calendarLegend as $tone => $label): ?>
                    <li data-day-tone="<?= esc($tone, 'attr') ?>"><?= esc($label) ?></li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
        <?= view('App\Modules\Attendance\Views\attendance_register_calendar', [
            'months' => $calendarMonths, 'team' => $teamCalendar, 'register' => $team,
        ], ['saveData' => false]) ?>
    </section>
<?php else: ?>
    <?php ob_start(); ?>
        <?php if ($activeStatusLabel !== ''): ?>
            <div class="attendance-register-status-filter">
                <span class="badge badge-neutral"><?= esc($activeStatusLabel) ?></span>
                <a href="<?= esc($clearStatusUrl, 'attr') ?>">Show all statuses</a>
            </div>
        <?php endif ?>
    <?php $statusControls = ob_get_clean(); ?>
    <?= view('components/record_collection', ['collection' => $collection + [
        'navigation' => $viewTabs, 'filters' => $filterControls, 'afterToolbar' => $statusControls,
    ]], ['saveData' => false]) ?>
    <?= view('components/pager', $pager, ['saveData' => false]) ?>
<?php endif ?>
</div>
