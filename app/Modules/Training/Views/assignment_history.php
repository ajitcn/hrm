<section class="card org-editor" id="training-history-<?= (int) $record['id'] ?>" data-record-editor tabindex="-1">
    <h2><?= esc($record['course_name']) ?></h2>
    <dl class="configuration-facts">
        <div><dt><?= esc(workspace_text('Course code')) ?></dt><dd><?= esc($record['course_code']) ?></dd></div>
        <div><dt><?= esc(workspace_text('Status')) ?></dt><dd><?= esc($record['displayStatus']) ?></dd></div>
        <div><dt>Assigned on</dt><dd><?= esc(display_date($record['assigned_on'])) ?></dd></div>
        <div><dt><?= esc(workspace_text('Due date')) ?></dt><dd><?= esc(display_date($record['due_on'])) ?></dd></div>
        <?php if ($record['completed_on'] !== null): ?>
            <div><dt>Completed on</dt><dd><?= esc(display_date($record['completed_on'])) ?></dd></div>
        <?php endif ?>
        <?php if ($record['certificate_expires_on'] !== null): ?>
            <div><dt><?= esc(workspace_text('Certificate expiry')) ?></dt><dd><?= esc(display_date($record['certificate_expires_on']) . ' · ' . $record['expiryStatus']) ?></dd></div>
        <?php endif ?>
    </dl>
    <?php foreach ($record['changeReasons'] as $label => $reason): ?>
        <p><strong><?= esc($label) ?></strong></p>
        <p class="training-evidence-note"><?= esc($reason) ?></p>
    <?php endforeach ?>
    <?php if ($record['evidence_note'] !== null): ?>
        <p><strong>Completion evidence</strong></p>
        <p class="training-evidence-note"><?= esc($record['evidence_note']) ?></p>
    <?php endif ?>
    <?php if ($record['cancel_reason'] !== null): ?>
        <p><strong><?= esc(workspace_text('Cancellation reason')) ?></strong></p>
        <p><?= esc($record['cancel_reason']) ?></p>
    <?php endif ?>
    <?php if ($record['evidenceUrl'] !== ''): ?>
        <?= view('components/record_action', ['recordAction' => [
            'label' => 'Download evidence PDF', 'href' => $record['evidenceUrl'], 'icon' => 'file', 'quiet' => true,
        ]], ['saveData' => false]) ?>
    <?php endif ?>
</section>
