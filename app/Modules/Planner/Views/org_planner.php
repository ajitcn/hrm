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
    <nav class="planner-week" aria-label="Dates in the selected week">
        <?php foreach ($week as $day): ?>
            <a href="<?= esc($day['href'], 'attr') ?>" aria-label="<?= esc($day['label'] . ($day['today'] ? ' (Today)' : ''), 'attr') ?>"<?= $day['current'] ? ' aria-current="date"' : '' ?><?= $day['today'] ? ' data-planner-today' : '' ?>>
                <span><?= esc($day['day']) ?></span><strong><?= esc($day['number']) ?></strong>
            </a>
        <?php endforeach ?>
    </nav>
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
            <label><?= esc(workspace_text('Date')) ?><input type="text" data-date-picker="date" name="date" value="<?= esc($plannerDate, 'attr') ?>" required></label>
            <label><?= esc(workspace_text('Branch')) ?>
                <select name="branch">
                    <option value="">All active branches</option>
                    <?php foreach ($plannerBranches as $branch): ?>
                        <option value="<?= (int) $branch['id'] ?>"<?= $plannerBranch === (int) $branch['id'] ? ' selected' : '' ?>><?= esc($branch['name']) ?></option>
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
