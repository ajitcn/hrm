<div class="confidential-case-layout">
    <section class="card record-panel confidential-case-summary">
        <?php ob_start(); ?>
            <a class="button quiet" href="<?= esc($inbox, 'attr') ?>">Case assignment queue</a>
            <?php if ($options !== []): ?>
                <?= view('components/record_action', ['recordAction' => [
                    'label' => 'Assign reviewer', 'href' => '#case-route', 'editor' => true, 'icon' => 'people',
                ]], ['saveData' => false]) ?>
            <?php endif ?>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'Case assignment details', 'icon' => 'people', 'controls' => ob_get_clean(),
        ]], ['saveData' => false]) ?>
        <dl class="configuration-facts">
            <div><dt>Status</dt><dd><?= view('components/record_cell', ['recordCell' => $statusBadge], ['saveData' => false]) ?></dd></div>
            <div><dt><?= esc(workspace_text('Case number')) ?></dt><dd>#<?= (int) $case['id'] ?></dd></div>
            <div><dt><?= esc(workspace_text('Submitted')) ?></dt><dd><?= esc($submitted) ?></dd></div>
            <div><dt><?= esc(workspace_text('Current reviewer')) ?></dt><dd><?= esc($reviewer) ?></dd></div>
        </dl>
        <?php if ($assignmentNotice !== null): ?>
            <p class="muted"><?= esc($assignmentNotice) ?></p>
        <?php endif ?>
    </section>

    <?= view('App\Modules\Cases\Views\case_activity', ['events' => $history, 'heading' => 'Routing history'], ['saveData' => false]) ?>

    <?php if ($options !== []): ?>
        <section class="card org-editor" id="case-route" data-record-editor tabindex="-1">
            <h2><?= esc(workspace_text('Assign reviewer')) ?></h2>
            <?= form_open($path, ['class' => 'stack'], ['revision' => (string) $case['revision']]) ?>
                <label><?= esc(workspace_text('Reviewer')) ?>
                    <select name="reviewer_id" required>
                        <option value=""><?= esc(workspace_text('Choose a reviewer')) ?></option>
                        <?php foreach ($options as $id => $name): ?>
                            <option value="<?= (int) $id ?>"><?= esc($name) ?></option>
                        <?php endforeach ?>
                    </select>
                </label>
                <label><?= esc(workspace_text('Assignment reason')) ?><textarea name="note" rows="3" maxlength="500" required></textarea></label>
                <p class="muted">The assigned reviewer gains access to the case and evidence. Reassignment removes the previous reviewer’s access.</p>
                <button type="submit"><?= esc(workspace_text('Save reviewer')) ?></button>
            <?= form_close() ?>
        </section>
    <?php endif ?>
</div>
