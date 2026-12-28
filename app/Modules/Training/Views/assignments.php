<?php if ($employee !== null): ?>
    <div class="employee-section-layout">
        <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>
<?php else: ?>
    <?= view('App\Modules\Training\Views\training_tabs', compact('trainingPath') + ['active' => 'assignments'], ['saveData' => false]) ?>
    <?= view('components/record_queue_links', ['links' => $queueLinks, 'label' => 'Training and certificate status'], ['saveData' => false]) ?>
<?php endif ?>
<?php ob_start(); ?>
    <?= view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]) ?>
<?= view('components/record_collection', ['collection' => $collection + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>
<?= view('components/pager', $pager, ['saveData' => false]) ?>
<?php if ($employee !== null): ?></div><?php endif ?>

<?php if ($canAssign): ?>
    <section class="card org-editor" id="training-assign" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Assign training')) ?></h2>
        <?= form_open($path, ['class' => 'stack'], ['request_key' => $assignmentKey] + $assignmentReturn) ?>
            <?php if ($employee !== null): ?>
                <p class="training-editor-context"><?= esc($employee['name']) ?></p>
            <?php else: ?>
                <label><?= esc(workspace_text('Employee')) ?>
                    <select name="employee_id" required>
                        <option value=""><?= esc(workspace_text('Choose an employee')) ?></option>
                        <?php foreach ($employeeOptions as $id => $name): ?>
                            <option value="<?= (int) $id ?>"><?= esc($name) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
            <?php endif ?>
            <label><?= esc(workspace_text('Course')) ?>
                <select name="course_id" required>
                    <option value="">Choose a course</option>
                    <?php foreach ($courses as $course): ?>
                        <option value="<?= (int) $course['id'] ?>"><?= esc($course['code'] . ' · ' . $course['name']) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <label><?= esc(workspace_text('Due date')) ?><input name="due_on" type="text" data-date-picker="date" required></label>
            <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="200" required></label>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                <button type="submit"><?= esc(workspace_text('Assign training')) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>

<?php foreach ($assignmentEditors as $record): ?>
    <?php if ($record['editorType'] !== 'history'): ?>
        <?= view('App\Modules\Training\Views\assignment_editors', ['record' => $record], ['saveData' => false]) ?>
    <?php else: ?>
        <?= view('App\Modules\Training\Views\assignment_history', ['record' => $record], ['saveData' => false]) ?>
    <?php endif ?>
<?php endforeach ?>
