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
        <?= view('App\Modules\Employees\Views\org_employee_personal', compact(
            'profile', 'bloodGroups', 'employee', 'existing', 'editingDraft', 'pendingInvitation', 'available',
        ), ['saveData' => false]) ?>
    </section>

    <section class="stack" data-onboarding-step>
        <h3><?= esc(workspace_text('Job Information')) ?></h3>
        <?php if ($editingDraft && ! empty($profile['import_reference'])): ?>
            <details>
                <summary>Original Excel details for review</summary>
                <p class="muted">These references do not assign an employee number, designation or manager.</p>
                <dl class="configuration-facts">
                    <?php foreach ($profile['import_reference'] as $label => $value): ?>
                        <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
                    <?php endforeach ?>
                </dl>
            </details>
        <?php endif ?>
        <?php if (! empty($pendingInvitation)): ?>
            <input type="hidden" name="branch_id" value="<?= (int) $employee['branch_id'] ?>">
            <p class="muted">The invitation fixes the branch and work email until it is cancelled, expires, or is accepted.</p>
        <?php endif ?>
        <div class="field-pair">
            <label><?= esc(workspace_text('Branch')) ?><select data-onboarding-branch-field<?= ! empty($pendingInvitation) ? ' disabled' : ' name="branch_id" required' ?>>
                <option value=""><?= esc(workspace_text('Choose a branch')) ?></option>
                <?php foreach ($branches as $branch): if ($branch['archived_at']) continue; ?>
                    <option value="<?= esc($branch['id'], 'attr') ?>"<?= (int) ($employee['branch_id'] ?? 0) === (int) $branch['id'] ? ' selected' : '' ?>><?= esc($branch['name']) ?></option>
                <?php endforeach ?>
            </select></label>
            <label><?= esc(workspace_text('Employee number')) ?>
                <input name="employee_number" maxlength="40" placeholder="<?= esc(workspace_text('Assigned automatically'), 'attr') ?>" value="<?= esc($employee['employee_number'] ?? '', 'attr') ?>">
                <?php if ($creating && ($employeeNumberPrefix ?? '') !== ''): ?>
                    <small class="muted">Automatic prefix · <?= esc($employeeNumberPrefix) ?></small>
                <?php endif ?>
            </label>
            <?php foreach (['department', 'designation'] as $kind): ?>
                <label><?= esc(workspace_text(ucfirst($kind))) ?><select name="<?= esc($kind, 'attr') ?>_id"><option value=""><?= esc(workspace_text('None')) ?></option>
                    <?php foreach ($catalog as $item): if ($item['kind'] !== $kind) continue; ?>
                        <option value="<?= esc($item['id'], 'attr') ?>"<?= (int) ($employee[$kind . '_id'] ?? 0) === (int) $item['id'] ? ' selected' : '' ?>><?= esc($item['name']) ?></option>
                    <?php endforeach ?>
                </select></label>
            <?php endforeach ?>
        </div>
        <div class="field-pair">
            <label><?= esc(workspace_text('Start date')) ?><input type="text" data-date-picker="date" name="start_date" value="<?= esc($profile['start_date'] ?? '', 'attr') ?>"<?= ! empty($probationTermsLocked) ? ' readonly' : '' ?>></label>
            <?= view('App\Modules\Employees\Views\org_employee_choice', [
                'profile' => $profile, 'field' => 'employment_type', 'caption' => 'Employment type',
                'choices' => $employmentTypeOptions,
            ], ['saveData' => false]) ?>
        </div>
        <div class="field-pair">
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
            <label><?= esc(workspace_text('Reporting manager')) ?> (optional)<select name="manager_id">
                <?php if ($currentManagerLabel !== null): ?>
                    <option value="keep" selected><?= esc($currentManagerLabel) ?> (current)</option>
                <?php endif ?>
                <?php if ($canClearManager): ?><option value=""><?= esc(workspace_text('Unassigned')) ?></option><?php endif ?>
                <?php foreach ($managerOptions as $id => $name): ?>
                    <option value="<?= (int) $id ?>"><?= esc($name) ?></option>
                <?php endforeach ?>
            </select></label>
        </div>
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
            <details class="employee-form-group">
                <summary>Salary details
                    <small><?= ! empty($startingSalary)
                        ? 'Edit starting pay and deductions'
                        : ($salaryCurrency === 'INR' ? 'Pay, EPF, ESI and deductions' : 'Starting monthly pay') ?></small>
                </summary>
                <div class="stack">
                    <?= view('App\Modules\Employees\Views\starting_salary_fields', [
                        'salaryCurrency' => $salaryCurrency, 'startingSetup' => $startingSetup ?? null,
                        'startingSalary' => $startingSalary ?? [], 'required' => false,
                    ], ['saveData' => false]) ?>
                </div>
            </details>
        <?php endif ?>
        <?php if ($existing): ?>
            <input type="hidden" name="active" value="<?= (int) $employee['active'] ?>">
        <?php else: ?>
            <input type="hidden" name="active" value="1">
        <?php endif ?>
    </section>

    <section class="stack" data-onboarding-step="attendance">
        <h3><?= esc(workspace_text('Attendance & Leaves')) ?></h3>
        <p class="muted field-help"><?= $creating ? 'Defaults follow the branch and start date. Choose a different option to override one.' : 'Review the employee’s assignments before saving.' ?></p>
        <div class="field-pair">
            <?php foreach (\App\Modules\Employees\Services\EmployeeOnboardingProfile::ASSIGNMENTS as $kind => $label): ?>
                <?php if ($existing && $kind === 'weekly_off' && ! isset($weeklyOffEdit)) continue ?>
                <label><?= esc(workspace_text($label)) ?><select name="<?= esc($kind, 'attr') ?>_id">
                    <?php if ($employee === []): ?><option value="default"><?= esc(workspace_text('Use configured default')) ?></option><?php endif ?>
                    <option value=""><?= esc(workspace_text('Unassigned')) ?></option>
                    <?php foreach ($catalog as $item): ?>
                        <?php $selected = ($kind === 'weekly_off' && isset($weeklyOffEdit)
                            ? $weeklyOffEdit['selected'] : (int) ($employee[$kind . '_id'] ?? 0)) === (int) $item['id']; ?>
                        <?php if ($item['kind'] !== $kind || (! $item['assignable'] && ! $selected)) continue; ?>
                        <option value="<?= (int) $item['id'] ?>"<?= $selected ? ' selected' : '' ?>>
                            <?= esc($item['name']) ?><?= in_array($kind, ['shift', 'weekly_off'], true) ? ' · ' . esc($item['details']) : '' ?>
                            <?= $item['assignable'] ? '' : ' · Replace with a same-day shift' ?>
                        </option>
                    <?php endforeach ?>
                </select></label>
            <?php endforeach ?>
        </div>
        <?php if (isset($weeklyOffEdit)): ?>
            <input type="hidden" name="weekly_off_version" value="<?= esc($weeklyOffEdit['version'], 'attr') ?>">
            <?php if ($weeklyOffEdit['scheduled'] !== ''): ?>
                <small>Weekly off shows the planned schedule from <?= esc($weeklyOffEdit['scheduled']) ?>.</small>
            <?php endif ?>
            <fieldset class="stack" data-weekly-off-change data-original="<?= (int) $weeklyOffEdit['selected'] ?>">
                <legend>Weekly off change</legend>
                <div class="field-pair">
                    <label>Effective from
                        <input type="text" name="weekly_off_effective_date" data-date-picker="date"
                            data-min="<?= esc($weeklyOffEdit['minimum'], 'attr') ?>" placeholder="DD-MM-YYYY">
                    </label>
                    <label>Reason (optional)<input name="weekly_off_reason" maxlength="200"></label>
                </div>
                <small>Choose <?= esc(display_date($weeklyOffEdit['minimum'])) ?> or later. Earlier days keep their original schedule.</small>
            </fieldset>
        <?php endif ?>
        <?php if ($openingLeaveFields !== []): ?>
            <fieldset class="stack">
                <legend>Opening leave balances</legend>
                <p class="muted field-help">These joining-year balances apply where the leave policy has no entitlement override. Policy grants replace these values. Monthly accruals and excluded types receive no opening credit.</p>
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
        <div class="field-pair">
            <label><?= esc(workspace_text('Attendance setup notes')) ?><textarea name="attendance_notes" rows="3" maxlength="600"><?= esc($profile['attendance_notes'] ?? '') ?></textarea></label>
            <label><?= esc(workspace_text('Leave setup notes')) ?><textarea name="leave_notes" rows="3" maxlength="600"><?= esc($profile['leave_notes'] ?? '') ?></textarea></label>
        </div>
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
        <small class="muted" data-onboarding-progress aria-live="polite"></small>
        <button type="button" class="quiet" data-onboarding-back hidden><?= esc(workspace_text('Back')) ?></button>
        <button type="button" data-onboarding-next hidden><?= esc(workspace_text('Next')) ?></button>
        <button type="submit"><?= esc(workspace_text($creating ? 'Save employee' : 'Save changes')) ?></button>
    </div>
<?= form_close() ?>
