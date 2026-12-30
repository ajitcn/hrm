<?php if (isset($runNavigation)): ?>
    <?= view('App\Modules\Payroll\Views\payroll_run_navigation', ['runNavigation' => $runNavigation], ['saveData' => false]) ?>
<?php endif ?>
<section class="card record-panel payroll-stage-summary">
    <?php ob_start(); ?>
        <a class="button quiet" href="<?= esc($proposal['back'], 'attr') ?>">Saved calculation</a>
        <?php if ($proposal['existing'] !== null): ?>
            <a class="button" href="<?= esc($proposal['existing'], 'attr') ?>">Open existing run</a>
        <?php endif ?>
    <?= view('components/record_toolbar', ['toolbar' => ['heading' => 'Run review', 'controls' => ob_get_clean()]], ['saveData' => false]) ?>
    <?php if ($proposal['block'] !== null): ?><p role="status"><?= esc($proposal['block']) ?></p><?php endif ?>
    <?php if ($proposal['count'] !== null): ?>
        <p class="payroll-checks"><span class="badge employee-status-badge" data-status-tone="success"><?= (int) $proposal['count'] ?> employees with approved statutory reconciliation</span></p>
        <dl class="attendance-dashboard-facts">
            <?php foreach ($proposal['total'] as $label => $value): ?>
                <div><dt><?= esc($label) ?></dt><dd><?= esc($value) ?></dd></div>
            <?php endforeach ?>
        </dl>
    <?php endif ?>
</section>
<?php if ($proposal['form'] !== []): ?>
    <section class="card org-editor" id="submit-final-payroll" data-record-editor tabindex="-1">
        <h2><?= esc(workspace_text('Submit final payroll')) ?></h2>
        <?= form_open($proposal['path'], ['class' => 'stack', 'autocomplete' => 'off'], $proposal['form']) ?>
            <p>A separate reviewer will verify the source versions and lock the run.</p>
            <label>Submission reason<textarea name="reason" maxlength="250" rows="3" required></textarea></label>
            <div class="workspace-actions">
                <button type="button" class="quiet" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                <button type="submit"><?= esc(workspace_text('Submit for approval')) ?></button>
            </div>
        <?= form_close() ?>
    </section>
<?php endif ?>
