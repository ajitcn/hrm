<?php if (isset($runNavigation)): ?>
    <?= view('App\Modules\Payroll\Views\payroll_run_navigation', ['runNavigation' => $runNavigation], ['saveData' => false]) ?>
<?php endif ?>
<?php if ($workbook === null): ?>
    <p class="card empty-state">Apply the payroll attendance migration to open this workspace.</p>
<?php else: ?>
    <section class="card record-panel">
        <?php ob_start(); ?>
            <span class="badge badge-neutral"><?= esc($workbook['status']) ?></span>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => $workbook['title'], 'meta' => $workbook['approved'] . ' of ' . $workbook['total'] . ' lines approved',
            'controls' => ob_get_clean(),
        ]], ['saveData' => false]) ?>
        <?php if ($workbook['block'] !== null): ?><p role="status"><?= esc($workbook['block']) ?></p><?php endif ?>
        <?php if ($workbook['stale']): ?><p role="status">Attendance evidence has changed since this review cycle began.</p><?php endif ?>
        <?php if ($workbook['filed']): ?><p role="status">A payslip is already under review or published for this month.</p><?php endif ?>
        <?php if ($workbook['other'] !== null): ?>
            <p><a href="<?= esc($workbook['other'], 'attr') ?>">Open the attendance lock for this month</a></p>
        <?php endif ?>
    </section>

    <nav class="page-tabs" aria-label="Payroll attendance reconciliation views">
        <?php foreach ($workbook['tabs'] as $tab): ?>
            <a href="<?= esc($tab['url'], 'attr') ?>"<?= $tab['active'] ? ' aria-current="page"' : '' ?>><?= esc($tab['label']) ?></a>
        <?php endforeach ?>
    </nav>
    <?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $workbook['collection'] + [
        'filters' => view('App\Modules\Payroll\Views\payroll_attendance_filters', ['workbook' => $workbook], ['saveData' => false]),
    ]], ['saveData' => false]) ?>
    <?= view('components/pager', $workbook['pager'], ['saveData' => false]) ?>

    <?php foreach ($workbook['actions'] as $action): ?>
        <section class="card org-editor" id="sheet-<?= esc($action['key'], 'attr') ?>" data-record-editor tabindex="-1">
            <h2><?= esc($action['label']) ?></h2>
            <?= form_open($workbook['path'], ['class' => 'stack', 'autocomplete' => 'off'], [
                'action' => $action['key'], 'version' => (string) $workbook['version'],
            ]) ?>
                <p><?= esc($workbook['title']) ?></p>
                <?php if (in_array($action['key'], ['restart', 'reopen'], true)): ?>
                    <p>The next cycle starts with unreviewed lines. Earlier reviews remain in history.</p>
                <?php endif ?>
                <?php if ($action['key'] === 'lock'): ?><p>Save the approved day classifications and branch evidence as a payroll attendance lock.</p><?php endif ?>
                <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="3" maxlength="250" required></textarea></label>
                <div class="workspace-actions">
                    <button type="button" class="quiet" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                    <button type="submit"><?= esc($action['label']) ?></button>
                </div>
            <?= form_close() ?>
        </section>
    <?php endforeach ?>
<?php endif ?>
