<?php ob_start(); ?>
    <?= view('components/record_actions', ['actions' => [
        ['label' => 'Leave approvals', 'href' => site_url($base . '/leave'), 'icon' => 'audit'],
        ['label' => 'Routing rules', 'href' => site_url($base . '/leave/rules') . '?kind=routing', 'icon' => 'settings'],
    ], 'recordName' => 'reviewer assignments'], ['saveData' => false]) ?>
    <?= view('components/record_search', ['recordSearch' => $searchForm], ['saveData' => false]) ?>
<?= view('components/record_collection', ['collection' => $collection + ['filters' => ob_get_clean()]], ['saveData' => false]) ?>

<?php foreach ($queue as $item): ?>
    <section class="card org-editor" id="<?= esc($item['editorId'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Reassign reviewer')) ?></h2>
        <?= form_open($path, ['class' => 'stack'], [
            'leave_id' => (string) $item['id'], 'assigned' => (string) $item['assigned'], 'return_q' => $search,
        ]) ?>
            <p><?= esc($item['employee_name'] . ' · ' . $item['type_name'] . ' · ' . $item['rangeLabel']) ?></p>
            <dl class="configuration-facts">
                <div><dt><?= esc(workspace_text('Current reviewer')) ?></dt><dd><?= esc($item['reviewer']) ?></dd></div>
            </dl>
            <label>Replacement reviewer
                <select name="reviewer_id" required>
                    <option value=""><?= esc(workspace_text('Choose a reviewer')) ?></option>
                    <?php foreach ($item['options'] as $id => $name): ?><option value="<?= (int) $id ?>"><?= esc($name) ?></option><?php endforeach ?>
                </select>
            </label>
            <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="2" maxlength="500" required></textarea></label>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close>Cancel</button>
                <button type="submit"><?= esc(workspace_text('Reassign reviewer')) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>
