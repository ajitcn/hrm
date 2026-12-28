<?= view('components/record_collection', ['collection' => $collection + [
    'filters' => view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]),
]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>
<?php if ($assignees !== []): ?>
    <section class="card org-editor" id="assign-task" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Assign task')) ?></h2>
        <?= form_open($path, ['class' => 'stack'], ['request_key' => $requestKey]) ?>
            <label><?= esc(workspace_text('Employee')) ?>
                <select name="employee_id" required>
                    <option value="">Select an employee</option>
                    <?php foreach ($assignees as $employee): ?>
                        <option value="<?= (int) $employee['id'] ?>"><?= esc($employee['branch_name'] . ' · ' . $employee['name']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <?= view('App\Modules\Work\Views\task_fields', ['projects' => $projects, 'task' => []], ['saveData' => false]) ?>
            <?php if ($projects !== []): ?><p class="muted">Choose a project in the employee’s home branch.</p><?php endif ?>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit"><?= esc(workspace_text('Assign task')) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
