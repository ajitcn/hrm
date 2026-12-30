<?php if (isset($removal)): ?>
    <?= view('App\Modules\Payroll\Views\payroll_remove_draft', compact('removal'), ['saveData' => false]) ?>
<?php endif ?>
<?php if (isset($runNavigation)): ?>
    <?= view('App\Modules\Payroll\Views\payroll_run_navigation', ['runNavigation' => $runNavigation], ['saveData' => false]) ?>
<?php endif ?>
<?php if ($draft === null): ?>
    <p class="card empty-state">Apply the payroll draft and payroll input migrations before opening this workspace.</p>
<?php else: ?>
    <section class="card record-panel payroll-stage-summary draft-overview">
        <?php ob_start(); ?>
            <?php if (! $draft['saved']): ?>
                <?= view('App\Modules\Payroll\Views\payroll_period_controls', ['preparation' => $draft], ['saveData' => false]) ?>
            <?php endif ?>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => $draft['title'], 'icon' => 'calendar', 'meta' => 'All branches', 'controls' => ob_get_clean(),
        ]], ['saveData' => false]) ?>
        <?= view('App\Modules\Payroll\Views\payroll_metrics', ['metrics' => $draft['stats'], 'links' => $draft['links'], 'selectedMetric' => $draft['selected'], 'tones' => [
            'Employee records' => 'info', 'Records with input checks' => 'warning',
            'Approved one-time inputs' => 'success', 'Branches with reviews recorded' => 'info',
        ]], ['saveData' => false]) ?>
        <div class="draft-context">
            <span class="badge employee-status-badge" data-status-tone="<?= esc($draft['tone'], 'attr') ?>"><?= esc($draft['status']) ?></span>
            <?php if ($draft['saved']): ?>
                <span><?= esc($draft['recorded'] . ' · ' . $draft['actor']) ?></span>
                <span><?= esc($draft['reason']) ?></span>
            <?php else: ?>
                <span><?= esc($draft['hint']) ?></span>
                <?php if ($draft['unchanged'] && ! empty($workflow['resume'])): ?>
                    <a class="draft-resume" href="<?= esc($workflow['resume']['href'], 'attr') ?>">Continue to <?= esc($workflow['resume']['label']) ?></a>
                <?php endif ?>
            <?php endif ?>
        </div>
    </section>

    <nav class="page-tabs draft-tabs" aria-label="Payroll draft views">
        <?php foreach ($draft['tabs'] as $tab): ?>
            <a href="<?= esc($tab['href'], 'attr') ?>"<?= $tab['active'] ? ' aria-current="page"' : '' ?>><?= esc($tab['label']) ?></a>
        <?php endforeach ?>
    </nav>
    <?= view('App\Modules\Payroll\Views\record_collection', ['collection' => $draft['collection'] + [
        'filters' => $draft['filters']['showSearch'] ? view('App\Modules\Payroll\Views\payroll_draft_filters', ['draft' => $draft], ['saveData' => false]) : '',
    ]], ['saveData' => false]) ?>
    <?= view('components/pager', $draft['pager'], ['saveData' => false]) ?>

    <?php if ($draft['capture'] !== null): ?>
        <section class="card org-editor" id="capture-payroll-draft" data-record-editor tabindex="-1">
            <h2>Capture payroll draft</h2>
            <?= form_open($draft['path'], ['class' => 'stack', 'autocomplete' => 'off'], $draft['capture']) ?>
                <p><strong><?= esc($draft['title']) ?> · All branches</strong></p>
                <p>This saves inputs for <?= (int) $draft['stats']['Employee records'] ?> employees, including <?= (int) $draft['stats']['Records with input checks'] ?> with checks. No pay is locked or sent.</p>
                <label>Capture reason<input name="reason" value="Monthly inputs for <?= esc($draft['title'], 'attr') ?>" maxlength="250" required></label>
                <div class="workspace-actions">
                    <button class="quiet" type="button" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                    <button type="submit">Capture draft</button>
                </div>
            <?= form_close() ?>
        </section>
    <?php endif ?>
<?php endif ?>
