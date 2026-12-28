<?php if ($canManageAssignments): ?>
    <?= view('App\Modules\Training\Views\training_tabs', compact('trainingPath') + ['active' => 'courses'], ['saveData' => false]) ?>
<?php endif ?>
<?php ob_start(); ?>
    <?= view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]) ?>
<?= view('components/record_collection', ['collection' => $collection + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>

<?php if ($canCreate): ?><section class="card org-editor" id="training-new-course" data-record-editor tabindex="-1">
    <h2>Add course</h2>
    <?= view('App\Modules\Training\Views\course_form', ['path' => $path, 'course' => null], ['saveData' => false]) ?>
</section><?php endif ?>

<?php foreach ($courseEditors as $course): ?>
    <?php if ($canUpdate): ?>
    <section class="card org-editor" id="training-course-<?= (int) $course['id'] ?>" data-record-editor tabindex="-1">
        <h2>Edit course</h2>
        <p class="muted"><?= esc($course['code']) ?></p>
        <?= view('App\Modules\Training\Views\course_form', compact('path', 'course'), ['saveData' => false]) ?>
    </section>
    <?php endif ?>
    <?php if ($canArchive): ?>
    <section class="card org-editor" id="training-course-state-<?= (int) $course['id'] ?>" data-record-editor tabindex="-1">
        <h2><?= esc($course['statusLabel']) ?> course</h2>
        <?= form_open($path, ['class' => 'stack'], [
            'action' => $course['statusAction'], 'course_id' => (string) $course['id'], 'revision' => (string) $course['revision'],
        ]) ?>
            <p><?= esc($course['name']) ?></p>
            <?php if ($course['statusAction'] === 'archive'): ?>
                <p class="muted">Existing assignments stay available. Archiving closes the course to new assignments.</p>
            <?php endif ?>
            <label><?= esc(workspace_text('Reason')) ?><input name="reason" maxlength="200" required></label>
            <button type="submit"><?= esc($course['statusLabel']) ?> course</button>
        <?= form_close() ?>
    </section>
    <?php endif ?>
<?php endforeach ?>
