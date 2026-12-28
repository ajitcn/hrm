<?php
$editingDraft = ($editingDraft ?? false) && isset($employee['id'], $employee['name']);
$pendingInvitation = $editingDraft && ($pendingInvitation ?? false);
$existing = $employee !== [] && ! $editingDraft;
$profile = json_decode($employee['onboarding_profile'] ?? 'null', true);
$creating = ! $existing && ! $editingDraft;
$profile = is_array($profile) ? $profile : [];
if (($editingDraft || $existing) && ! isset($profile['first_name'])) {
    [$profile['first_name'], $profile['last_name']] = array_pad(preg_split('/\s+/', trim($employee['name']), 2), 2, '');
}
$hidden = $editingDraft ? ['action' => 'edit-draft', 'draft_id' => (string) $employee['id']]
    : ($employee === [] ? [] : ['id' => (string) $employee['id']]);
?>
<?= form_open($action, ['class' => 'stack', 'data-onboarding-wizard' => $creating ? 'create' : 'edit'], $hidden) ?>
    <nav class="onboarding-steps" aria-label="<?= esc(workspace_text('Employee form progress'), 'attr') ?>" hidden>
        <?php foreach (['Personal Information', 'Job Information', 'Attendance & Leaves', 'Tasks', 'Review'] as $index => $label): ?>
            <button type="button" class="onboarding-step quiet">
                <span class="onboarding-step-number" aria-hidden="true"><?= $index + 1 ?></span>
                <span class="onboarding-step-label"><?= esc(workspace_text($label)) ?></span>
            </button>
        <?php endforeach ?>
    </nav>
    <section class="stack onboarding-panel" data-onboarding-step>
        <h3><?= esc(workspace_text('Personal Information')) ?></h3>
        <?= view('App\Modules\Employees\Views\org_employee_personal', compact('profile', 'bloodGroups'), ['saveData' => false]) ?>
        <?php if ($existing): ?>
            <label>Work email
                <input type="email" name="work_email" maxlength="254" value="<?= esc($employee['email'] ?? '', 'attr') ?>">
            </label>
        <?php else: ?>
            <label><?= esc(workspace_text('Work email')) ?><input type="email" name="email" maxlength="254" value="<?= esc($employee['email'] ?? '', 'attr') ?>"<?= ! empty($pendingInvitation) ? ' readonly' : '' ?><?= $editingDraft || $available === [] ? ' required' : '' ?>></label>
            <?php if (! $editingDraft && $available !== []): ?>
                <label><?= esc(workspace_text('Link an existing user instead')) ?><select name="user_id">
                    <option value=""><?= esc(workspace_text('Create employee details first')) ?></option>
                    <?php foreach ($available as $id => $email): ?><option value="<?= esc($id, 'attr') ?>"><?= esc($email) ?></option><?php endforeach ?>
                </select></label>
            <?php endif ?>
        <?php endif ?>
    </section>

    <section class="stack" data-onboarding-step>
        <h3><?= esc(workspace_text('Job Information')) ?></h3>
        <?php if (! empty($pendingInvitation)): ?>
            <input type="hidden" name="branch_id" value="<?= (int) $employee['branch_id'] ?>">
            <p class="muted">The invitation fixes the branch and work email until it is cancelled, expires, or is accepted.</p>
        <?php endif ?>
        <label><?= esc(workspace_text('Branch')) ?><select data-onboarding-branch-field<?= ! empty($pendingInvitation) ? ' disabled' : ' name="branch_id" required' ?>>
            <option value=""><?= esc(workspace_text('Choose a branch')) ?></option>
            <?php foreach ($branches as $branch): if ($branch['archived_at']) continue; ?>
                <option value="<?= esc($branch['id'], 'attr') ?>"<?= (int) ($employee['branch_id'] ?? 0) === (int) $branch['id'] ? ' selected' : '' ?>><?= esc($branch['name']) ?></option>
            <?php endforeach ?>
        </select></label>
        <label><?= esc(workspace_text('Employee number')) ?>
            <input name="employee_number" maxlength="40" placeholder="<?= esc(workspace_text('Assigned automatically'), 'attr') ?>" value="<?= esc($employee['employee_number'] ?? '', 'attr') ?>">
        </label>
        <?php if (($employeeNumberPrefix ?? '') !== ''): ?>
            <p class="muted field-help">New numbers use the prefix <?= esc($employeeNumberPrefix) ?>.</p>
        <?php endif ?>
        <?php foreach (['department', 'designation'] as $kind): ?>
            <label><?= esc(workspace_text(ucfirst($kind))) ?><select name="<?= esc($kind, 'attr') ?>_id"><option value=""><?= esc(workspace_text('None')) ?></option>
                <?php foreach ($catalog as $item): if ($item['kind'] !== $kind) continue; ?>
                    <option value="<?= esc($item['id'], 'attr') ?>"<?= (int) ($employee[$kind . '_id'] ?? 0) === (int) $item['id'] ? ' selected' : '' ?>><?= esc($item['name']) ?></option>
                <?php endforeach ?>
            </select></label>
        <?php endforeach ?>
        <div class="field-pair">
            <label><?= esc(workspace_text('Start date')) ?><input type="text" data-date-picker="date" name="start_date" value="<?= esc($profile['start_date'] ?? '', 'attr') ?>"<?= ! empty($probationTermsLocked) ? ' readonly' : '' ?>></label>
            <?= view('App\Modules\Employees\Views\org_employee_choice', [
                'profile' => $profile, 'field' => 'employment_type', 'caption' => 'Employment type',
                'choices' => $employmentTypeOptions,
            ], ['saveData' => false]) ?>
        </div>
        <label><?= esc(workspace_text('Contracted hours per week')) ?>
            <select name="contracted_hours_option">
                <?php if ($employee === []): ?>
                    <option value="default"><?= esc(workspace_text('Use organization default')) ?><?= $defaultContractedHours === '' ? '' : ' · ' . esc($defaultContractedHours) . ' hours' ?></option>
                <?php else: ?>
                    <option value="keep"><?= esc(workspace_text('Keep current')) ?><?= ($profile['contracted_hours'] ?? '') === '' ? ' · Not recorded' : ' · ' . esc($profile['contracted_hours']) . ' hours' ?></option>
                <?php endif ?>
                <option value="none"><?= esc(workspace_text('Not recorded')) ?></option>
                <?php foreach ($contractedHoursOptions as $hours): ?>
                    <option value="<?= esc($hours, 'attr') ?>"><?= esc($hours) ?> hours</option>
                <?php endforeach ?>
            </select>
        </label>
        <?php if ($employee === []): ?>
            <p class="muted field-help">Set in Configuration → Settings → General settings.</p>
        <?php endif ?>
        <label><?= esc(workspace_text('Reporting manager')) ?><select name="manager_id">
            <?php if ($currentManagerLabel !== null): ?>
                <option value="keep" selected><?= esc($currentManagerLabel) ?> (current)</option>
            <?php endif ?>
            <?php if ($canClearManager): ?><option value=""><?= esc(workspace_text('Unassigned')) ?></option><?php endif ?>
            <?php foreach ($managerOptions as $id => $name): ?>
                <option value="<?= (int) $id ?>"><?= esc($name) ?></option>
            <?php endforeach ?>
        </select></label>
        <?php if (! empty($probationTermsLocked)): ?>
            <input type="hidden" name="probation_unit" value="<?= esc($profile['probation_unit'] ?? '', 'attr') ?>">
        <?php endif ?>
        <div class="field-pair">
            <label><?= esc(workspace_text('Probation unit')) ?><select<?= ! empty($probationTermsLocked) ? ' disabled' : ' name="probation_unit"' ?>>
                <option value=""><?= esc(workspace_text('No probation')) ?></option>
                <option value="days"<?= ($profile['probation_unit'] ?? '') === 'days' ? ' selected' : '' ?>><?= esc(workspace_text('Days')) ?></option>
                <option value="months"<?= ($profile['probation_unit'] ?? '') === 'months' ? ' selected' : '' ?>><?= esc(workspace_text('Months')) ?></option>
            </select></label>
            <label><?= esc(workspace_text('Probation duration')) ?><input type="number" min="1" max="730" name="probation_length" value="<?= esc((string) ($profile['probation_length'] ?? ''), 'attr') ?>"<?= ! empty($probationTermsLocked) ? ' readonly' : '' ?>></label>
        </div>
        <p class="muted field-help"><?= ! empty($probationTermsLocked)
            ? 'The joining date and original probation terms are recorded in the review history. Use Probation review for further decisions.'
            : 'Probation starts on the employment start date.' ?></p>
        <?php if (! $existing && $canEnterSalary): ?>
            <fieldset class="stack onboarding-address">
                <legend><?= esc(workspace_text('Salary details')) ?></legend>
                <div class="field-pair">
                    <label><?= esc(workspace_text('Monthly salary')) ?> (<?= esc($salaryCurrency) ?>)
                        <input type="text" name="monthly_salary" inputmode="decimal" maxlength="11"
                            pattern="[0-9]{1,8}(\.[0-9]{1,2})?"
                            value="<?= esc($startingSalary['amount'] ?? '', 'attr') ?>">
                    </label>
                    <label><?= esc(workspace_text('Salary effective month')) ?><input type="text" data-date-picker="month" name="salary_month"
                        value="<?= esc($startingSalary['month'] ?? '', 'attr') ?>"></label>
                </div>
                <p class="muted field-help">Enter both fields to save a starting salary. You can also enter salary details later.</p>
            </fieldset>
        <?php endif ?>
        <?php if ($existing): ?>
            <input type="hidden" name="active" value="<?= (int) $employee['active'] ?>">
        <?php else: ?>
            <input type="hidden" name="active" value="1">
        <?php endif ?>
    </section>

    <section class="stack" data-onboarding-step="attendance">
        <h3><?= esc(workspace_text('Attendance & Leaves')) ?></h3>
        <p class="muted field-help">Choose assignments from Organization masters. New employees can use the defaults for their selected branch and start date.</p>
        <div class="field-pair">
            <?php foreach (\App\Modules\Employees\Services\EmployeeOnboardingProfile::ASSIGNMENTS as $kind => $label): ?>
                <label><?= esc(workspace_text($label)) ?><select name="<?= esc($kind, 'attr') ?>_id">
                    <?php if ($employee === []): ?><option value="default"><?= esc(workspace_text('Use configured default')) ?></option><?php endif ?>
                    <option value=""><?= esc(workspace_text('Unassigned')) ?></option>
                    <?php foreach ($catalog as $item): ?>
                        <?php $selected = (int) ($employee[$kind . '_id'] ?? 0) === (int) $item['id']; ?>
                        <?php if ($item['kind'] !== $kind || (! $item['assignable'] && ! $selected)) continue; ?>
                        <option value="<?= (int) $item['id'] ?>"<?= $selected ? ' selected' : '' ?>>
                            <?= esc($item['name']) ?><?= in_array($kind, ['shift', 'weekly_off'], true) ? ' · ' . esc($item['details']) : '' ?>
                            <?= $item['assignable'] ? '' : ' · Replace with a same-day shift' ?>
                        </option>
                    <?php endforeach ?>
                </select></label>
            <?php endforeach ?>
        </div>
        <?php if ($openingLeaveFields !== []): ?>
            <fieldset class="stack">
                <legend>Opening leave balances</legend>
                <p class="muted field-help">Starting days are credited once for the joining year. Leave a value blank for no credit.</p>
                <div class="field-pair">
                    <?php foreach ($openingLeaveFields as $field): ?>
                        <label><?= esc($field['name']) ?> · Days
                            <input type="number" min="0" max="999.5" step="0.5" value="<?= esc($field['days'], 'attr') ?>"
                                <?php if ($canEditOpeningLeave): ?>name="opening_leave[<?= (int) $field['id'] ?>]"<?php else: ?>readonly<?php endif ?>>
                        </label>
                    <?php endforeach ?>
                </div>
            </fieldset>
        <?php endif ?>
        <label><?= esc(workspace_text('Attendance setup notes')) ?><textarea name="attendance_notes" rows="3" maxlength="600"><?= esc($profile['attendance_notes'] ?? '') ?></textarea></label>
        <label><?= esc(workspace_text('Leave setup notes')) ?><textarea name="leave_notes" rows="3" maxlength="600"><?= esc($profile['leave_notes'] ?? '') ?></textarea></label>
    </section>
    <section class="stack" data-onboarding-step>
        <h3><?= esc(workspace_text('Tasks')) ?></h3>
        <label><?= esc(workspace_text('Onboarding checklist')) ?><textarea name="tasks" rows="5" maxlength="1200" placeholder="<?= esc(workspace_text('Enter one task per line'), 'attr') ?>"><?= esc($profile['tasks'] ?? '') ?></textarea></label>
        <p class="muted field-help">Enter one task per line. Tick completed tasks and save the employee.</p>
        <div data-task-checklist>
            <?php foreach (\App\Modules\Employees\Services\EmployeeOnboardingProfile::tasks($profile['tasks'] ?? '') as $task): ?>
                <label class="onboarding-task"><input type="checkbox" name="completed_tasks[]" value="<?= esc($task, 'attr') ?>"<?= in_array($task, $profile['completed_tasks'] ?? [], true) ? ' checked' : '' ?>><?= esc($task) ?></label>
            <?php endforeach ?>
        </div>
    </section>
    <section class="stack" data-onboarding-step hidden>
        <h3><?= esc(workspace_text('Review')) ?></h3>
        <p class="muted"><?= esc(workspace_text($creating
            ? 'Review the details and save the employee. You can create an invitation from the saved record.'
            : 'Review the employee details before saving your changes.')) ?></p>
        <dl class="onboarding-review">
            <div><dt><?= esc(workspace_text('Employee')) ?></dt><dd data-onboarding-name></dd></div>
            <div><dt><?= esc(workspace_text('Branch')) ?></dt><dd data-onboarding-branch></dd></div>
        </dl>
    </section>

    <div class="onboarding-actions">
        <button type="button" class="quiet" data-onboarding-back hidden><?= esc(workspace_text('Back')) ?></button>
        <button type="button" data-onboarding-next hidden><?= esc(workspace_text('Next')) ?></button>
        <button type="submit"><?= esc(workspace_text($creating ? 'Save employee' : 'Save changes')) ?></button>
    </div>
<?= form_close() ?>
