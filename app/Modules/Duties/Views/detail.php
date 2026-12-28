<section class="card record-panel">
    <?php ob_start(); ?>
        <?= view('components/record_action', ['recordAction' => ['label' => 'Back to duties', 'href' => site_url($back), 'quiet' => true]], ['saveData' => false]) ?>
        <?= view('components/record_cell', ['recordCell' => ['badge' => $status, 'tone' => $statusTone]], ['saveData' => false]) ?>
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Duty details', 'controls' => ob_get_clean()]], ['saveData' => false]) ?>
    <dl class="configuration-facts">
        <?php foreach ($facts as $label => $value): ?>
            <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
        <?php endforeach ?>
    </dl>
</section>
<section class="card record-panel">
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Duty history']], ['saveData' => false]) ?>
    <ol class="history">
        <?php foreach ($history as $event): ?>
            <li><strong><?= esc($event['label']) ?></strong> <span><?= esc($event['localTime']) ?></span>
                <?php if ($event['reason'] !== ''): ?><p><?= esc($event['reason']) ?></p><?php endif ?>
            </li>
        <?php endforeach ?>
    </ol>
</section>
<?php if ($actions !== []): ?>
    <section class="card org-editor" id="field-duty-action" data-record-editor tabindex="-1">
        <h2><?= esc($primaryRecordAction['label']) ?></h2>
        <?= form_open($path, ['class' => 'stack'], ['revision' => (string) $record['revision']]) ?>
            <label><?= esc(workspace_text('Action')) ?><select name="action" required>
                <?php foreach ($actions as $action => $label): ?>
                    <option value="<?= esc($action, 'attr') ?>"><?= esc($label) ?></option>
                <?php endforeach ?>
            </select></label>
            <?php if ($branches !== []): ?>
                <label>Work branch to confirm when approving<select name="work_branch_id">
                    <option value="">Keep off-site destination</option>
                    <?php foreach ($branches as $branch): ?>
                        <option value="<?= (int) $branch['id'] ?>"><?= esc($branch['name']) ?></option>
                    <?php endforeach ?>
                </select></label>
            <?php endif ?>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="2" maxlength="120"></textarea></label>
            <div class="workspace-actions">
                <button class="quiet" type="button" data-record-editor-close>Cancel</button>
                <button type="submit"><?= esc(workspace_text('Save update')) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
