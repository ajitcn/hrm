<?= form_open($path, ['class' => 'stack'], $course === null ? ['action' => 'create'] : [
    'action' => 'edit', 'course_id' => (string) $course['id'], 'revision' => (string) $course['revision'],
]) ?>
    <?php if ($course === null): ?>
        <label><?= esc(workspace_text('Course code')) ?><input name="code" maxlength="32" placeholder="e.g. SAFETY-101" required></label>
    <?php endif ?>
    <label>Course name<input name="name" maxlength="120" value="<?= esc($course['name'] ?? '', 'attr') ?>" required></label>
    <label><?= esc(workspace_text('Description')) ?><textarea name="description" rows="3" maxlength="500"><?= esc($course['description'] ?? '') ?></textarea></label>
    <label>Certificate validity in months
        <input name="validity_months" type="number" min="0" max="120" value="<?= (int) ($course['validity_months'] ?? 0) ?>" required>
    </label>
    <p class="muted">Use 0 if a certificate expiry is optional. Changes apply to new assignments.</p>
    <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="200" required></label>
    <button type="submit"><?= esc(workspace_text('Save course')) ?></button>
<?= form_close() ?>
