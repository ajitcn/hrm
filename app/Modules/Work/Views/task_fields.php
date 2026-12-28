<label>Task title<input name="title" maxlength="120" value="<?= esc($task['title'] ?? '', 'attr') ?>" required></label>
<label>Instructions<textarea name="instructions" rows="3" maxlength="2000"><?= esc($task['instructions'] ?? '') ?></textarea></label>
<div class="field-pair">
    <label><?= esc(workspace_text('Project')) ?>
        <select name="project_id">
            <option value="">No project</option>
            <?php foreach ($projects as $project): ?>
                <option value="<?= (int) $project['id'] ?>"<?= (int) ($task['project_id'] ?? 0) === (int) $project['id'] ? ' selected' : '' ?>>
                    <?= esc($project['branch_name'] . ' · ' . $project['name']) ?>
                </option>
            <?php endforeach ?>
        </select>
    </label>
    <label><?= esc(workspace_text('Due date')) ?><input type="text" data-date-picker="date" name="due_on" value="<?= esc($task['due_on'] ?? '', 'attr') ?>" required></label>
</div>
