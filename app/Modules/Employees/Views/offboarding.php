<div class="employee-section-layout offboarding-workspace">
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>

    <div class="offboarding-overview">
        <section class="card record-panel" aria-labelledby="offboarding-notice-heading">
            <?= view('components/record_toolbar', ['toolbar' => [
                'heading' => 'Notice and exit', 'headingId' => 'offboarding-notice-heading',
                'controls' => view('components/record_actions', [
                    'actions' => $noticeActions, 'recordName' => 'notice and exit',
                ], ['saveData' => false]),
            ]], ['saveData' => false]) ?>

            <?php if ($noticeFacts === []): ?>
                <p class="offboarding-empty">No resignation has been recorded.</p>
            <?php else: ?>
                <dl class="offboarding-facts">
                    <?php foreach ($noticeFacts as $fact): ?>
                        <div>
                            <dt><?= esc($fact['label']) ?></dt>
                            <dd>
                                <?php if (isset($fact['date'])): ?>
                                    <time datetime="<?= esc($fact['date'], 'attr') ?>"><?= esc($fact['value']) ?></time>
                                <?php else: ?>
                                    <?= esc($fact['value']) ?>
                                <?php endif ?>
                            </dd>
                        </div>
                    <?php endforeach ?>
                </dl>
            <?php endif ?>

            <?php if ($exitBlockers !== []): ?>
                <div class="offboarding-blockers">
                    <strong>Before recording exit</strong>
                    <ul>
                        <?php foreach ($exitBlockers as $blocker): ?>
                            <li>
                                <?= esc($blocker['message']) ?>
                                <?php if (isset($blocker['action'])): ?>
                                    <div class="record-actions">
                                        <?= view('components/record_action', ['recordAction' => $blocker['action']], ['saveData' => false]) ?>
                                    </div>
                                <?php endif ?>
                            </li>
                        <?php endforeach ?>
                    </ul>
                </div>
            <?php endif ?>
        </section>

        <?php if ($showClearance): ?>
            <section class="card record-panel offboarding-clearance" aria-labelledby="offboarding-clearance-heading">
                <?= view('components/record_toolbar', ['toolbar' => [
                    'heading' => 'Clearance checklist', 'headingId' => 'offboarding-clearance-heading',
                    'meta' => $completedClearance . ' of ' . $clearanceCount . ' complete',
                ]], ['saveData' => false]) ?>
                <progress aria-label="Clearance checks complete" value="<?= $completedClearance ?>" max="<?= $clearanceCount ?>"></progress>
                <ul>
                    <?php foreach ($clearance as $item): ?>
                        <li>
                            <span><?= esc($item['label']) ?></span>
                            <span class="badge employee-status-badge" data-status-tone="<?= esc($item['tone'], 'attr') ?>"><?= esc($item['status']) ?></span>
                        </li>
                    <?php endforeach ?>
                </ul>
            </section>
        <?php endif ?>
    </div>

    <div class="offboarding-assets access-history">
        <?= view('components/record_collection', ['collection' => $offboardingHistory], ['saveData' => false]) ?>
    </div>

    <div class="offboarding-assets" id="offboarding-assets" tabindex="-1">
        <?= view('App\Modules\Employees\Views\offboarding_assets', ['assets' => $assets], ['saveData' => false]) ?>
    </div>
</div>

<?php if ($attendanceCheckout !== null): ?>
    <section class="card org-editor" id="offboarding-attendance-end" data-record-editor tabindex="-1">
        <h2>Tap Out for offboarding</h2>
        <?= form_open($attendanceCheckout['path'], ['class' => 'stack'], $attendanceCheckout['hidden']) ?>
            <p class="offboarding-form-note">Recorded Tap In · <?= esc($attendanceCheckout['tapIn']) ?></p>
            <p>Confirm the actual end time in <?= esc($attendanceCheckout['timezone']) ?>. Tap Out closes the session and any open break immediately.</p>
            <label>Actual end time
                <input type="text" name="actual_end" data-date-picker="datetime-local"
                    value="<?= esc($attendanceCheckout['actualEnd'], 'attr') ?>"
                    data-min="<?= esc($attendanceCheckout['min'], 'attr') ?>" data-max="<?= esc($attendanceCheckout['max'], 'attr') ?>" required>
            </label>
            <label>Reason <textarea name="reason" rows="3" maxlength="500" required><?= esc($attendanceCheckout['reason']) ?></textarea></label>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                <button type="submit" data-action-tone="danger">Tap Out</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>

<?php if ($canManage && ($notice || $canStart)): ?>
    <section class="card org-editor" id="offboarding-form" data-record-editor tabindex="-1">
        <h2><?= $notice ? 'Edit notice and clearance' : 'Record resignation' ?></h2>
        <?= form_open($url, ['class' => 'stack'], $actions + ['action' => $notice ? 'review' : 'notice']) ?>
            <div class="field-pair">
                <label>Resignation received<input type="text" data-date-picker="date" name="resigned_on" value="<?= esc($notice ? $case['resigned_on'] : '', 'attr') ?>" required></label>
                <label><?= esc(workspace_text('Last working day')) ?><input type="text" data-date-picker="date" name="last_working_day" value="<?= esc($notice ? $case['last_working_day'] : '', 'attr') ?>" required></label>
            </div>
            <?php if ($notice): ?>
                <fieldset class="stack"><legend><?= esc(workspace_text('Clearance')) ?></legend>
                    <?php foreach ($clearance as $item): ?>
                        <label>
                            <input type="checkbox" name="clearance[]" value="<?= $item['flag'] ?>"
                                <?= $item['checked'] ? 'checked' : '' ?><?= $item['blocked'] ? ' disabled' : '' ?>>
                            <?= esc($item['blocked'] ? $item['label'] . ' (returns outstanding)' : $item['label']) ?>
                        </label>
                    <?php endforeach ?>
                </fieldset>
            <?php endif ?>
            <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="200" required></label>
            <button type="submit"><?= esc(workspace_text('Save notice')) ?></button>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($canExit): ?>
    <section class="card org-editor" id="finish-exit" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Record exit')) ?></h2>
        <?= form_open($employmentUrl, ['class' => 'stack'], ['action' => 'exited', 'notice_revision' => $actions['revision']]) ?>
            <p class="offboarding-form-note">Confirming exit deactivates this employee, revokes all their access to this organization, and cancels their pending invitations here.</p>
            <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="200" required></label>
            <button type="submit"><?= esc(workspace_text('Confirm exit')) ?></button>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($canManage && $notice): ?>
    <section class="card org-editor" id="withdraw-notice" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Withdraw resignation')) ?></h2>
        <?= form_open($url, ['class' => 'stack'], $actions + ['action' => 'withdraw']) ?>
            <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="200" required></label>
            <button type="submit"><?= esc(workspace_text('Withdraw resignation')) ?></button>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($canUpdateSettlement): ?>
    <section class="card org-editor" id="settlement-form" data-record-editor tabindex="-1">
        <h2>Update settlement status</h2>
        <?= form_open($url, ['class' => 'stack'], $actions + ['action' => 'settlement']) ?>
            <label><?= esc(workspace_text('Status')) ?><select name="settlement" required><option value="in_review">In review</option><option value="closed"><?= esc(workspace_text('Closed')) ?></option></select></label>
            <label>Approved settlement reference<input name="reference" maxlength="80"></label>
            <p class="muted">Use the payroll reference when closing the case. This records the outcome of payroll review.</p>
            <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="200" required></label>
            <button type="submit">Save settlement status</button>
        <?= form_close() ?>
    </section>
<?php endif ?>
