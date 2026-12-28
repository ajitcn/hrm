<header class="record-toolbar">
    <div class="record-toolbar-copy<?= isset($toolbar['icon']) ? ' record-toolbar-copy-icon' : '' ?>">
        <?php if (isset($toolbar['icon'])): ?>
            <span class="record-toolbar-icon"><?= view('components/icon', ['icon' => $toolbar['icon']], ['saveData' => false]) ?></span>
        <?php endif ?>
        <h2<?= isset($toolbar['headingId']) ? ' id="' . esc($toolbar['headingId'], 'attr') . '"' : '' ?>><?= esc(workspace_text($toolbar['heading'])) ?></h2>
        <?php if (! empty($toolbar['clientCount'])): ?>
            <p class="record-toolbar-count" data-org-record-count role="status"><?= esc($toolbar['meta'] ?? '') ?></p>
        <?php elseif (isset($toolbar['meta'])): ?>
            <p class="record-toolbar-count" role="status"><?= esc($toolbar['meta']) ?></p>
        <?php endif ?>
    </div>
    <?php if (! empty($toolbar['controls'])): ?>
        <div class="record-toolbar-actions"<?= ! empty($toolbar['clientCount']) ? ' data-org-record-filter hidden' : '' ?>><?= $toolbar['controls'] ?></div>
    <?php endif ?>
</header>
