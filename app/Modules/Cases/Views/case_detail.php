<div class="confidential-case-layout confidential-case-detail <?= $reviewerLayout ? 'review-case-detail' : 'self-case-detail' ?>">
    <section class="card record-panel confidential-case-summary">
        <?php if ($reviewerLayout): ?>
            <?php ob_start(); ?>
            <dl class="case-heading-status">
                <dt><?= esc(workspace_text('Status')) ?></dt>
                <dd><?= view('components/record_cell', ['recordCell' => $statusBadge], ['saveData' => false]) ?></dd>
            </dl>
        <?php endif ?>
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => $caseText['subject'], 'icon' => 'audit', 'controls' => $reviewerLayout ? ob_get_clean() : '',
        ]], ['saveData' => false]) ?>
        <?php if ($reviewerLayout): ?>
            <dl class="case-review-facts">
                <div><dt><?= esc(workspace_text('Category')) ?></dt><dd><span class="badge employee-status-badge" data-status-tone="info"><?= esc($category) ?></span></dd></div>
                <div><dt><?= esc(workspace_text('Branch')) ?></dt><dd><span class="badge"><?= esc($caseBranch) ?></span></dd></div>
                <div>
                    <dt><?= esc(workspace_text('Submitted by')) ?></dt>
                    <dd class="case-review-reporter">
                        <span><?= esc($reporter) ?></span>
                        <?php if ($reporterNumber !== ''): ?>
                            <span class="employee-number"><?= esc(workspace_text('Employee no.')) ?> <?= esc($reporterNumber) ?></span>
                        <?php endif ?>
                    </dd>
                </div>
                <div>
                    <dt><?= esc(workspace_text('Submitted on')) ?></dt>
                    <dd><time datetime="<?= esc($case['submitted_at'], 'attr') ?>"><?= esc($submitted) ?></time></dd>
                </div>
            </dl>
        <?php else: ?>
            <dl class="configuration-facts">
                <div><dt><?= esc(workspace_text('Status')) ?></dt><dd><?= view('components/record_cell', ['recordCell' => $statusBadge], ['saveData' => false]) ?></dd></div>
                <div><dt><?= esc(workspace_text('Category')) ?></dt><dd><?= esc($category) ?></dd></div>
                <div><dt><?= esc(workspace_text('Submitted')) ?></dt><dd><?= esc($submitted) ?></dd></div>
            </dl>
        <?php endif ?>
        <div class="confidential-case-description">
            <h3><?= esc(workspace_text('Case description')) ?></h3>
            <p class="record-cell-text"><?= esc($caseText['description']) ?></p>
        </div>
    </section>

    <section class="card record-panel confidential-case-evidence">
        <?= view('components/record_toolbar', ['toolbar' => [
            'heading' => 'Private evidence', 'icon' => 'file',
        ]], ['saveData' => false]) ?>
        <?php if ($files === []): ?>
            <p class="empty-state">No evidence has been attached.</p>
        <?php else: ?>
            <ul class="history">
                <?php foreach ($files as $file): ?>
                    <li class="confidential-evidence-row">
                        <div class="confidential-evidence-meta">
                            <strong><?= esc($file['label']) ?></strong>
                            <span class="muted"><?= esc($file['uploaded']) ?></span>
                        </div>
                        <?= view('components/record_action', ['recordAction' => [
                            'label' => 'Download', 'ariaLabel' => 'Download ' . $file['label'],
                            'href' => $file['url'], 'quiet' => true, 'compact' => true,
                        ]], ['saveData' => false]) ?>
                    </li>
                <?php endforeach ?>
            </ul>
        <?php endif ?>
    </section>

    <?= view('App\Modules\Cases\Views\case_activity', [
        'events' => $history, 'heading' => $reporter === null ? 'Case activity' : 'Confidential audit history',
        'showTimeline' => $reviewerLayout,
    ], ['saveData' => false]) ?>

    <?php foreach ($caseActions as $action => $option): ?>
        <section class="card org-editor" id="case-<?= esc($action, 'attr') ?>" data-record-editor tabindex="-1">
            <h2><?= esc($option['label']) ?></h2>
            <?= form_open($path, ['class' => 'stack'], ['revision' => (string) $case['revision'], 'action' => $action]) ?>
                <?php if ($action === 'close'): ?><p class="muted">The case becomes read-only after closure.</p><?php endif ?>
                <label><?= esc($option['fieldLabel']) ?><textarea name="note" rows="4" maxlength="2000" required></textarea></label>
                <button type="submit"<?= $action === 'close' ? ' data-action-tone="danger"' : '' ?>><?= esc($option['label']) ?></button>
            <?= form_close() ?>
        </section>
    <?php endforeach ?>

    <?php if ($canAttach): ?>
        <section class="card org-editor" id="case-evidence" data-record-editor tabindex="-1">
            <h2><?= esc(workspace_text('Add private evidence')) ?></h2>
            <p class="muted"><?= esc($evidenceAccessNote) ?></p>
            <?= form_open_multipart($path . '/evidence', ['class' => 'stack'], ['revision' => (string) $case['revision']]) ?>
                <label>Evidence PDF (up to 2 MB)<input name="evidence" type="file" accept=".pdf,application/pdf" required></label>
                <button type="submit"><?= esc(workspace_text('Upload evidence')) ?></button>
            <?= form_close() ?>
        </section>
    <?php endif ?>
</div>
