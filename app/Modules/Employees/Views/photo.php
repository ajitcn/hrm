<div class="employee-section-layout">
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>
    <section class="card record-panel">
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'Current photo',
            'controls' => view('components/record_actions', [
                'actions' => $photoActions, 'recordName' => 'employee photo',
            ], ['saveData' => false]),
        ]], ['saveData' => false]) ?>
        <?php if ($hasPhoto): ?>
            <img class="employee-photo-preview" src="<?= esc($employeeSection['photoUrl'], 'attr') ?>" alt="<?= esc('Photo of ' . $employee['name'], 'attr') ?>" width="128" height="128">
        <?php else: ?>
            <p class="empty-state">No employee photo uploaded.</p>
        <?php endif ?>
    </section>
</div>

<?= view('App\Modules\Employees\Views\photo_form', [
    'url' => $url, 'title' => $hasPhoto ? 'Replace employee photo' : 'Upload employee photo',
], ['saveData' => false]) ?>

<?php if ($hasPhoto): ?>
    <section class="card org-editor" id="remove-employee-photo" data-record-editor tabindex="-1">
        <h2>Remove photo</h2>
        <?= form_open($url, ['class' => 'stack'], ['action' => 'remove']) ?>
            <p class="muted">Remove this photo from the employee profile.</p>
            <button type="submit">Confirm removal</button>
        <?= form_close() ?>
    </section>
<?php endif ?>
