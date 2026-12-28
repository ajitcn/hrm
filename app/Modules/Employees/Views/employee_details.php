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
                        <dd><?= esc($fact['value']) ?></dd>
                    </div>
                </div>
            <?php endforeach ?>
        </dl>
    </section>
    <section class="card employee-detail-overview" aria-label="Employee profile">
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
                                <?= form_open($formData['action'], ['id' => 'employee-invitation'], ['action' => 'invite', 'draft_id' => (string) $record['employee']['id']]) ?>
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

<?php if ($canCancelInvitation): ?>
    <section class="card org-editor" id="cancel-employee-invitation" data-record-editor tabindex="-1">
        <h2>Cancel pending invitation</h2>
        <?= form_open($formData['action'], ['class' => 'stack'], [
            'action' => 'cancel-invitation', 'invite_id' => (string) $record['employee']['invite_id'],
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
