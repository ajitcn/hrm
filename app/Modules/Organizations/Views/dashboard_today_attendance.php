<section id="today-attendance" class="card record-panel dashboard-today-attendance" aria-labelledby="today-attendance-heading">
    <?php ob_start(); ?>
    <?php if (! empty($attendanceToday['graceSettingsUrl'])): ?>
        <?= view('components/record_action', ['recordAction' => [
            'label' => 'Grace period', 'href' => $attendanceToday['graceSettingsUrl'], 'icon' => 'clock', 'quiet' => true,
        ]], ['saveData' => false]) ?>
    <?php endif ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', [
            'activeFilterCount' => $attendanceToday['filterCount'],
            'context' => $attendanceToday['statusOptions'][$attendanceToday['status']] ?? '',
        ], ['saveData' => false]) ?>
        <form method="get" action="<?= esc($attendanceToday['path'], 'attr') ?>">
            <input type="hidden" name="days" value="<?= (int) $attendanceToday['days'] ?>">
            <label>Branch
                <select name="branch">
                    <option value="">All attendance branches</option>
                    <?php foreach ($attendanceToday['branches'] as $item): ?>
                        <option value="<?= (int) $item['id'] ?>"<?= (int) $item['id'] === $attendanceToday['branch'] ? ' selected' : '' ?>><?= esc($item['name']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Attendance status
                <select name="attendance_status">
                    <option value="">All statuses</option>
                    <?php foreach ($attendanceToday['statusOptions'] as $value => $label): ?>
                        <option value="<?= esc($value, 'attr') ?>"<?= $value === $attendanceToday['status'] ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Employee
                <input type="search" name="attendance_q" maxlength="100" placeholder="Name or employee number" value="<?= esc($attendanceToday['search'], 'attr') ?>">
            </label>
            <div class="workspace-actions">
                <button type="submit">Apply filters</button>
                <?php if ($attendanceToday['filterCount'] > 0): ?><a class="button quiet" href="<?= esc($attendanceToday['clear'], 'attr') ?>">Reset</a><?php endif ?>
            </div>
        </form>
    </details>
    <?php $attendanceFilters = ob_get_clean(); ?>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Today’s attendance', 'headingId' => 'today-attendance-heading',
        'meta' => $attendanceToday['branchLabel'] . ' · ' . $attendanceToday['date'], 'icon' => 'clock',
        'controls' => $attendanceFilters,
    ]], ['saveData' => false]) ?>
    <ul class="dashboard-metrics dashboard-today-metrics" aria-label="Attendance totals by branch">
        <?php foreach ($attendanceToday['metrics'] as $metric): ?>
            <li>
                <a class="dashboard-metric" data-tone="<?= esc($metric['tone'], 'attr') ?>" href="<?= esc($metric['href'], 'attr') ?>"
                    <?= $metric['selected'] ? ' aria-current="true"' : '' ?>>
                    <strong><?= (int) $metric['count'] ?></strong>
                    <small><?= esc($metric['label']) ?></small>
                </a>
            </li>
        <?php endforeach ?>
    </ul>
    <?php if ($attendanceToday['status'] !== '' || $attendanceToday['search'] !== ''): ?>
        <div class="overview-list-filter">
            <span><?= esc($attendanceToday['statusOptions'][$attendanceToday['status']] ?? 'All statuses') ?><?php if ($attendanceToday['search'] !== ''): ?> · “<?= esc($attendanceToday['search']) ?>”<?php endif ?></span>
            <a href="<?= esc($attendanceToday['resetList'], 'attr') ?>">Clear search and status</a>
        </div>
    <?php endif ?>
    <div class="dashboard-attendance-card-heading">
        <h3>Employee attendance</h3>
        <small><?= esc($attendanceToday['collection']['meta']) ?></small>
    </div>
    <?php if ($attendanceToday['collection']['rows'] === []): ?>
        <p class="dashboard-empty">No attendance records match this selection.</p>
    <?php else: ?>
        <ul class="dashboard-attendance-cards" aria-label="Employee attendance" tabindex="0">
            <?php foreach ($attendanceToday['collection']['rows'] as $row): ?>
                <li class="dashboard-attendance-card">
                    <strong class="dashboard-attendance-name"><?= esc($row['name']) ?></strong>
                    <small><?= esc($row['branch']) ?><?php if ($row['number'] !== ''): ?> · <?= esc($row['number']) ?><?php endif ?></small>
                    <?= view('components/record_cell', ['recordCell' => $row['status']], ['saveData' => false]) ?>
                    <dl>
                        <div><dt>Tap In</dt><dd><?= esc($row['tapIn']) ?></dd></div>
                        <div><dt>Tap Out</dt><dd><?= esc($row['tapOut']) ?></dd></div>
                        <div><dt>Shift</dt><dd><?= esc($row['shift']) ?></dd></div>
                        <div><dt>Net time</dt><dd><?= esc($row['duration']) ?></dd></div>
                    </dl>
                </li>
            <?php endforeach ?>
        </ul>
    <?php endif ?>
</section>
