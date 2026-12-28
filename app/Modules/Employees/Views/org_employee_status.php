<div class="employee-tags">
    <span class="badge employee-status-badge" data-status-tone="<?= esc($statusTone, 'attr') ?>"><?= esc($status) ?></span>
    <?php if ($noticeDate !== null): ?>
        <span class="employee-meta">Last working day · <time><?= esc(display_date($noticeDate)) ?></time></span>
    <?php endif ?>
    <?php if ($probationStatus !== ''): ?>
        <?php if ($probationStatus === 'Under probation'): ?>
            <span class="badge employee-status-badge employee-probation" data-status-tone="warning">
        <?php else: ?>
            <span class="employee-meta employee-probation">
        <?php endif ?>
            <?= esc($probationStatus) ?>
            <?php if ($probationStartLabel !== ''): ?>
                · <time datetime="<?= esc($startDate, 'attr') ?>"><?= esc($probationStartLabel) ?></time>
            <?php elseif ($probationReviewDate !== ''): ?>
                · <time datetime="<?= esc($probationReviewDate, 'attr') ?>"><?= esc(display_date($probationReviewDate)) ?></time>
            <?php endif ?>
        </span>
    <?php endif ?>
</div>
