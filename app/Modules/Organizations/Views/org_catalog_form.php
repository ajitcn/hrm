<?= form_open($action, ['class' => $kind === 'role' ? 'stack role-editor' : 'stack'], ['kind' => $kind]
    + (isset($viewKind) ? ['view_kind' => $viewKind] : [])
    + (isset($item['id']) ? ['id' => (string) $item['id']] : [])
    + ($returnQuery === '' ? [] : ['return_q' => $returnQuery])) ?>
    <label><?= esc($label) ?> name<input name="name" maxlength="120" value="<?= esc($item['name'] ?? '', 'attr') ?>" required></label>
    <?php if ($kind === 'shift'): ?>
        <div class="field-pair">
            <label><?= esc(workspace_text('Start time')) ?><input type="time" name="start_time" required value="<?= esc($form['startTime'], 'attr') ?>"></label>
            <label><?= esc(workspace_text('End time')) ?><input type="time" name="end_time" required value="<?= esc($form['endTime'], 'attr') ?>"></label>
        </div>
        <p class="muted field-help">Use branch local time. The shift must end after it starts on the same day.</p>
        <?php if ($form['overnight']): ?>
            <p class="feedback" role="status">This older overnight shift needs same-day hours before it can be saved.</p>
        <?php endif ?>
    <?php elseif ($kind === 'weekly_off'): ?>
        <fieldset class="org-permissions catalog-weekly-pattern">
            <legend>Repeat pattern</legend>
            <?php if ($item === []): ?>
                <label>Pattern
                    <select name="pattern_mode">
                        <option value="weekly">Same days each week</option>
                        <option value="<?= esc($form['presetValue'], 'attr') ?>"><?= esc($form['presetLabel']) ?></option>
                    </select>
                </label>
            <?php elseif ($form['saturdayPreset']): ?>
                <input type="hidden" name="pattern_mode" value="<?= esc($form['presetValue'], 'attr') ?>">
                <p><?= esc($form['presetLabel']) ?></p>
            <?php endif ?>
            <?php if (! $form['saturdayPreset']): ?>
            <div class="catalog-weekly-days">
                <?php foreach ($form['days'] as $day): ?>
                    <label><input type="checkbox" name="days[]" value="<?= esc($day, 'attr') ?>"<?= in_array($day, $form['daysOff'], true) ? ' checked' : '' ?>><?= esc($day) ?></label>
                <?php endforeach ?>
            </div>
            <?php endif ?>
            <?php if ($item === [] || $form['saturdayPreset']): ?>
                <p class="muted field-help">Choose this pattern under Attendance &amp; Leaves when adding or editing an employee. Changes to an existing employee need an effective date.</p>
            <?php endif ?>
        </fieldset>
    <?php elseif (in_array($kind, ['attendance', 'leave'], true)): ?>
        <label><?= esc(workspace_text('Policy description')) ?>
            <textarea name="rules" maxlength="1000" rows="4"><?= esc($item['details'] ?? '') ?></textarea>
            <small class="muted"><?= $kind === 'attendance' ? 'Describe the attendance expectations for this assignment.' : 'Describe the leave policy employees will be assigned.' ?></small>
        </label>
    <?php elseif ($kind === 'role'): ?>
        <?= view('App\Modules\Organizations\Views\role_permission_picker', ['form' => $form], ['saveData' => false]) ?>
    <?php endif ?>
    <?php if ($kind === 'role'): ?>
        <div class="role-editor-actions">
            <span class="role-selection-total" role="status" data-role-selection-total><?= (int) $form['selectedPermissionCount'] ?> selected</span>
    <?php endif ?>
    <?php if (in_array($kind, ['shift', 'weekly_off', 'attendance', 'leave'], true)): ?><div class="workspace-actions">
        <button type="button" class="quiet" data-record-editor-close>Cancel</button>
    <?php endif ?>
    <button type="submit"><?= $item === [] ? 'Add' : 'Save' ?> <?= esc(strtolower($label)) ?></button>
    <?php if (in_array($kind, ['shift', 'weekly_off', 'attendance', 'leave'], true)): ?></div><?php endif ?>
    <?php if ($kind === 'role'): ?></div><?php endif ?>
<?= form_close() ?>
