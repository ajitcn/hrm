<section class="card record-panel planner-day" aria-labelledby="planner-date-heading">
    <div class="planner-day-header">
        <div class="planner-day-context">
            <span class="planner-day-icon"><?= view('components/icon', ['icon' => 'calendar'], ['saveData' => false]) ?></span>
            <div>
                <h2 id="planner-date-heading"><time datetime="<?= esc($plannerDate, 'attr') ?>"><?= esc($dateLabel) ?></time></h2>
                <span class="planner-branch"><?= view('components/icon', ['icon' => 'pin'], ['saveData' => false]) ?><?= esc($branchLabel) ?></span>
            </div>
        </div>
        <nav class="workspace-actions planner-day-actions" aria-label="Change planner date">
            <?php foreach ($dateActions as $link): ?>
                <?= view('components/record_action', ['recordAction' => $link], ['saveData' => false]) ?>
            <?php endforeach ?>
        </nav>
    </div>
    <div class="wf-heading">
        <h3><?= esc($period['label']) ?></h3>
        <nav aria-label="Calendar view">
            <a href="<?= esc($weekUrl, 'attr') ?>"<?= $period['view'] === 'week' ? ' aria-current="page"' : '' ?>>Week</a>
            <a href="<?= esc($monthUrl, 'attr') ?>"<?= $period['view'] === 'month' ? ' aria-current="page"' : '' ?>>Month</a>
        </nav>
    </div>
    <nav class="wf-calendar" aria-label="Expected on-site staff by date">
        <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday): ?>
            <span><?= esc($weekday) ?></span>
        <?php endforeach ?>
        <?php foreach ($dates as $day): ?>
            <a href="<?= esc($day['href'], 'attr') ?>" data-tone="<?= esc($day['tone']) ?>" data-weekday="<?= esc($day['weekday']) ?>"
                aria-label="<?= esc($day['label'] . ($day['today'] ? ' (Today)' : ''), 'attr') ?>"<?= $day['current'] ? ' aria-current="date"' : '' ?>>
                <strong><?= esc($day['number']) ?><?= $day['today'] ? ' •' : '' ?></strong>
                <span><?= $day['scheduled'] ? esc($day['available'] . '/' . $day['scheduled']) : '—' ?></span>
                <?php if ($day['gap']): ?><small>−<?= esc((string) $day['gap']) ?></small><?php endif ?>
            </a>
        <?php endforeach ?>
    </nav>
    <div class="wf-key">
        <b>Expected on site / scheduled</b>
        <span data-tone="success">Covered</span><span data-tone="warning">Short</span>
        <span data-tone="danger">No cover</span><span data-tone="neutral">No shifts</span>
        <strong><?= (int) $shortages ?> <?= $shortages === 1 ? 'day' : 'days' ?> with gaps</strong>
    </div>
    <div class="wf-summary" data-tone="<?= esc($coverageTone) ?>">
        <strong><?= esc($coverage['available'] . ' / ' . $coverage['scheduled']) ?> expected on site</strong>
        <span><?= esc($dateLabel) ?> · <?= esc($branchLabel) ?> · <?= esc($departments[$department] ?? 'All departments') ?></span>
        <?php if ($coverage['gap']): ?>
            <a href="<?= esc($gapUrl, 'attr') ?>">Short by <?= esc((string) $coverage['gap']) ?> · View employees →</a>
        <?php else: ?>
            <b><?= $coverage['scheduled'] ? 'No known shortage' : 'No shifts scheduled' ?></b>
        <?php endif ?>
        <?php if ($plannerBranch || $department !== ''): ?><a href="<?= esc($clearUrl, 'attr') ?>">Clear team filters</a><?php endif ?>
    </div>
    <?php if ($limitedCoverage): ?><p class="wf-note">Partial visibility. Attendance, leave, remote work or field duty may be missing for some branches.</p><?php endif ?>
    <div class="wf-groups">
        <?php foreach ($breakdowns as $group): ?>
            <section>
                <h3><?= esc($group['heading']) ?><small>On site / scheduled</small></h3>
                <?php if (! $group['teams']): ?><p>No active employees on this date.</p><?php endif ?>
                <?php foreach ($group['teams'] as $team): ?>
                    <a href="<?= esc($team['href'], 'attr') ?>" data-tone="<?= esc($team['tone']) ?>">
                        <span><?= esc($team['name']) ?></span>
                        <progress max="100" value="<?= (int) $team['percent'] ?>" aria-label="On-site coverage"></progress>
                        <strong><?= esc($team['available'] . ' / ' . $team['scheduled']) ?></strong>
                        <b><?= $team['gap'] ? esc($team['gap'] . ' short') : ($team['scheduled'] ? 'Covered' : 'No shifts') ?></b>
                    </a>
                <?php endforeach ?>
            </section>
        <?php endforeach ?>
    </div>
    <p class="wf-note">Coverage starts with scheduled shifts and subtracts approved leave, remote work, field duty and recorded absence. Half days count as 0.5. Tap Ins show attendance separately. Select a count to filter the employee list.</p>
    <nav class="planner-totals" aria-label="Filter employee schedule by status">
        <?php foreach ($tiles as $tile): ?>
            <a data-planner-tone="<?= esc($tile['tone'], 'attr') ?>" href="<?= esc($tile['href'], 'attr') ?>"<?= $tile['current'] ? ' aria-current="true"' : '' ?>>
                <?= view('components/icon', ['icon' => $tile['icon']], ['saveData' => false]) ?>
                <span><?= esc($tile['label']) ?></span>
                <strong><?= (int) $tile['count'] ?></strong>
            </a>
        <?php endforeach ?>
    </nav>
    <?php if (isset($taskCollection) || isset($dutyCollection)): ?>
        <nav class="planner-agenda-links" aria-label="Planner sections">
            <a href="#planner-schedule">Employee schedule</a>
            <?php if (isset($taskCollection)): ?><a href="#planner-tasks">Tasks due</a><?php endif ?>
            <?php if (isset($dutyCollection)): ?><a href="#planner-duties">Field duties</a><?php endif ?>
        </nav>
    <?php endif ?>
</section>
<?php ob_start(); ?>
    <details class="filter-panel">
        <?= view('components/filter_summary', ['activeFilterCount' => $activeFilterCount, 'context' => ''], ['saveData' => false]) ?>
        <form method="get" action="<?= esc(site_url($action), 'attr') ?>" aria-label="Filter work planner">
            <input type="hidden" name="view" value="<?= esc($period['view']) ?>">
            <label><?= esc(workspace_text('Date')) ?><input type="text" data-date-picker="date" name="date" value="<?= esc($plannerDate, 'attr') ?>" required></label>
            <label><?= esc(workspace_text('Branch')) ?>
                <select name="branch">
                    <option value="">All active branches</option>
                    <?php foreach ($plannerBranches as $branch): ?>
                        <option value="<?= (int) $branch['id'] ?>"<?= $plannerBranch === (int) $branch['id'] ? ' selected' : '' ?>><?= esc($branch['name']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Department
                <select name="department">
                    <option value="">All departments</option>
                    <?php foreach ($departments as $key => $name): ?>
                        <option value="<?= esc((string) $key, 'attr') ?>"<?= $department === (string) $key ? ' selected' : '' ?>><?= esc($name) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Employee name<input type="search" maxlength="120" name="q" value="<?= esc($filters['q'], 'attr') ?>"></label>
            <label>Schedule status
                <select name="status">
                    <option value="">All statuses</option>
                    <?php foreach ($statusOptions as $value => $label): ?>
                        <option value="<?= esc($value, 'attr') ?>"<?= $filters['status'] === $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <div class="workspace-actions">
                <button type="submit"><?= esc(workspace_text('Apply filters')) ?></button>
                <?php if ($activeFilterCount > 0): ?><a class="button quiet" href="<?= esc(site_url($action), 'attr') ?>">Reset</a><?php endif ?>
            </div>
        </form>
    </details>
<?php $scheduleFilters = ob_get_clean(); ?>
<div id="planner-schedule" class="planner-section">
    <?= view('components/record_collection', ['collection' => $scheduleCollection + ['filters' => $scheduleFilters]], ['saveData' => false]) ?>
    <?= view('components/pager', $pager, ['saveData' => false]) ?>
</div>
<?php if (isset($taskCollection)): ?>
    <div id="planner-tasks" class="planner-section">
        <?= view('components/record_collection', ['collection' => $taskCollection], ['saveData' => false]) ?>
    </div>
<?php endif ?>
<?php if (isset($dutyCollection)): ?>
    <div id="planner-duties" class="planner-section">
        <?= view('components/record_collection', ['collection' => $dutyCollection], ['saveData' => false]) ?>
    </div>
<?php endif ?>
