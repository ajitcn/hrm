<section class="card record-panel">
    <?php ob_start(); ?>
        <?= view('components/record_action', ['recordAction' => $entry['back']], ['saveData' => false]) ?>
        <?= view('components/record_actions', [
            'actions' => [...($entry['prior'] === null ? [] : [$entry['prior']]), ...array_slice($entry['actions'], 1)],
            'recordName' => 'this policy version',
        ], ['saveData' => false]) ?>
    <?= view('components/record_toolbar', ['toolbar' => [
        'heading' => 'Policy details', 'controls' => ob_get_clean(),
    ]], ['saveData' => false]) ?>
    <?= view('components/record_cell', ['recordCell' => $entry['status']], ['saveData' => false]) ?>
    <dl class="configuration-facts">
        <?php foreach ($entry['facts'] as $label => $value): ?>
            <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
        <?php endforeach ?>
    </dl>
    <div class="settings-detail-note">
        <h3>Policy terms</h3>
        <p><?= nl2br(esc($entry['terms'])) ?></p>
    </div>
    <?php if ($entry['formula'] !== null): ?>
        <details class="settings-disclosure"><summary>Calculation settings and checked examples</summary><pre><?= esc($entry['formula']) ?></pre></details>
    <?php endif ?>
</section>
<?php foreach ($entry['actions'] as $action): ?>
    <section class="card org-editor" id="<?= esc($action['id'], 'attr') ?>" data-record-editor tabindex="-1">
        <h2><?= esc($action['label']) ?></h2>
        <?= form_open($entry['path'], ['class' => 'stack'], ['decision' => $action['decision']]) ?>
            <p><?= esc($entry['title']) ?> · <?= esc($entry['facts']['Effective from']) ?></p>
            <label><?= esc(workspace_text('Decision reason')) ?><textarea name="reason" rows="3" maxlength="250" required></textarea></label>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                <button type="submit"><?= esc($action['label']) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endforeach ?>
