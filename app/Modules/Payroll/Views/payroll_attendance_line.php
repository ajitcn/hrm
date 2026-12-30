<?php if (isset($runNavigation)): ?>
    <?= view('App\Modules\Payroll\Views\payroll_run_navigation', ['runNavigation' => $runNavigation], ['saveData' => false]) ?>
<?php endif ?>
<section class="card record-panel">
    <?php ob_start(); ?>
        <?= view('components/record_cell', ['recordCell' => $line['status']], ['saveData' => false]) ?>
        <a class="button quiet" href="<?= esc($line['back'], 'attr') ?>">Back to worksheet</a>
        <a class="button quiet" href="<?= esc($line['source'], 'attr') ?>">Branch evidence</a>
        <?php foreach (array_slice($line['actions'], 1) as $action): ?>
            <?= view('components/record_action', ['recordAction' => $action + ['quiet' => true]], ['saveData' => false]) ?>
        <?php endforeach ?>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => $line['branch'], 'meta' => $line['joined'] === null ? '' : 'Recorded joining date ' . display_date($line['joined']),
        'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
    <?php if ($line['checks'] !== []): ?><p class="muted"><?= esc(implode(' · ', $line['checks'])) ?></p><?php endif ?>
    <?php if ($line['excluded']): ?><p>This employee record is marked for exclusion from this payroll period.</p><?php endif ?>
    <?php foreach ($line['hoursIssues'] as $issue): ?>
        <p class="feedback error"><?= esc($issue) ?> before submitting payroll.</p>
    <?php endforeach ?>
    <?php if ($line['comparison'] !== [] && ! $line['excluded']): ?>
        <dl class="attendance-dashboard-facts">
            <?php foreach ($line['comparison'] as $label => $duration): ?>
                <div><dt><?= esc($label) ?></dt><dd><?= esc($duration) ?></dd></div>
            <?php endforeach ?>
        </dl>
        <p class="muted">Reviewed working days only. Shortfalls affect day classifications. Extra hours need separate overtime approval.</p>
    <?php endif ?>
    <?php if ($line['totals'] !== []): ?>
        <dl class="attendance-dashboard-facts">
            <?php foreach ($line['totals'] as $label => $days): ?><div><dt><?= esc($label) ?></dt><dd><?= esc($days) ?></dd></div><?php endforeach ?>
        </dl>
    <?php endif ?>
</section>

<?php if ($line['totals'] !== [] && ! $line['excluded']): ?>
    <section class="card record-panel">
        <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Recorded day classifications']], ['saveData' => false]) ?>
        <dl class="attendance-dashboard-facts">
            <?php foreach ($line['calendar'] as $day): ?>
                <div><dt><?= esc($day['label']) ?></dt><dd><?= esc($day['status']) ?></dd>
                    <?php if ($day['hoursLabel'] !== null && $day['code'] !== 'outside'): ?><dd class="muted"><?= esc($day['hoursLabel']) ?></dd><?php endif ?>
                </div>
            <?php endforeach ?>
        </dl>
    </section>
<?php endif ?>
<?php if ($line['history'] !== []): ?>
    <section class="card record-panel">
        <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Line history']], ['saveData' => false]) ?>
        <ul class="history">
            <?php foreach ($line['history'] as $event): ?>
                <li><strong><?= esc($event['title']) ?></strong><span><?= esc($event['actor'] . ' · ' . $event['recorded']) ?></span><span><?= esc($event['reason']) ?></span></li>
            <?php endforeach ?>
        </ul>
    </section>
<?php endif ?>

<?php foreach ($line['actions'] as $action): ?>
    <section class="card org-editor" id="line-<?= esc($action['key'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($action['label']) ?></h2>
        <?= form_open($line['url'], ['class' => 'stack', 'autocomplete' => 'off'], [
            'action' => $action['key'], 'cycle' => $line['cycle'], 'revision' => $line['revision'],
        ]) ?>
            <p><?= esc($line['name'] . ' · ' . $line['month']) ?></p>
            <?php if ($action['key'] === 'submit' && $line['isDraft']): ?>
                <?= form_hidden('mode', 'exclude') ?>
                <p>Record an exclusion if this employee has no payroll entry this month. To pay this employee, complete their account setup and capture a current payroll draft.</p>
            <?php elseif ($action['key'] === 'submit'): ?>
                <div class="field-pair">
                    <label>Payroll treatment
                        <select name="mode" required>
                            <option value="include"<?= $line['excluded'] ? '' : ' selected' ?>>Classify calendar days</option>
                            <option value="exclude"<?= $line['excluded'] ? ' selected' : '' ?>>Exclude this employee</option>
                        </select>
                    </label>
                    <label>Default for blank days
                        <select name="fill"><option value="">Classify each day</option><option value="paid">Payable</option><option value="outside">Outside employment</option></select>
                    </label>
                </div>
                <fieldset class="stack">
                    <legend>Calendar days</legend>
                    <div class="field-pair">
                        <?php foreach ($line['calendar'] as $day): ?>
                            <label><?= esc($day['label']) ?>
                                <select name="days[<?= (int) $day['day'] ?>]">
                                    <?php if ($day['reviewLeave']): ?>
                                        <option value="">Choose leave treatment</option>
                                    <?php elseif ($day['hoursOptions'] === null): ?>
                                        <option value="">Choose status</option>
                                    <?php endif ?>
                                    <?php foreach ($line['codes'] as $key => $label): ?>
                                        <?php if ($day['hoursOptions'] !== null && ! in_array($key, $day['hoursOptions'], true)) continue; ?>
                                        <?php if (($key === 'weekly_off' && ! $day['isWeeklyOff'])
                                            || ($day['isWeeklyOff'] && ! in_array($key, ['weekly_off', 'outside'], true))) continue; ?>
                                        <option value="<?= esc($key, 'attr') ?>"<?= $day['editorCode'] === $key ? ' selected' : '' ?>><?= esc($label) ?></option>
                                    <?php endforeach ?>
                                </select>
                                <?php if ($day['reviewLeave']): ?><small>Approved leave requires a choice. Blank-day defaults are skipped.</small><?php endif ?>
                                <?php if ($day['hoursLabel'] !== null): ?><small><?= esc($day['hoursLabel']) ?></small><?php endif ?>
                            </label>
                        <?php endforeach ?>
                    </div>
                </fieldset>
            <?php else: ?>
                <?php if ($line['excluded']): ?>
                    <p>Reviewing an exclusion from this payroll period.</p>
                <?php else: ?>
                    <dl class="attendance-dashboard-facts">
                        <?php foreach ($line['totals'] as $label => $days): ?><div><dt><?= esc($label) ?></dt><dd><?= esc($days) ?></dd></div><?php endforeach ?>
                    </dl>
                <?php endif ?>
            <?php endif ?>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="3" maxlength="250" required></textarea></label>
            <label class="check"><input type="checkbox" name="continue_queue" value="1" checked>
                Open the next employee who needs this action, or go back to payable days
            </label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                <button type="submit"><?= esc($action['label']) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>
