<section class="card record-panel">
    <?php ob_start(); ?>
        <?php if (! $team): ?>
            <?= view('components/record_action', ['recordAction' => ['label' => 'My tasks', 'href' => $backPath, 'quiet' => true]], ['saveData' => false]) ?>
        <?php endif ?>
        <?= view('components/record_cell', ['recordCell' => ['badge' => $status, 'tone' => $statusTone]], ['saveData' => false]) ?>
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Assignment', 'controls' => ob_get_clean()]], ['saveData' => false]) ?>
    <dl class="configuration-facts">
        <div><dt>Assigned to</dt><dd><?= esc($task['employee_name']) ?></dd></div>
        <div><dt>Assignment branch</dt><dd><?= esc($task['branch_name']) ?></dd></div>
        <div><dt><?= esc(workspace_text('Project')) ?></dt><dd><?= esc($task['project_name'] ?? 'No project') ?></dd></div>
        <div><dt><?= esc(workspace_text('Due date')) ?></dt><dd><time datetime="<?= esc($task['due_on'], 'attr') ?>"><?= esc(display_date($task['due_on'])) ?></time> · <?= esc($task['timezone']) ?></dd></div>
    </dl>
    <?php if ($task['instructions'] !== ''): ?>
        <p class="attendance-work-report"><?= esc($task['instructions']) ?></p>
    <?php endif ?>
</section>

<section class="card record-panel">
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Recent task history']], ['saveData' => false]) ?>
    <ol class="history">
        <?php foreach ($history as $event): ?>
            <li>
                <strong><?= esc($event['label']) ?></strong>
                <time class="muted" datetime="<?= esc($event['recorded_at'], 'attr') ?>"><?= esc($event['localTime']) ?></time>
                <?php if ($event['note'] !== ''): ?><p class="attendance-work-report"><?= esc($event['note']) ?></p><?php endif ?>
            </li>
        <?php endforeach ?>
    </ol>
</section>

<?php if ($canUpdate): ?>
    <section class="card org-editor" id="task-progress" data-record-editor tabindex="-1">
        <h2>Update progress</h2>
        <?= form_open($path, ['class' => 'stack'], ['revision' => (string) $task['revision']]) ?>
            <label><?= esc(workspace_text('Status')) ?>
                <select name="status">
                    <?php foreach ($progressOptions as $value => $label): ?>
                        <option value="<?= esc($value, 'attr') ?>"<?= $task['status'] === $value ? ' selected' : '' ?>><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label>Outcome or blocker<textarea name="note" rows="3" minlength="3" maxlength="2000" required></textarea></label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit">Save progress</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>

<?php if ($canEdit): ?>
    <section class="card org-editor" id="edit-task" data-record-editor tabindex="-1">
        <h2>Edit task</h2>
        <?= form_open($path, ['class' => 'stack'], ['revision' => (string) $task['revision']]) ?>
            <?= view('App\Modules\Work\Views\task_fields', compact('projects', 'task'), ['saveData' => false]) ?>
            <label><?= esc(workspace_text('Reason for change')) ?><textarea name="note" rows="2" minlength="3" maxlength="2000" required></textarea></label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit">Save task</button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>

<?php if ($canReview || $canCancel): ?>
    <section class="card org-editor" id="<?= $canReview ? 'review-task' : 'cancel-task' ?>" data-record-editor tabindex="-1">
        <h2><?= $canReview ? 'Review task outcome' : 'Cancel task' ?></h2>
        <?= form_open($path . '/decision', ['class' => 'stack'], ['revision' => (string) $task['revision']]) ?>
            <label><?= $canReview ? 'Review note' : 'Reason for cancellation' ?><textarea name="note" rows="3" minlength="3" maxlength="2000" required></textarea></label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close><?= $canReview ? 'Cancel' : 'Keep task' ?></button>
                <?php if ($canReview): ?>
                    <button name="decision" value="review" type="submit">Mark reviewed</button>
                    <button class="quiet" name="decision" value="return" type="submit">Return for follow-up</button>
                <?php else: ?>
                    <button name="decision" value="cancel" type="submit">Confirm cancellation</button>
                <?php endif ?>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
