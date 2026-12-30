<?php if ($monthReport === null): ?>
    <p class="card empty-state">No branches are available in your attendance workspace.</p>
<?php else: ?>
    <section class="card record-panel attendance-verification">
        <?php ob_start(); ?>
            <?= view('components/record_cell', ['recordCell' => [
                'badge' => $monthReport['state'], 'tone' => $monthReport['stateTone'],
            ]], ['saveData' => false]) ?>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => $monthReport['title'], 'icon' => 'calendar', 'controls' => ob_get_clean(),
        ]], ['saveData' => false]) ?>
        <ul class="attendance-verification-metrics">
            <li data-attendance-tone="info"><span>Recorded employee days</span><strong><?= esc($monthReport['totals']['recordedDays']) ?></strong></li>
            <li data-attendance-tone="success"><span>Completed intervals</span><strong><?= esc($monthReport['totals']['intervals']) ?></strong></li>
            <li data-attendance-tone="neutral"><span>Approved leave entries</span><strong><?= esc($monthReport['totals']['leave']) ?></strong></li>
            <li data-attendance-tone="<?= $monthReport['totals']['issues'] > 0 ? 'warning' : 'success' ?>"><span>Open exceptions</span><strong><?= esc($monthReport['totals']['issues']) ?></strong></li>
        </ul>
        <?php if ($monthReport['ready']): ?>
            <p class="muted attendance-month-note">No branch sign-off needed. Payroll checks attendance again before locking payable days.</p>
        <?php endif ?>
        <?php if ($monthReport['changed']): ?>
            <p class="muted attendance-month-note">Attendance has changed since the last manual review. The status above uses current records.</p>
        <?php endif ?>
        <?php if ($monthReport['block'] !== null): ?>
            <div class="attendance-month-block" data-attendance-tone="warning">
                <strong>Review unavailable</strong><p><?= esc($monthReport['block']) ?></p>
            </div>
        <?php endif ?>
        <?php if ($monthReport['archived']): ?><p class="muted attendance-month-note">This archived branch is available for historical review.</p><?php endif ?>
        <?php if (! $monthReport['includesLeave']): ?><p class="muted attendance-month-note">Pending leave requests require Leave access for this branch.</p><?php endif ?>
    </section>

    <?php ob_start(); ?>
    <nav class="page-tabs attendance-status-tabs" aria-label="Attendance month-end views">
        <?php foreach ($monthReport['tabs'] as $tab): ?>
            <a href="<?= esc($tab['href'], 'attr') ?>"<?= $tab['current'] ? ' aria-current="page"' : '' ?>><?= esc($tab['label']) ?></a>
        <?php endforeach ?>
    </nav>
    <?php $navigation = ob_get_clean(); ?>
    <div class="attendance-review-directory">
        <?= view('components/record_collection', ['collection' => $monthReport['collection'] + [
            'filters' => view('App\Modules\Attendance\Views\month_end_filters', ['monthReport' => $monthReport], ['saveData' => false]),
            'afterToolbar' => $navigation,
        ]], ['saveData' => false]) ?>
        <?= view('components/pager', $monthReport['pager'], ['saveData' => false]) ?>
    </div>

    <?= view('App\Modules\Attendance\Views\resolution_forms', ['forms' => $resolutionForms], ['saveData' => false]) ?>
    <?php foreach ($monthReport['actions'] as $recordAction): ?>
        <section class="card org-editor" id="month-review-<?= esc($recordAction['state'], 'attr') ?>" data-record-editor tabindex="-1">
            <h2><?= esc($recordAction['label']) ?></h2>
            <?= form_open($monthReport['path'], ['class' => 'stack'], [
                'branch' => (string) $monthReport['period']['branch'], 'month' => $monthReport['period']['month'],
                'revision' => (string) $monthReport['revision'], 'source_hash' => $monthReport['sourceHash'], 'action' => $recordAction['state'],
            ]) ?>
                <p class="training-editor-context"><?= esc($monthReport['title']) ?></p>
                <label><?= esc(workspace_text('Reason')) ?><textarea name="reason" rows="3" required maxlength="250"></textarea></label>
                <div class="workspace-actions">
                    <button class="quiet" type="button" data-record-editor-close><?= esc(workspace_text('Cancel')) ?></button>
                    <button type="submit"><?= esc($recordAction['label']) ?></button>
                </div>
            <?= form_close() ?>
        </section>
    <?php endforeach ?>
<?php endif ?>
