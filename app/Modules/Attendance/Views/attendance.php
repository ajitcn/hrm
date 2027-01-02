<?= $this->extend('workspace_shell') ?>
<?= $this->section('page_title') ?><?= esc(lang('Workspace.attendance')) ?><?= $this->endSection() ?>
<?= $this->section('page_description') ?><?= esc($subtitle) ?><?= $this->endSection() ?>
<?= $this->section('page_actions') ?>
    <?= view('components/record_action', ['recordAction' => [
        'label' => 'Attendance history', 'href' => site_url('my-attendance/history'), 'icon' => 'calendar', 'quiet' => true,
    ]], ['saveData' => false]) ?>
<?= $this->endSection() ?>
<?= $this->section('workspace') ?>
<?php foreach ($correctionAlerts ?? [] as $alert): ?>
    <?= view('components/correction_alert', $alert, ['saveData' => false]) ?>
<?php endforeach ?>
<?php if ($message = session()->getFlashdata('attendance_error')): ?>
    <p class="feedback error" role="alert"><?= esc($message) ?></p>
<?php endif ?>
<?php if ($message = session()->getFlashdata('attendance_notice')): ?>
    <p class="feedback" role="status"><?= esc($message) ?></p>
<?php endif ?>

<div class="employee-attendance-dashboard">
    <section class="card record-panel attendance-clock" aria-labelledby="session-heading" data-session-state="<?= $missedCheckout !== null ? 'missed' : ($sessionId === null ? 'closed' : 'open') ?>">
        <?php ob_start(); ?>
            <span class="badge self-dashboard-status" data-tone="<?= esc($clockTone, 'attr') ?>">
                <?= esc($status) ?>
            </span>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => lang('Workspace.workSession'), 'headingId' => 'session-heading', 'meta' => $today,
            'icon' => 'clock', 'controls' => ob_get_clean(),
        ]], ['saveData' => false]) ?>
        <?php $punchSummary = view('App\Modules\Attendance\Views\attendance_punch_summary', ['punches' => $punches], ['saveData' => false]); ?>
        <div class="attendance-clock-body">
            <div class="attendance-clock-controls">
                <?php if ($sessionId === null): ?>
                    <?php if (! empty($previousCheckoutReview)): ?>
                        <p class="attendance-clock-hint">
                            <a href="<?= esc($previousCheckoutReview['href'], 'attr') ?>">Tap Out correction for <?= esc($previousCheckoutReview['date']) ?></a>
                            is awaiting HR review. You can Tap In for today.
                        </p>
                    <?php endif ?>
                    <?= form_open('attendance/in', [
                        'class' => 'stack attendance-session-form', 'data-attendance-location' => $homeRadius ?? '',
                        'data-personal-location-required' => empty($personalLocationRequired) ? '' : '1',
                    ], ['request_key' => $key]) ?>
                        <?php if (count($workBranches ?? []) > 1): ?>
                            <label for="attendance-work-branch"><?= esc(workspace_text('Work branch')) ?><select id="attendance-work-branch" name="work_branch_id"<?= ! empty($personalLocationRequired) || ! empty($hasBranchLocationRules) ? ' aria-describedby="attendance-location-guidance"' : '' ?>>
                                <?php foreach ($workBranches as $id => $name): ?>
                                    <option value="<?= (int) $id ?>" data-attendance-radius="<?= esc($workBranchRadii[$id] ?? '', 'attr') ?>">
                                        <?= esc($name) ?>
                                    </option>
                                <?php endforeach ?>
                            </select></label>
                        <?php endif ?>
                        <?= $punchSummary ?>
                        <button class="attendance-session-submit" type="submit" data-clock-action="in">
                            <?= view('components/icon', ['icon' => 'clock'], ['saveData' => false]) ?>
                            <?= esc(lang('Workspace.tapIn')) ?>
                        </button>
                        <?php if (! empty($personalLocationRequired)): ?>
                            <p class="attendance-clock-hint" id="attendance-location-guidance">Location required. Tap in from an approved location or within your work branch’s radius.</p>
                        <?php elseif (! empty($hasBranchLocationRules)): ?>
                            <p class="attendance-clock-hint" id="attendance-location-guidance" data-attendance-branch-hint aria-live="polite"><?php if ($homeRadius !== ''): ?>Location required within <?= esc($homeRadius) ?> km of the selected branch.<?php else: ?>This branch does not require a location check.<?php endif ?></p>
                        <?php endif ?>
                        <p class="attendance-clock-hint" data-attendance-location-status role="status" hidden></p>
                    <?= form_close() ?>
                <?php elseif ($missedCheckout !== null): ?>
                    <p class="attendance-session-start">
                        Started <time datetime="<?= esc($sessionStart['instant'], 'attr') ?>"><?= esc($sessionStart['label']) ?></time>
                    </p>
                    <?php if (! empty($missedCheckout['pending'])): ?>
                        <p class="attendance-clock-hint">HR is reviewing the requested end time for <?= esc($missedCheckout['date']) ?>.</p>
                    <?php else: ?>
                        <p class="attendance-clock-hint">Enter your actual finishing time for <?= esc($missedCheckout['date']) ?> for HR approval.</p>
                    <?php endif ?>
                    <?= $punchSummary ?>
                    <?= view('components/record_action', ['recordAction' => $missedCheckout['action']], ['saveData' => false]) ?>
                <?php else: ?>
                    <?= form_open('attendance/out', [
                        'class' => 'stack attendance-session-form', 'data-attendance-location' => $tapOutRadius ?? '',
                        'data-personal-location-required' => empty($personalLocationRequired) ? '' : '1',
                    ], ['request_key' => $key, 'session_id' => $sessionId]) ?>
                        <p class="attendance-session-start">
                            Started <time datetime="<?= esc($sessionStart['instant'], 'attr') ?>"><?= esc($sessionStart['timeLabel']) ?></time>
                        </p>
                        <?= $punchSummary ?>
                        <button class="attendance-session-submit" type="submit" data-clock-action="out">
                            <?= view('components/icon', ['icon' => 'exit'], ['saveData' => false]) ?>
                            <?= esc(lang('Workspace.tapOut')) ?>
                        </button>
                        <p class="attendance-clock-hint" data-attendance-location-status role="status" hidden></p>
                        <?php if (! empty($personalLocationRequired)): ?>
                            <p class="attendance-clock-hint">Location required. Tap out from an approved location or within your work branch’s radius.</p>
                        <?php elseif (! empty($tapOutRadius)): ?>
                            <p class="attendance-clock-hint">Location required within <?= esc($tapOutRadius) ?> km of your work branch.</p>
                        <?php endif ?>
                        <?php if (! empty($personalLocationRequired) || ! empty($tapOutRadius)): ?>
                            <a class="attendance-clock-help" href="<?= esc(site_url('my-attendance/corrections'), 'attr') ?>">Can’t tap out? Request a correction</a>
                        <?php endif ?>
                        <?php if ($breakStarted !== null): ?>
                            <p class="attendance-clock-hint">Tap Out also closes the break recorded at <?= esc($breakStarted) ?>.</p>
                        <?php endif ?>
                        <details class="attendance-checkout-notes">
                            <summary><?= empty($taskUpdateOptions) ? 'Add work summary (optional)' : 'Add work summary or link tasks (optional)' ?></summary>
                            <label><?= esc(lang('Workspace.workSummary')) ?><textarea name="report" rows="3" maxlength="2000"></textarea></label>
                            <?php if (! empty($taskUpdateOptions)): ?>
                                <fieldset class="org-permissions">
                                    <legend>Task updates to link</legend>
                                    <?php foreach ($taskUpdateOptions as $update): ?>
                                        <label><input type="checkbox" name="task_update_ids[]" value="<?= (int) $update['id'] ?>"><?= esc($update['label']) ?></label>
                                    <?php endforeach ?>
                                </fieldset>
                            <?php endif ?>
                            <?php if (! empty($canOpenTasks)): ?>
                                <a href="<?= esc(site_url('my-tasks'), 'attr') ?>"><?= esc(workspace_text('My tasks')) ?></a>
                            <?php endif ?>
                        </details>
                    <?= form_close() ?>
                <?php endif ?>
            </div>
            <section class="self-dashboard-schedule" aria-labelledby="shift-heading">
                <div class="self-dashboard-shift">
                    <span class="self-dashboard-icon" data-tone="blue"><?= view('components/icon', ['icon' => 'calendar'], ['saveData' => false]) ?></span>
                    <div><h3 id="shift-heading">Today's shift</h3>
                        <strong><?= esc($shift === 'Unassigned' ? 'Shift unassigned' : $shift) ?></strong>
                        <?php if ($shiftHours !== ''): ?><small><?= esc($shiftHours) ?></small><?php endif ?>
                    </div>
                    <?php if (isset($dayStatus) && $dayStatus['label'] !== $status): ?>
                        <span class="badge self-dashboard-status" data-tone="<?= esc($dayStatus['tone'], 'attr') ?>"><?= esc($dayStatus['label']) ?></span>
                    <?php elseif ($dayOff): ?>
                        <span class="badge self-dashboard-status" data-tone="violet">Scheduled weekly off</span>
                    <?php endif ?>
                </div>
                <dl class="attendance-dashboard-facts attendance-today-totals">
                    <div class="attendance-worked">
                        <dt>Worked today</dt>
                        <dd><?= esc($workedToday) ?>
                            <?php if ($sessionId !== null): ?><small>As of <?= esc($asOf) ?></small><?php endif ?>
                        </dd>
                    </div>
                </dl>
                <?php foreach ($dayStatus['notes'] ?? [] as $note): ?><p class="muted self-dashboard-note"><?= esc($note) ?></p><?php endforeach ?>
            </section>
        </div>
    </section>

    <?php if (! empty($attendanceAlerts) || ! empty($personalMilestones) || ! empty($documentReminderCount) || ! empty($emergencyReports)): ?>
        <section class="card record-panel self-dashboard-alerts" aria-labelledby="reminders-heading">
            <?= view('components/record_toolbar', ['toolbar' => [
                'heading' => 'Reminders', 'headingId' => 'reminders-heading',
            ]], ['saveData' => false]) ?>
            <ul class="history self-dashboard-reminders">
                <?php foreach ($emergencyReports ?? [] as $item): ?>
                    <li>
                        <span class="badge self-dashboard-status" data-tone="<?= $item['late'] ? 'rose' : 'amber' ?>"><?= $item['late'] ? 'Overdue' : 'Due' ?></span>
                        <span><strong>Outstanding work report</strong> · <?= esc(display_date($item['date'])) ?> · <?= esc($item['due']) ?></span>
                        <?= view('components/record_action', ['recordAction' => ['label' => 'Submit work report', 'href' => '#emergency-report-' . $item['sessionId'],
                            'editor' => true, 'quiet' => true, 'compact' => true]], ['saveData' => false]) ?>
                    </li>
                <?php endforeach ?>
                <?php foreach ($attendanceAlerts ?? [] as $alert): ?>
                    <li><?= view('components/icon', ['icon' => 'clock'], ['saveData' => false]) ?><span><?= esc($alert['label']) ?></span></li>
                <?php endforeach ?>
                <?php if (! empty($documentReminderCount)): ?>
                    <li><?= view('components/icon', ['icon' => 'file'], ['saveData' => false]) ?>
                        <a href="<?= esc(site_url('my-profile') . '#my-documents', 'attr') ?>">
                            <?= (int) $documentReminderCount ?> expiring or expired <?= $documentReminderCount === 1 ? 'document' : 'documents' ?>
                        </a>
                    </li>
                <?php endif ?>
                <?php foreach ($personalMilestones ?? [] as $milestone): ?>
                    <li><?= view('components/icon', ['icon' => 'people'], ['saveData' => false]) ?><a href="<?= esc(site_url('my-recognition'), 'attr') ?>"><?= esc($milestone) ?></a></li>
                <?php endforeach ?>
            </ul>
            <?php foreach ($emergencyReports ?? [] as $item): ?>
                <section class="card org-editor" id="emergency-report-<?= $item['sessionId'] ?>" data-record-editor tabindex="-1">
                    <h2><?= esc(workspace_text('Submit outstanding work report')) ?></h2>
                    <p><?= esc(display_date($item['date'])) ?></p>
                    <?= form_open('attendance/emergency/report', ['class' => 'stack'], ['request_key' => $key, 'session_id' => (string) $item['sessionId']]) ?>
                        <label><?= esc(workspace_text('Work summary')) ?><textarea name="report" rows="3" minlength="3" maxlength="2000" required></textarea></label>
                        <div><button type="submit"><?= esc(workspace_text('Save work report')) ?></button></div>
                    <?= form_close() ?>
                </section>
            <?php endforeach ?>
        </section>
    <?php endif ?>

    <?php if (isset($leaveBalances, $leaveSummary)): ?>
        <?= view('App\Modules\Attendance\Views\attendance_leave_summary', [
            'balances' => $leaveBalances, 'requests' => $leaveSummary,
        ], ['saveData' => false]) ?>
    <?php endif ?>

    <div class="self-dashboard-column">
        <section class="card record-panel attendance-activity" aria-labelledby="today-heading">
            <?= view('components/record_toolbar', ['toolbar' => [
                'heading' => lang('Workspace.activity'), 'headingId' => 'today-heading', 'meta' => $sessionId === null ? 'Updated at ' . $asOf : null,
                'controls' => view('components/record_action', ['recordAction' => [
                    'label' => 'Attendance corrections', 'href' => site_url('my-attendance/corrections'), 'quiet' => true, 'compact' => true,
                ]], ['saveData' => false]),
            ]], ['saveData' => false]) ?>
            <?php if ($timeline === []): ?>
                <p class="empty-state"><?= esc(workspace_text('No sessions started today.')) ?></p>
            <?php else: ?>
                <ol class="attendance-timeline">
                    <?php foreach ($timeline as $event): ?>
                        <li data-tone="<?= esc($event['tone'], 'attr') ?>">
                            <strong><?= esc($event['name']) ?></strong><time datetime="<?= esc($event['instant'], 'attr') ?>"><?= esc($event['timeLabel']) ?></time>
                        </li>
                    <?php endforeach ?>
                </ol>
            <?php endif ?>
            <dl class="self-dashboard-metrics">
                <?php foreach ($metrics as $metric): ?>
                    <div data-tone="<?= esc($metric['tone'], 'attr') ?>">
                        <dt><?= view('components/icon', ['icon' => $metric['icon']], ['saveData' => false]) ?><?= esc($metric['label']) ?></dt>
                        <dd><?= esc($metric['value']) ?>
                            <?php if (isset($metric['detail'])): ?><small><?= esc($metric['detail']) ?></small><?php endif ?>
                        </dd>
                    </div>
                <?php endforeach ?>
            </dl>
        </section>

        <section class="card record-panel self-dashboard-recent" aria-labelledby="recent-heading">
            <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Recent sessions', 'headingId' => 'recent-heading']], ['saveData' => false]) ?>
            <?php if ($recentSessions === []): ?>
                <p class="empty-state"><?= esc(workspace_text('Your recorded work sessions will appear here.')) ?></p>
            <?php else: ?>
                <ul class="history self-dashboard-sessions">
                    <?php foreach ($recentSessions as $session): ?>
                        <li>
                            <dl class="attendance-dashboard-facts self-dashboard-session-times">
                                <div data-clock-action="in">
                                    <dt><?= esc($session['start']['name']) ?></dt>
                                    <dd><time datetime="<?= esc($session['start']['instant'], 'attr') ?>"><?= esc($session['start']['label']) ?></time></dd>
                                </div>
                                <?php if ($session['end'] !== null): ?>
                                    <div data-clock-action="out">
                                        <dt><?= esc($session['end']['name']) ?></dt>
                                        <dd><time datetime="<?= esc($session['end']['instant'], 'attr') ?>"><?= esc($session['end']['label']) ?></time></dd>
                                    </div>
                                <?php else: ?>
                                    <div><dt>Session status</dt><dd><?= esc($session['unfinishedLabel']) ?></dd></div>
                                <?php endif ?>
                            </dl>
                            <?php if ($session['workBranch'] !== null): ?><span class="muted">Work branch · <?= esc($session['workBranch']) ?></span><?php endif ?>
                            <?php if ($session['report'] !== null && $session['report'] !== ''): ?>
                                <details>
                                    <summary><?= esc(workspace_text('Work summary')) ?></summary>
                                    <p class="attendance-work-report"><?= esc($session['report']) ?></p>
                                    <?= view('App\Modules\Work\Views\report_updates', ['updates' => $workReportTasks[$session['id']] ?? []], ['saveData' => false]) ?>
                                </details>
                            <?php endif ?>
                        </li>
                    <?php endforeach ?>
                </ul>
            <?php endif ?>
        </section>
    </div>

    <div class="self-dashboard-column">
        <nav class="card record-panel self-dashboard-shortcuts" aria-labelledby="shortcuts-heading">
            <?= view('components/record_toolbar', ['toolbar' => [
                'heading' => 'Quick links', 'headingId' => 'shortcuts-heading',
            ]], ['saveData' => false]) ?>
            <?php foreach ($shortcuts as $shortcut): ?>
                <a href="<?= esc($shortcut['url'], 'attr') ?>">
                    <span class="self-dashboard-icon" data-tone="<?= esc($shortcut['tone'], 'attr') ?>">
                        <?= view('components/icon', ['icon' => $shortcut['icon']], ['saveData' => false]) ?>
                    </span>
                    <span><?= esc($shortcut['label']) ?></span>
                    <?= view('components/icon', ['icon' => 'chevron'], ['saveData' => false]) ?>
                </a>
            <?php endforeach ?>
        </nav>
        <section class="card record-panel self-dashboard-profile" aria-labelledby="profile-heading">
            <?= view('components/record_toolbar', ['toolbar' => [
                'heading' => 'My profile', 'headingId' => 'profile-heading',
                'controls' => view('components/record_action', ['recordAction' => [
                    'label' => 'Open profile', 'href' => site_url('my-profile'), 'quiet' => true, 'compact' => true,
                ]], ['saveData' => false]),
            ]], ['saveData' => false]) ?>
            <div class="self-dashboard-identity">
                <img src="<?= esc($photoUrl, 'attr') ?>" alt="" width="48" height="48">
                <div><strong><?= esc($employeeName) ?></strong>
                    <?php if ($designation !== null): ?><small><?= esc($designation) ?></small><?php endif ?>
                </div>
            </div>
            <?php if ($employmentFacts !== []): ?>
                <dl class="attendance-dashboard-facts">
                    <?php foreach ($employmentFacts as $label => $value): ?>
                        <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
                    <?php endforeach ?>
                </dl>
            <?php endif ?>
        </section>
    </div>
</div>
<?= $this->endSection() ?>
