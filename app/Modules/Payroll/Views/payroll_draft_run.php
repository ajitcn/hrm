<?php if (isset($runNavigation)): ?>
    <?= view('App\Modules\Payroll\Views\payroll_run_navigation', ['runNavigation' => $runNavigation], ['saveData' => false]) ?>
<?php endif ?>
<?php if ($draft === null): ?>
    <p class="card empty-state">Apply the payroll draft and payroll input migrations before opening this workspace.</p>
<?php else: ?>
    <section class="card record-panel">
        <?php ob_start(); ?>
            <span class="badge badge-neutral"><?= esc($draft['status']) ?></span>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => $draft['title'], 'controls' => ob_get_clean(),
        ]], ['saveData' => false]) ?>
        <?= view('App\Modules\Payroll\Views\payroll_metrics', ['metrics' => $draft['stats'], 'tones' => [
            'Employees' => 'info', 'Needs review' => 'warning',
        ]], ['saveData' => false]) ?>
        <?php if ($draft['saved']): ?>
            <p><?= esc($draft['recorded'] . ' · ' . $draft['actor']) ?></p>
            <p><?= esc($draft['reason']) ?></p>
        <?php endif ?>
        <p class="muted">A draft captures company-wide input records. Payroll calculation requires a finalized attendance lock.</p>
    </section>

    <nav class="page-tabs" aria-label="Payroll draft views">
        <?php foreach ($draft['tabs'] as $tab): ?>
            <a href="<?= esc($tab['href'], 'attr') ?>"<?= $tab['active'] ? ' aria-current="page"' : '' ?>><?= esc($tab['label']) ?></a>
        <?php endforeach ?>
    </nav>
    <?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $draft['collection'] + [
        'filters' => view('App\Modules\Payroll\Views\payroll_draft_filters', ['draft' => $draft], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?= view('components/pager', $draft['pager'], ['saveData' => false]) ?>

    <?php if ($draft['capture'] !== null): ?>
        <section class="card org-editor" id="capture-payroll-draft" data-record-editor tabindex="-1">
            <h2>Capture payroll draft</h2>
            <?= form_open($draft['path'], ['class' => 'stack', 'autocomplete' => 'off'], $draft['capture']) ?>
                <p><?= esc($draft['title']) ?> · All company branches</p>
                <label>Capture reason<textarea name="reason" rows="3" maxlength="250" required></textarea></label>
                <div class="workspace-actions">
                    <button class="quiet" type="button" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                    <button type="submit">Capture draft</button>
                </div>
            <?= form_close() ?>
        </section>
    <?php endif ?>
<?php endif ?>
