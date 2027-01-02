<?= view('App\Modules\Employees\Views\employee_form_lists', [], ['saveData' => false]) ?>
<?php if ($invitationCode !== null): ?>
    <?= view('App\Modules\Employees\Views\employee_invitation_code', ['code' => $invitationCode], ['saveData' => false]) ?>
<?php endif ?>

<div class="employee-detail-layout<?= $actionGroups === [] ? ' employee-detail-no-sidebar' : '' ?>">
    <section class="card employee-detail-summary" aria-label="Employee summary">
        <div class="employee-detail-identity">
            <span class="employee-detail-portrait">
                <img src="<?= esc($photoUrl, 'attr') ?>" alt="" width="72" height="72" decoding="async"
                    <?= $hasPhoto ? '' : 'class="employee-detail-placeholder"' ?>>
            </span>
            <div class="employee-profile-role">
                <div class="employee-detail-labels">
                    <?php if ($record['designation'] !== 'Unassigned'): ?>
                        <span class="badge employee-designation-badge"><?= esc($record['designation']) ?></span>
                    <?php endif ?>
                    <?php if ($record['department'] !== 'Unassigned'): ?>
                        <span class="badge employee-department-badge"><?= esc($record['department']) ?></span>
                    <?php endif ?>
                    <?php if ($record['employee']['employee_number'] !== ''): ?>
                        <span class="employee-meta employee-number" title="Employee number"><?= esc($record['employee']['employee_number']) ?></span>
                    <?php endif ?>
                </div>
                <?= view('App\Modules\Employees\Views\org_employee_status', $record, ['saveData' => false]) ?>
            </div>
            <div class="employee-detail-quick-actions">
                <?php foreach ($neighbors as $neighbor): ?>
                    <a class="button quiet" href="<?= esc($neighbor['href'], 'attr') ?>" title="<?= esc($neighbor['name'], 'attr') ?>"><?= esc($neighbor['label']) ?></a>
                <?php endforeach ?>
                <?php if (! empty($quick['operations'])): ?>
                    <a class="button" href="#quick-job" data-editor-trigger>Quick edit</a>
                <?php endif ?>
                <?php if ($editAction !== null): ?>
                    <?= view('components/record_action', ['recordAction' => $editAction], ['saveData' => false]) ?>
                <?php endif ?>
                <?php if ($actionGroups !== []): ?>
                <a class="button quiet employee-detail-action-jump" href="#employee-detail-actions">
                    <?= view('components/icon', ['icon' => 'list'], ['saveData' => false]) ?>
                    <?= esc(workspace_text('Employee actions')) ?>
                </a>
                <?php endif ?>
            </div>
        </div>
        <dl class="employee-profile-facts">
            <?php foreach ($record['profileDetails']['summary'] as $fact): ?>
                <div>
                    <?= view('components/icon', ['icon' => $fact['icon']], ['saveData' => false]) ?>
                    <div>
                        <dt><?= esc($fact['label']) ?></dt>
                        <dd><?= esc($fact['value']) ?>
                            <?php if (isset($record['jobLinks'][$fact['label']])): ?>
                                <a href="#quick-job" data-editor-trigger data-quick-field="<?= esc($record['jobLinks'][$fact['label']], 'attr') ?>">Edit</a>
                            <?php endif ?>
                        </dd>
                    </div>
                </div>
            <?php endforeach ?>
        </dl>
    </section>
    <section class="card employee-detail-overview" aria-label="Employee profile">
        <?php if ($canCompleteSetup): ?>
            <div class="workspace-actions">
                <?= view('components/record_action', ['recordAction' => [
                    'label' => 'Complete setup without login', 'href' => '#complete-setup', 'icon' => 'profile', 'editor' => true,
                ]], ['saveData' => false]) ?>
                <small class="muted">Open all HR records now. Employee sign-in is optional.</small>
            </div>
        <?php endif ?>
        <?= view('App\Modules\Employees\Views\org_employee_profile', $record, ['saveData' => false]) ?>
    </section>
    <?php if ($actionGroups !== []): ?>
    <nav class="card employee-detail-actions" id="employee-detail-actions" aria-labelledby="employee-detail-actions-title" tabindex="-1">
        <h2 id="employee-detail-actions-title"><?= esc(workspace_text('Employee actions')) ?></h2>
        <?php foreach ($actionGroups as $heading => $links): ?>
            <section>
                <h3><?= esc($heading) ?></h3>
                <ul>
                    <?php foreach ($links as $link): ?>
                        <li>
                            <?php if (! empty($link['submit'])): ?>
                                <?= form_open($formData['action'], ['id' => 'employee-invitation'], ['action' => $link['action']]) ?>
                                    <button type="submit" class="employee-detail-action">
                                        <?= view('components/icon', ['icon' => $link['icon']], ['saveData' => false]) ?>
                                        <?= esc($link['label']) ?>
                                    </button>
                                <?= form_close() ?>
                            <?php else: ?>
                                <a class="employee-detail-action" href="<?= esc($link['href'], 'attr') ?>"<?= ! empty($link['editor']) ? ' data-editor-trigger' : '' ?>>
                                    <?= view('components/icon', ['icon' => $link['icon']], ['saveData' => false]) ?>
                                    <?= esc($link['label']) ?>
                                </a>
                            <?php endif ?>
                        </li>
                    <?php endforeach ?>
                </ul>
            </section>
        <?php endforeach ?>
    </nav>
    <?php endif ?>
</div>

<?php foreach ($setupEditors as $setup): ?>
    <section class="card org-editor" id="<?= esc($setup['id'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($setup['title']) ?></h2>
        <?= form_open($formData['action'], ['class' => 'stack'], [
            'action' => 'complete-setup', 'destination' => $setup['destination'],
        ]) ?>
            <p>Activate <strong><?= esc($record['employee']['name']) ?></strong> for HR, attendance and payroll. This uses an employee seat and applies the saved opening leave and starting salary.</p>
            <p>No invitation is sent. You can invite the employee later. An existing invitation stays valid until it expires or is cancelled.</p>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                <button type="submit"><?= $setup['destination'] === '' ? 'Activate employee record' : 'Activate and continue' ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>
<?php if ($startingSalaryEditor !== null): ?>
    <section class="card org-editor" id="starting-salary" data-record-editor tabindex="-1">
        <h2><?= esc($startingSalaryEditor['label']) ?></h2>
        <?= form_open($formData['action'], ['class' => 'stack'], [
            'action' => 'starting-salary', 'salary_version' => $startingSalaryEditor['version'],
        ]) ?>
            <p><strong><?= esc($record['employee']['name']) ?></strong> · Starting monthly pay</p>
            <?= view('App\Modules\Employees\Views\starting_salary_fields', [
                'salaryCurrency' => $formData['salaryCurrency'], 'startingSalary' => $record['startingSalary'], 'required' => true,
                'startingSetup' => $formData['startingSetup'] ?? null,
            ], ['saveData' => false]) ?>
            <p class="muted">This amount transfers to salary history when HR completes setup or the employee accepts an invitation.</p>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                <button type="submit">Save starting salary</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($canCancelInvitation): ?>
    <section class="card org-editor" id="cancel-employee-invitation" data-record-editor tabindex="-1">
        <h2>Cancel pending invitation</h2>
        <?= form_open($formData['action'], ['class' => 'stack'], [
            'action' => $cancelAction, 'invite_id' => (string) $record['employee']['invite_id'],
        ]) ?>
            <p>The invitation link will stop working. You can update the employee record and create a new invitation.</p>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close>Keep invitation</button>
                <button type="submit" data-action-tone="danger">Cancel invitation</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
<?php if ($editAction !== null): ?>
<section class="card org-editor" id="<?= esc($record['editDialogId'], 'attr') ?>" data-record-editor tabindex="-1">
    <h2><?= esc(workspace_text('Edit employee')) ?></h2>
    <?= view('App\Modules\Employees\Views\org_employee_form', $formData + [
        'employee' => $record['employee'],
        'editingDraft' => $record['isDraft'],
        'pendingInvitation' => $record['pending'],
        'startingSalary' => $record['startingSalary'],
        'probationTermsLocked' => $record['probationTermsLocked'],
    ], ['saveData' => false]) ?>
</section>
<?php endif ?>
<?php if ($record['hasSchedule']): ?>
    <section class="card org-editor" id="<?= esc($record['recordKey'] . '-schedule', 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Work schedule')) ?></h2>
        <?= view('App\Modules\Employees\Views\org_employee_schedule', $record['schedulePanel'], ['saveData' => false]) ?>
    </section>
<?php endif ?>

<?php if (! empty($staffLeave['types'])): ?>
<section class="card org-editor" id="staff-leave" data-record-editor tabindex="-1">
    <h2>Request leave · <?= esc($record['employee']['name']) ?></h2>
    <p>Another authorized reviewer must decide this request. Check the employee’s leave balances before submitting.</p>
    <?= form_open($staffLeave['path'], ['class' => 'stack'], ['request_key' => $staffLeave['key']]) ?>
        <label>Leave type<select name="type_id" required>
            <option value="">Choose a type</option>
            <?php foreach ($staffLeave['types'] as $type): ?><option value="<?= (int) $type['id'] ?>"><?= esc($type['name']) ?></option><?php endforeach ?>
        </select></label>
        <div class="field-pair">
            <label>Start date<input type="text" data-date-picker="date" name="start_date" value="<?= esc($staffLeave['today'], 'attr') ?>" required></label>
            <label>End date<input type="text" data-date-picker="date" name="end_date" value="<?= esc($staffLeave['today'], 'attr') ?>" required></label>
        </div>
        <label>Portion<select name="portion"><?php foreach ($staffLeave['portions'] as $value => $label): ?><option value="<?= esc($value, 'attr') ?>"><?= esc($label) ?></option><?php endforeach ?></select></label>
        <label>Reason<textarea name="reason" required maxlength="500"></textarea></label>
        <button type="submit">Send for review</button>
    <?= form_close() ?>
</section>
<?php endif ?>
<?php if (! empty($quick)): ?>
    <section class="card org-editor" id="quick-job" data-record-editor data-employee-bulk tabindex="-1">
        <h2>Quick edit · <?= esc($record['employee']['name']) ?></h2>
        <p>Home branch · <?= esc($record['branchName']) ?></p>
        <?php if ($quick['operations']): ?>
            <?= form_open($quick['path'], ['class' => 'stack', 'data-employee-bulk-form' => ''], $quick['fields']) ?>
                <?= view('App\Modules\Employees\Views\assignment_fields', $quick, ['saveData' => false]) ?>
                <div class="workspace-actions">
                    <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                    <button type="submit" data-quick-save>Save or preview</button>
                </div>
            <?= form_close() ?>
        <?php else: ?>
            <p>No other assignments available. Check branch access and organization settings.</p>
        <?php endif ?>
    </section>
<?php endif ?>
