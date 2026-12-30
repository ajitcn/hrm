<?php if (isset($removal)): ?>
    <?= view('App\Modules\Payroll\Views\payroll_remove_draft', compact('removal'), ['saveData' => false]) ?>
<?php endif ?>
<?php if ($workbook === null): ?>
    <p class="card empty-state">Apply the payroll attendance migration to open this workspace.</p>
<?php else: ?>
    <section class="card payroll-stage-summary pay-days" aria-labelledby="pay-days-heading">
        <header>
            <h2 id="pay-days-heading"><?= esc($workbook['title']) ?></h2>
            <span class="badge employee-status-badge" data-status-tone="<?= esc($workbook['tone'], 'attr') ?>"><?= esc($workbook['status']) ?></span>
            <?php if (isset($worksheetGuide) || isset($runNavigation)): ?>
                <details class="pay-days-guide">
                    <summary>Payroll steps &amp; draft links</summary>
                    <?= $worksheetGuide ?? '' ?>
                    <?php if (isset($runNavigation)): ?>
                        <?= view('App\Modules\Payroll\Views\payroll_run_navigation', ['runNavigation' => $runNavigation, 'inline' => true], ['saveData' => false]) ?>
                    <?php endif ?>
                </details>
            <?php endif ?>
        </header>
        <div class="pay-days-counts">
            <a href="<?= esc($workbook['employeesUrl'], 'attr') ?>">
                <?= view('components/icon', ['icon' => 'people'], ['saveData' => false]) ?>
                All employees <strong><?= $workbook['total'] ?></strong>
            </a>
            <div class="is-approved">
                <?= view('components/icon', ['icon' => 'audit'], ['saveData' => false]) ?>
                Approved <strong><?= $workbook['approved'] ?></strong>
            </div>
            <div class="<?= $workbook['remaining'] ? 'is-pending' : 'is-approved' ?>">
                <?= view('components/icon', ['icon' => 'clock'], ['saveData' => false]) ?>
                Remaining <strong><?= $workbook['remaining'] ?></strong>
            </div>
            <?php if ($workbook['queue'] !== null): ?>
                <a class="<?= $workbook['exceptionCount'] ? 'has-issues' : 'is-approved' ?>" href="<?= esc($workbook['exceptionsUrl'], 'attr') ?>">
                    <?= view('components/icon', ['icon' => 'search'], ['saveData' => false]) ?>
                    Exceptions <strong><?= $workbook['exceptionCount'] ?></strong>
                </a>
            <?php endif ?>
        </div>
        <?php if ($workbook['total'] > 0): ?>
            <div class="pay-days-progress">
                <span><?= $workbook['progress'] ?>% approved</span>
                <progress aria-label="Employee approvals" max="<?= $workbook['total'] ?>" value="<?= $workbook['approved'] ?>"></progress>
                <?php if ($workbook['queue'] !== null): ?>
                    <span>Approved leave · <strong><?= esc($workbook['queue']['leave']) ?></strong></span>
                <?php endif ?>
            </div>
        <?php endif ?>
        <?php if ($workbook['queue'] !== null): ?>
            <?php if ($workbook['queue']['waiting']): ?>
                <p role="status"><?= (int) $workbook['queue']['waiting'] ?> <?= $workbook['queue']['waiting'] === 1 ? 'calculated record needs' : 'calculated records need' ?> another authorized reviewer.</p>
            <?php endif ?>
        <?php endif ?>
        <?php if ($workbook['block'] !== null): ?><p role="status"><?= esc($workbook['block']) ?></p><?php endif ?>
        <?php if ($workbook['stale']): ?><p role="status">Attendance evidence has changed since this review cycle began.</p><?php endif ?>
        <?php if ($workbook['filed']): ?><p role="status">A payslip is already under review or published for this month.</p><?php endif ?>
        <?php if ($workbook['other'] !== null): ?>
            <p><a href="<?= esc($workbook['other'], 'attr') ?>">Open the attendance lock for this month</a></p>
        <?php endif ?>
        <nav class="pay-days-tabs" aria-label="Payroll attendance reconciliation views">
            <?php foreach ($workbook['tabs'] as $tab): ?>
                <a href="<?= esc($tab['url'], 'attr') ?>"<?= $tab['active'] ? ' aria-current="page"' : '' ?>><?= esc($tab['label']) ?></a>
            <?php endforeach ?>
        </nav>
    </section>
    <?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $workbook['collection'] + [
        'filters' => view('App\Modules\Payroll\Views\payroll_attendance_filters', ['workbook' => $workbook], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?= view('components/pager', $workbook['pager'], ['saveData' => false]) ?>

    <?php foreach ($workbook['batchActions'] as $batch): ?>
        <section class="card org-editor" id="sheet-<?= esc($batch['key'], 'attr') ?>" data-record-editor tabindex="-1">
            <h2><?= esc($batch['label']) ?></h2>
            <?= form_open($workbook['path'], ['class' => 'stack'], [
                'action' => $batch['key'], 'batch_hash' => $workbook['queue']['hash'],
            ]) ?>
                <strong><?= esc($workbook['title']) ?> · All branches and pages</strong>
                <?php if ($batch['key'] === 'approve_all'): ?>
                    <p><?= esc($workbook['queue']['days']) ?> payable days in this batch. Approved leave · <?= esc($workbook['queue']['leave']) ?>.</p>
                    <details>
                        <summary>Check included employees and payable days</summary>
                        <ul>
                            <?php foreach ($workbook['batchPeople'] as $person): ?>
                                <li><?= esc($person['name']) ?> · <?= esc($person['branch']) ?> · <strong><?= esc($person['days']) ?> days</strong></li>
                            <?php endforeach ?>
                        </ul>
                    </details>
                    <p>Only unchanged automatic calculations prepared by another user are included. Your own attendance and exceptions are excluded. Payroll stays unlocked.</p>
                <?php else: ?>
                    <p>Calculate unprepared records from attendance and days off. Approved leave · <?= esc($workbook['queue']['leave']) ?>. Another reviewer must approve them.</p>
                <?php endif ?>
                <label>Reason<input name="reason" maxlength="250" required></label>
                <div class="workspace-actions">
                    <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                    <button type="submit"><?= esc($batch['label']) ?></button>
                </div>
            <?= form_close() ?>
        </section>
    <?php endforeach ?>
    <?php foreach ($workbook['actions'] as $action): ?>
        <section class="card org-editor" id="sheet-<?= esc($action['key'], 'attr') ?>" data-record-editor tabindex="-1">
            <h2><?= esc($action['label']) ?></h2>
            <?= form_open($workbook['path'], ['class' => 'stack', 'autocomplete' => 'off'], [
                'action' => $action['key'], 'version' => (string) $workbook['version'],
            ]) ?>
                <p><?= esc($workbook['title']) ?></p>
                <?php if (in_array($action['key'], ['restart', 'reopen'], true)): ?>
                    <p>The next cycle starts with unreviewed lines. Earlier reviews remain in history.</p>
                <?php endif ?>
                <?php if ($action['key'] !== 'lock'): ?>
                    <?= view('App\Modules\Payroll\Views\payroll_leave_treatment') ?>
                <?php endif ?>
                <?php if ($action['key'] === 'lock'): ?><p>Lock the approved days and branch evidence, then preview payroll. This does not lock the payout.</p>
                    <?= form_hidden('next', 'calculation') ?><?php endif ?>
                <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="3" maxlength="250" required></textarea></label>
                <div class="workspace-actions">
                    <button type="button" class="quiet" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                    <button type="submit"><?= $action['key'] === 'lock' ? 'Lock attendance &amp; calculate' : esc($action['label']) ?></button>
                </div>
            <?= form_close() ?>
        </section>
    <?php endforeach ?>
<?php endif ?>
