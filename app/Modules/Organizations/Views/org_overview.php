<?php if (! empty($dashboard['approvals']['correctionCount'])): ?>
    <?= view('components/correction_alert', [
        'count' => $dashboard['approvals']['correctionCount'],
        'label' => 'Pending attendance corrections',
        'href' => $dashboard['approvals']['correctionUrl'],
    ], ['saveData' => false]) ?>
<?php endif ?>
<div class="org-overview org-dashboard">
    <section class="card record-panel dashboard-snapshot">
        <?php ob_start(); ?>
        <?php if ($dashboard['filters']['canSelectPeriod']): ?>
            <nav class="dashboard-period" aria-label="Chart period">
                <?php foreach ($dashboard['filters']['periodLinks'] as $days => $url): ?>
                    <a href="<?= esc($url, 'attr') ?>"<?= $days === $dashboard['filters']['days'] ? ' aria-current="page"' : '' ?>>
                        <?= (int) $days ?> days
                    </a>
                <?php endforeach ?>
            </nav>
        <?php endif ?>
        <?php if ($dashboard['filters']['branches'] !== []): ?>
            <details class="filter-panel">
                <?= view('components/filter_summary', [
                    'activeFilterCount' => $dashboard['filters']['count'],
                    'context' => '',
                ], ['saveData' => false]) ?>
                <form method="get" action="<?= esc($dashboard['filters']['path'], 'attr') ?>">
                    <?php foreach ($dashboard['filters']['listFilters'] as $name => $value): ?>
                        <input type="hidden" name="<?= esc($name, 'attr') ?>" value="<?= esc($value, 'attr') ?>">
                    <?php endforeach ?>
                    <label>Branch
                        <select name="branch">
                            <option value="">All accessible branches</option>
                            <?php foreach ($dashboard['filters']['branches'] as $item): ?>
                                <option value="<?= (int) $item['id'] ?>"<?= (int) $item['id'] === $dashboard['filters']['branch'] ? ' selected' : '' ?>><?= esc($item['name']) ?></option>
                            <?php endforeach ?>
                        </select>
                    </label>
                    <?php if ($dashboard['filters']['canSelectPeriod']): ?>
                        <label>Chart period
                            <select name="days">
                                <?php foreach ($dashboard['filters']['periods'] as $days): ?>
                                    <option value="<?= $days ?>"<?= $days === $dashboard['filters']['days'] ? ' selected' : '' ?>>Last <?= $days ?> days</option>
                                <?php endforeach ?>
                            </select>
                        </label>
                    <?php endif ?>
                    <div class="inline-actions">
                        <button class="compact" type="submit">Apply filters</button>
                        <?php if ($dashboard['filters']['count'] > 0): ?><a class="button quiet" href="<?= esc($dashboard['filters']['path'], 'attr') ?>">Reset</a><?php endif ?>
                    </div>
                </form>
            </details>
        <?php endif ?>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => $dashboard['filters']['today'], 'meta' => $dashboard['filters']['context'], 'controls' => ob_get_clean(),
        ]], ['saveData' => false]) ?>
        <?php if ($dashboard['metrics'] === []): ?>
            <p class="empty-state">No overview metrics are available for this selection.</p>
        <?php else: ?>
            <ul class="dashboard-metrics">
                <?php foreach ($dashboard['metrics'] as $metric): ?>
                    <li>
                        <a class="dashboard-metric" data-tone="<?= esc($metric['tone'], 'attr') ?>" href="<?= esc($metric['href'], 'attr') ?>">
                            <span class="dashboard-metric-icon">
                                <?= view('components/icon', ['icon' => $metric['icon']], ['saveData' => false]) ?>
                            </span>
                            <small><?= esc($metric['label']) ?></small>
                            <strong><?= esc(number_format($metric['count'])) ?></strong>
                            <span class="dashboard-metric-context"><?= esc($metric['context']) ?></span>
                        </a>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </section>

    <nav class="overview-jumps" aria-label="Dashboard sections">
        <?php if ($dashboard['todayAttendance'] !== null): ?>
            <a href="#today-attendance">Today’s attendance</a>
            <a href="#branch-attendance">By branch</a>
        <?php endif ?>
        <?php if ($dashboard['attendance'] !== null || $dashboard['leave'] !== null || $dashboard['workforce'] !== null || $dashboard['approvals'] !== null): ?>
            <a href="#overview-charts">Charts</a>
        <?php endif ?>
        <?php if ($dashboard['calendar'] !== null): ?><a href="#overview-calendar">Holidays &amp; events</a><?php endif ?>
        <?php if ($dashboard['payroll'] !== null): ?><a href="#overview-payroll">Final payroll</a><?php endif ?>
        <?php if ($groups !== []): ?><a href="#overview-modules">All shortcuts</a><?php endif ?>
    </nav>

    <?php if ($dashboard['daily']['hasIssues'] ?? false): ?>
        <a class="dashboard-alert" href="#branch-attendance">
            <?= view('components/icon', ['icon' => 'clock'], ['saveData' => false]) ?>
            <strong>Attendance follow-up · Snapshots</strong>
            <span><?= $dashboard['daily']['exceptions']['waiting'] ?> awaiting Tap In</span>
            <span><?= $dashboard['daily']['exceptions']['absent'] ?> absent</span>
            <span><?= $dashboard['daily']['exceptions']['checkout'] ?> missing Tap Out</span>
            <small>Coverage · <?= $dashboard['daily']['snapshotCount'] ?> of <?= $dashboard['daily']['branchCount'] ?> branches</small>
            <?= view('components/icon', ['icon' => 'arrow'], ['saveData' => false]) ?>
        </a>
    <?php endif ?>

    <?php if ($dashboard['todayAttendance'] !== null): ?>
        <div class="dashboard-grid dashboard-attendance-grid">
            <?= view('App\Modules\Organizations\Views\dashboard_today_attendance', [
                'attendanceToday' => $dashboard['todayAttendance'],
            ], ['saveData' => false]) ?>
            <?= view('App\Modules\Organizations\Views\dashboard_attendance', [
                'daily' => $dashboard['daily'],
                'reports' => site_url($base . '/reports') . '?' . http_build_query([
                    'report' => 'attendance', 'branch' => $dashboard['filters']['branch'],
                ]),
            ], ['saveData' => false]) ?>
        </div>
    <?php endif ?>

    <?php if ($dashboard['deductionPlans'] !== []): ?>
        <?= view('components/record_collection', ['collection' => $dashboard['deductionPlans']['collection']], ['saveData' => false]) ?>
        <?php foreach ($dashboard['deductionPlans']['editors'] as $plan): ?>
            <?= view('App\Modules\Employees\Views\deduction_closure_editor', [
                'plan' => $plan,
                'path' => $plan['path'],
                'returnFields' => ['return_to' => 'dashboard', 'branch' => (string) $dashboard['filters']['branch'], 'days' => (string) $dashboard['filters']['days']],
            ], ['saveData' => false]) ?>
        <?php endforeach ?>
    <?php endif ?>

    <?php if ($dashboard['attendance'] !== null || $dashboard['leave'] !== null || $dashboard['workforce'] !== null || $dashboard['approvals'] !== null): ?>
        <div class="dashboard-grid" id="overview-charts" tabindex="-1">
            <?php if ($dashboard['attendance'] !== null): ?>
                <?= view('App\Modules\Organizations\Views\dashboard_trend', ['chart' => $dashboard['attendance']], ['saveData' => false]) ?>
            <?php endif ?>
            <?php if ($dashboard['workforce'] !== null): ?>
                <?= view('App\Modules\Organizations\Views\dashboard_breakdown', [
                    'chart' => $dashboard['workforce'], 'heading' => 'Headcount by department', 'meta' => 'Share of active employees',
                    'action' => 'Employee directory', 'empty' => 'No active employee records in this selection.', 'tone' => 'workforce',
                ], ['saveData' => false]) ?>
            <?php endif ?>
            <?php if ($dashboard['leave'] !== null): ?>
                <?= view('App\Modules\Organizations\Views\dashboard_trend', ['chart' => $dashboard['leave']], ['saveData' => false]) ?>
            <?php endif ?>
            <?php if ($dashboard['approvals'] !== null): ?>
                <?= view('App\Modules\Organizations\Views\dashboard_breakdown', [
                    'chart' => $dashboard['approvals'], 'heading' => 'Awaiting my review', 'meta' => 'Across your approval scope',
                    'action' => 'Approvals inbox', 'empty' => 'No requests are waiting for your review.', 'tone' => 'approvals',
                ], ['saveData' => false]) ?>
            <?php endif ?>
        </div>
    <?php endif ?>

    <?php if ($dashboard['calendar'] !== null): ?>
        <?= view('App\Modules\Organizations\Views\dashboard_calendar', [
            'calendar' => $dashboard['calendar'],
        ], ['saveData' => false]) ?>
    <?php endif ?>

    <?php if ($dashboard['payroll'] !== null): ?>
        <section class="card record-panel dashboard-payroll" id="overview-payroll" tabindex="-1">
            <?= view('components/record_toolbar', ['toolbar' => [
                'heading' => 'Final payroll', 'meta' => $dashboard['payroll']['period'],
                'controls' => view('components/record_action', ['recordAction' => [
                    'label' => 'Open payroll', 'href' => $dashboard['payroll']['href'], 'quiet' => true,
                ]], ['saveData' => false]),
            ]], ['saveData' => false]) ?>
            <span class="badge badge-neutral"><?= esc($dashboard['payroll']['status']) ?></span>
        </section>
    <?php endif ?>

    <?php if ($groups !== []): ?>
        <div class="org-overview-groups" id="overview-modules" tabindex="-1">
            <?php foreach ($groups as $heading => $modules): ?>
                <section class="org-overview-group">
                    <h2><?= esc($heading) ?></h2>
                    <ul>
                        <?php foreach ($modules as $module): ?>
                            <li>
                                <a class="org-overview-module" href="<?= esc($module['url'], 'attr') ?>">
                                    <span class="org-overview-icon"><?= view('components/icon', ['icon' => $module['icon']], ['saveData' => false]) ?></span>
                                    <span><strong><?= esc($module['label']) ?></strong><small><?= esc($module['description']) ?></small></span>
                                    <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
                                </a>
                            </li>
                        <?php endforeach ?>
                    </ul>
                </section>
            <?php endforeach ?>
        </div>
    <?php endif ?>
</div>
