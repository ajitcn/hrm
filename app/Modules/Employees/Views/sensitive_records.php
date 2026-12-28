<div class="employee-section-layout">
    <?= view('App\Modules\Employees\Views\employee_section_summary', ['summary' => $employeeSection], ['saveData' => false]) ?>
    <section class="card record-panel">
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => $title,
            'controls' => $privateActions === [] ? '' : view('components/action_popup', [
                'actions' => $privateActions, 'actionLabel' => workspace_text('Actions for') . ' ' . strtolower($title),
            ], ['saveData' => false]),
        ]], ['saveData' => false]) ?>
        <?php if ($error !== ''): ?>
            <p class="feedback error" role="alert"><?= esc($error) ?></p>
        <?php else: ?>
            <dl class="configuration-facts">
                <?php foreach ($fields as $field => $label): ?>
                    <div><dt><?= esc($label) ?></dt><dd><?= esc($record['masked'][$field] ?: 'Not recorded') ?></dd></div>
                <?php endforeach ?>
            </dl>
        <?php endif ?>
    </section>
</div>

<?php if ($canReveal): ?>
    <section class="card org-editor" id="view-private-record" data-record-editor tabindex="-1">
        <h2>View full details</h2>
        <?= form_open($path . '/reveal', ['class' => 'stack', 'data-private-reveal' => '', 'autocomplete' => 'off']) ?>
            <p class="muted">Choose why you need to see the full <?= esc(strtolower($title)) ?>. This view will be recorded in Access history.</p>
            <label>Reason
                <select name="reason" required>
                    <option value="">Choose a reason</option>
                    <?php foreach ($viewReasons as $key => $label): ?>
                        <option value="<?= esc($key, 'attr') ?>"><?= esc($label) ?></option>
                    <?php endforeach ?>
                </select>
            </label>
            <div><button type="submit">Show full details</button></div>
        <?= form_close() ?>
        <div class="stack" data-private-reveal-result hidden>
            <h3 tabindex="-1"><?= esc($title) ?></h3>
            <dl class="configuration-facts">
                <?php foreach ($fields as $field => $label): ?>
                    <div><dt><?= esc($label) ?></dt><dd data-private-field="<?= esc($field, 'attr') ?>"></dd></div>
                <?php endforeach ?>
            </dl>
            <div><button type="button" class="quiet" data-private-reveal-hide>Hide full details</button></div>
        </div>
    </section>
<?php endif ?>

<?php if ($canClear): ?>
    <section class="card org-editor" id="clear-private-record" data-record-editor tabindex="-1">
        <h2>Clear private record</h2>
        <?= form_open($path, ['class' => 'stack'], ['revision' => (string) $record['revision'], 'action' => 'clear']) ?>
            <label><?= esc(workspace_text('Reason')) ?><select name="reason" required>
                <option value=""><?= esc(workspace_text('Choose a reason')) ?></option>
                <?php foreach ($reasons as $key => $label): ?><option value="<?= esc($key, 'attr') ?>"><?= esc($label) ?></option><?php endforeach ?>
            </select></label>
            <label><input type="checkbox" name="confirm_clear" value="1" required> Clear all values in this record</label>
            <button type="submit">Confirm clear</button>
        <?= form_close() ?>
    </section>
<?php endif ?>

<?php if ($canEdit && $error === ''): ?>
    <section class="card org-editor" id="edit-private-record" data-record-editor tabindex="-1">
        <h2><?= esc('Update ' . strtolower($title)) ?></h2>
        <?= form_open($path, ['class' => 'stack', 'autocomplete' => 'off'], ['revision' => (string) $record['revision']]) ?>
            <p class="muted">Enter only the fields you want to replace.</p>
            <div class="field-pair">
                <?php foreach ($fields as $field => $label): ?>
                    <label><?= esc($label) ?><input name="<?= esc($field, 'attr') ?>" maxlength="120" spellcheck="false"></label>
                <?php endforeach ?>
            </div>
            <label><?= esc(workspace_text('Reason')) ?><select name="reason" required>
                <option value=""><?= esc(workspace_text('Choose a reason')) ?></option>
                <?php foreach ($reasons as $key => $label): ?><option value="<?= esc($key, 'attr') ?>"><?= esc($label) ?></option><?php endforeach ?>
            </select></label>
            <button type="submit" name="action" value="save"><?= esc(workspace_text('Save private record')) ?></button>
        <?= form_close() ?>
    </section>
<?php endif ?>
